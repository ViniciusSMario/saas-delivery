<?php

use App\Platform\Billing\Subscriptions;
use App\Platform\Models\TenantBackup;
use App\Platform\Notifications\TenantNotice;
use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

/** Estabelecimento em teste grátis (plano essencial) com dono, sem a tela de primeiros passos. */
function billingTenant(): array
{
    $tenant = provisionTenant('cob');
    app(Subscriptions::class)->startTrial($tenant, App\Platform\Models\Plan::where('slug', 'essencial')->firstOrFail(), 'dono-'.$tenant->slug.'@teste.com');
    skipOnboarding($tenant);

    return [$tenant->refresh(), createTenantUser($tenant, ['dono'])];
}

it('teste vencido vira "devendo" no primeiro acesso, sem esperar a rotina, e avisa uma vez só', function () {
    Notification::fake();
    [$tenant, $owner] = billingTenant();
    $tenant->update(['trial_ends_at' => now()->subHours(3)]);

    // O agendador não rodou: o acesso aplica a regra.
    $this->actingAs($owner, 'web')->get(tenantUrl($tenant, '/'))->assertOk()
        ->assertSee('Seu teste grátis terminou.')
        ->assertSee(now()->subHours(3)->addDays(7)->timezone('America/Sao_Paulo')->format('d/m'));

    $tenant->refresh();
    expect($tenant->subscription_status)->toBe('past_due')
        ->and($tenant->past_due_since->equalTo($tenant->trial_ends_at))->toBeTrue()
        ->and($tenant->events()->where('type', 'trial_ended')->count())->toBe(1);
    // Um e-mail para cada responsável (e-mail de cobrança e o dono).
    $recipients = count(app(App\Platform\TenantOwners::class)->emails($tenant));
    Notification::assertSentOnDemandTimes(TenantNotice::class, $recipients);

    // Novo acesso e a rotina depois: nada se repete.
    $this->get(tenantUrl($tenant, '/'))->assertOk();
    expect(app(Subscriptions::class)->check()['trials_ended'])->toBe(0);
    Notification::assertSentOnDemandTimes(TenantNotice::class, $recipients);
});

it('carência vencida suspende no acesso, uma vez só, e a rotina não repete', function () {
    Notification::fake();
    [$tenant] = billingTenant();
    $tenant->update(['trial_ends_at' => now()->subDays(9), 'subscription_status' => 'past_due', 'past_due_since' => now()->subDays(9)]);

    $this->get(tenantUrl($tenant, '/login'))->assertForbidden()->assertSee('Conta suspensa');

    $tenant->refresh();
    expect($tenant->status)->toBe(TenantStatus::Suspended)
        ->and($tenant->suspension_reason)->toBe('billing')
        ->and($tenant->events()->where('type', 'suspended')->count())->toBe(1);
    Notification::assertSentOnDemand(TenantNotice::class, fn (TenantNotice $n) => $n->subject === 'Acesso suspenso por falta de pagamento');

    $this->get(tenantUrl($tenant, '/login'))->assertForbidden();
    expect(app(Subscriptions::class)->check()['suspended'])->toBe(0)
        ->and($tenant->events()->where('type', 'suspended')->count())->toBe(1);
});

it('em dia, o acesso não muda nada; cortesia e quem pagou passam direto', function () {
    [$tenant] = billingTenant();
    $courtesy = provisionTenant('cob');

    $this->get(tenantUrl($tenant, '/login'))->assertOk();
    $this->get(tenantUrl($courtesy, '/login'))->assertOk();

    expect($tenant->fresh()->subscription_status)->toBe('trialing')
        ->and($courtesy->fresh()->subscription_status)->toBeNull();
});

it('a faixa diz quantos dias faltam, avisa no último dia e mostra o prazo de quem deve', function () {
    // Cria antes de mudar o relógio: um estabelecimento "do futuro" atrapalha outros testes.
    [$tenant, $owner] = billingTenant();
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00', 'America/Sao_Paulo'));

    $tenant->update(['trial_ends_at' => CarbonImmutable::parse('2026-10-25 22:00', 'America/Sao_Paulo')->utc()]);
    $this->actingAs($owner, 'web')->get(tenantUrl($tenant, '/'))->assertSee('faltam')->assertSee('6 dias')->assertSee('até 25/10');

    $tenant->update(['trial_ends_at' => CarbonImmutable::parse('2026-10-20 22:00', 'America/Sao_Paulo')->utc()]);
    $this->get(tenantUrl($tenant, '/'))->assertSee('Seu teste grátis termina')->assertSee('hoje, às 22:00');

    // Com fatura (assinou): "Fatura em aberto" e o prazo.
    $tenant->update(['subscription_status' => 'past_due', 'past_due_since' => now()->subDay(), 'billing_subscription_id' => 'sub_x']);
    $this->get(tenantUrl($tenant, '/'))->assertSee('Fatura em aberto.')->assertSee('26/10');
});

it('a rotina de cobrança e os backups rodam de hora em hora, recuperando o horário perdido', function () {
    $events = collect(app(Schedule::class)->events())->mapWithKeys(fn ($event) => [trim(preg_replace('/^.*artisan.? /', '', $event->command)) => $event->expression]);

    expect($events['billing:check'])->toBe('5 * * * *')
        ->and($events['tenants:backup --catch-up'])->toBe('35 * * * *')
        ->and($events['platform:backup-database --catch-up'])->toBe('25 * * * *');
});

it('o backup diário sai na primeira hora depois das 03:00 e uma vez por dia', function () {
    $tenant = provisionTenant('cob');
    $count = fn () => TenantBackup::where('tenant_id', $tenant->id)->where('kind', 'daily')->done()->count();

    // De madrugada, antes das 03:00: espera.
    $this->travelTo(CarbonImmutable::parse('2026-10-21 01:40', 'America/Sao_Paulo'));
    $this->artisan('tenants:backup', ['--catch-up' => true, '--tenant' => $tenant->slug])->assertSuccessful();
    expect($count())->toBe(0);

    // Servidor voltou às 10h: faz o do dia; de novo na hora seguinte, não repete.
    $this->travelTo(CarbonImmutable::parse('2026-10-21 10:35', 'America/Sao_Paulo'));
    $this->artisan('tenants:backup', ['--catch-up' => true, '--tenant' => $tenant->slug])->assertSuccessful();
    $this->travelTo(CarbonImmutable::parse('2026-10-21 11:35', 'America/Sao_Paulo'));
    $this->artisan('tenants:backup', ['--catch-up' => true, '--tenant' => $tenant->slug])->assertSuccessful();
    expect($count())->toBe(1);

    // Dia seguinte: o de hoje.
    $this->travelTo(CarbonImmutable::parse('2026-10-22 03:35', 'America/Sao_Paulo'));
    $this->artisan('tenants:backup', ['--catch-up' => true, '--tenant' => $tenant->slug])->assertSuccessful();
    expect($count())->toBe(2);
});
