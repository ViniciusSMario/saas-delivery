<?php

use App\Livewire\Platform\Announcements;
use App\Livewire\Platform\AuditLog;
use App\Livewire\Platform\Auth\AcceptInvite;
use App\Livewire\Platform\Health;
use App\Livewire\Platform\Plans;
use App\Livewire\Platform\Team;
use App\Livewire\Platform\Tenants\Index;
use App\Livewire\Shared\Announcements as TenantAnnouncements;
use App\Platform\Models\Announcement;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformUser;
use App\Platform\Notifications\TenantNotice;
use App\Platform\TeamInvites;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = createPlatformUser();
});

afterEach(function () {
    Announcement::query()->delete();
});

it('a equipe cria e edita planos na tela, e tudo vai para o registro', function () {
    $slug = 'teste-'.Str::lower(Str::random(6));

    Livewire::actingAs($this->admin, 'platform')->test(Plans::class)
        ->call('create')->assertSet('showForm', true)
        ->set('name', 'Plano Teste')->set('slug', $slug)->set('price', '79,90')->set('trialDays', '7')
        ->set('limits.users', '2')->set('limits.products', '')->set('features.stock', false)->set('isPublic', false)
        ->call('save')->assertHasNoErrors()->assertDispatched('toast');

    $plan = Plan::where('slug', $slug)->firstOrFail();
    expect($plan->price_cents)->toBe(7990)
        ->and($plan->trial_days)->toBe(7)
        ->and($plan->limit('users'))->toBe(2)
        ->and($plan->limit('products'))->toBeNull()
        ->and($plan->hasFeature('stock'))->toBeFalse()
        ->and($plan->hasFeature('finance'))->toBeTrue()
        ->and($plan->is_public)->toBeFalse()
        ->and(PlatformAuditLog::where('action', 'plan.created')->where('subject', 'Plano Teste')->exists())->toBeTrue();

    Livewire::actingAs($this->admin, 'platform')->test(Plans::class)
        ->call('edit', $plan->id)->assertSet('price', '79,90')
        ->set('price', 'abc')->call('save')->assertHasErrors(['price'])
        ->set('price', '89,90')->call('save')->assertHasNoErrors();

    expect($plan->fresh()->price_cents)->toBe(8990)
        ->and(PlatformAuditLog::where('action', 'plan.updated')->latest('id')->first()->payload['price_cents'])->toBe(['antes' => 7990, 'depois' => 8990]);

    // Suporte vê, mas não mexe.
    $support = createPlatformUser(PlatformUser::ROLE_SUPPORT);
    $this->actingAs($support, 'platform')->get('http://admin.localhost/planos')->assertOk()->assertSee('Plano Teste')->assertDontSee('Novo plano');
    Livewire::actingAs($support, 'platform')->test(Plans::class)->call('create')->assertForbidden();

    $plan->delete();
});

it('convida para a equipe por e-mail; o link escolhe a senha uma vez só', function () {
    Notification::fake();
    $email = 'nova.'.Str::lower(Str::random(6)).'@plataforma.test';

    Livewire::actingAs($this->admin, 'platform')->test(Team::class)
        ->set('name', 'Nina Nova')->set('email', $email)->set('role', 'support')->call('invite')->assertHasNoErrors()
        ->assertSee('Nina Nova')->assertSee('convite pendente');

    $member = PlatformUser::where('email', $email)->firstOrFail();
    $link = null;
    Notification::assertSentOnDemand(TenantNotice::class, function (TenantNotice $notice, $channels, AnonymousNotifiable $notifiable) use ($email, &$link) {
        $link = $notice->actionUrl;

        return $notifiable->routes['mail'] === $email;
    });
    expect($member->role)->toBe('support')->and(PlatformAuditLog::where('action', 'team.invited')->where('subject', 'Nina Nova')->exists())->toBeTrue();

    // E-mail repetido não convida de novo.
    Livewire::actingAs($this->admin, 'platform')->test(Team::class)->set('name', 'Outra')->set('email', $email)->call('invite')->assertHasErrors(['email']);

    // O link abre a tela de senha; senha curta não passa; depois de salvar, o link morre.
    Auth::guard('platform')->logout();
    Livewire::test(AcceptInvite::class, ['member' => $member, 'v' => TeamInvites::version($member)])->assertSee('Bem-vindo, Nina Nova')
        ->set('password', 'curta')->set('password_confirmation', 'curta')->call('save')->assertHasErrors(['password'])
        ->set('password', 'uma-senha-bem-longa')->set('password_confirmation', 'uma-senha-bem-longa')->call('save')->assertRedirect(route('platform.login'));

    expect(Hash::check('uma-senha-bem-longa', $member->fresh()->password))->toBeTrue();
    $this->get($link)->assertForbidden();
    $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();
});

it('não deixa ficar sem admin nem tirar o próprio acesso; desativado não entra', function () {
    $other = createPlatformUser(PlatformUser::ROLE_SUPPORT);

    Livewire::actingAs($this->admin, 'platform')->test(Team::class)
        ->call('toggleActive', $this->admin->id)->assertHasErrors(['team'])
        ->call('setRole', $this->admin->id, 'support')->assertHasErrors(['team'])
        ->call('setRole', $other->id, 'admin')->assertHasNoErrors()
        ->call('toggleActive', $other->id)->assertHasNoErrors();

    expect($other->fresh()->role)->toBe('admin')->and($other->fresh()->is_active)->toBeFalse()
        ->and(PlatformAuditLog::where('action', 'team.deactivated')->where('subject', $other->name)->exists())->toBeTrue();

    // Zerar o 2FA: no próximo login configura de novo.
    $this->admin->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
    $second = createPlatformUser();
    Livewire::actingAs($second, 'platform')->test(Team::class)->call('resetTwoFactor', $this->admin->id);
    expect($this->admin->fresh()->hasTwoFactor())->toBeFalse();

    // Suporte não abre a equipe.
    $support = createPlatformUser(PlatformUser::ROLE_SUPPORT);
    $this->actingAs($support, 'platform')->get('http://admin.localhost/equipe')->assertForbidden();
});

it('o registro junta o que a equipe fez nos estabelecimentos e na plataforma', function () {
    $tenant = provisionTenant('reg');

    Livewire::actingAs($this->admin, 'platform')->test(Index::class)->call('suspend', $tenant->id);
    Livewire::actingAs($this->admin, 'platform')->test(Index::class)->call('reactivate', $tenant->id);

    $logs = PlatformAuditLog::where('tenant_id', $tenant->id)->orderBy('id')->pluck('action')->all();
    expect($logs)->toBe(['suspended', 'reactivated'])
        ->and(PlatformAuditLog::where('tenant_id', $tenant->id)->first()->actor)->toBe($this->admin->email);

    Livewire::actingAs($this->admin, 'platform')->test(AuditLog::class)
        ->set('search', $tenant->name)->assertSee('Suspendeu')->assertSee('Reativou')->assertSee($this->admin->email)
        ->set('action', 'team.')->assertSee('Nada registrado');
});

it('a saúde do sistema mostra as verificações e deixa reprocessar ou descartar tarefas com falha', function () {
    $uuid = (string) Str::uuid();
    DB::connection('central')->table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'redis', 'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\EnviarAlgo', 'uuid' => $uuid]),
        'exception' => "RuntimeException: SMTP fora do ar\n#0 stack", 'failed_at' => now(),
    ]);

    Livewire::actingAs($this->admin, 'platform')->test(Health::class)
        ->assertSee('Tarefas com falha na fila')->assertSee('Agendador')->assertSee('Backups dos estabelecimentos')->assertSee('Espaço em disco')
        ->assertSee('EnviarAlgo')->assertSee('SMTP fora do ar')
        ->call('forget', $uuid)->assertDispatched('toast');

    expect(DB::connection('central')->table('failed_jobs')->where('uuid', $uuid)->exists())->toBeFalse()
        ->and(PlatformAuditLog::where('action', 'queue.forgotten')->where('subject', 'EnviarAlgo')->exists())->toBeTrue();
});

it('avisos aparecem no painel de quem deve ver, somem com "Entendi" e respeitam o período', function () {
    $tenant = provisionTenant('avs');
    skipOnboarding($tenant);
    $owner = createTenantUser($tenant, ['dono']);
    $cashier = createTenantUser($tenant, ['caixa']);

    Livewire::actingAs($this->admin, 'platform')->test(Announcements::class)
        ->call('create')->set('title', 'Manutenção domingo às 2h')->set('body', 'O cardápio online fica fora por alguns minutos.')
        ->set('tone', 'warning')->set('audience', 'owners')->call('save')->assertHasNoErrors();
    Livewire::actingAs($this->admin, 'platform')->test(Announcements::class)
        ->call('create')->set('title', 'Novidade para todos')->call('save');
    Livewire::actingAs($this->admin, 'platform')->test(Announcements::class)
        ->call('create')->set('title', 'Aviso do mês que vem')->set('startsAt', now()->addMonth()->timezone('America/Sao_Paulo')->format('Y-m-d\TH:i'))->call('save');
    Livewire::actingAs($this->admin, 'platform')->test(Announcements::class)
        ->call('create')->set('title', 'Fim antes do início')->set('startsAt', '2026-12-10T10:00')->set('endsAt', '2026-12-01T10:00')->call('save')->assertHasErrors(['endsAt']);

    expect(PlatformAuditLog::where('action', 'announcement.created')->where('subject', 'Manutenção domingo às 2h')->exists())->toBeTrue();

    // No painel: o dono vê os dois no ar; o caixa só o de todos; o agendado não aparece.
    $this->actingAs($owner, 'web')->get(tenantUrl($tenant, '/'))->assertOk()
        ->assertSee('Manutenção domingo às 2h')->assertSee('Novidade para todos')->assertDontSee('Aviso do mês que vem');

    activateTenant($tenant);
    Livewire::actingAs($cashier, 'web')->test(TenantAnnouncements::class)->assertSee('Novidade para todos')->assertDontSee('Manutenção domingo');

    // "Entendi" some só para quem fechou.
    $news = Announcement::where('title', 'Novidade para todos')->first();
    Livewire::actingAs($owner, 'web')->test(TenantAnnouncements::class)->call('dismiss', $news->id)->assertDontSee('Novidade para todos')->assertSee('Manutenção domingo');
    Livewire::actingAs($cashier, 'web')->test(TenantAnnouncements::class)->assertSee('Novidade para todos');

    // Encerrar tira de todos os painéis.
    Livewire::actingAs($this->admin, 'platform')->test(Announcements::class)->call('end', Announcement::where('title', 'Manutenção domingo às 2h')->value('id'));
    activateTenant($tenant);
    Livewire::actingAs($owner, 'web')->test(TenantAnnouncements::class)->assertDontSee('Manutenção domingo');
});
