<?php

use App\Livewire\Platform\Dashboard;
use App\Livewire\Platform\Tenants\Index;
use App\Livewire\Platform\Tenants\Show;
use App\Modules\Establishment\Models\OpeningHour;
use App\Platform\Models\PlatformUser;
use App\Platform\Notifications\TenantNotice;
use App\Platform\TenantActivityCollector;
use App\Platform\TenantSegments;
use App\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

const ADMIN_URL = 'http://admin.localhost';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-09 15:00', 'America/Sao_Paulo'));
    $this->admin = createPlatformUser();
});

/** O estabelecimento está no recorte? (a suíte cria muitos; conferir um a um) */
function inSegment(Tenant $tenant, string $key): bool
{
    return TenantSegments::apply(Tenant::query()->whereKey($tenant->id), $key)->exists();
}

it('lê o uso de cada estabelecimento: pedidos, vendas, primeiros passos e último acesso', function () {
    $tenant = provisionTenant('adm');
    inTenant($tenant, fn () => OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '00:00', 'closes_at' => '23:59']));
    $menu = orderMenu($tenant);
    $order = placeOnline($tenant, onlineOrderInput($menu));
    $owner = createTenantUser($tenant, ['dono']);
    inTenant($tenant, fn () => $owner->forceFill(['last_login_at' => now()->subHour()])->save());

    $activity = app(TenantActivityCollector::class)->collect($tenant);

    expect($activity->orders_30d)->toBe(1)
        ->and($activity->orders_month)->toBe(1)
        ->and($activity->revenue_30d_cents->cents)->toBe($order->total_cents->cents)
        ->and($activity->last_order_at->equalTo($order->created_at))->toBeTrue()
        ->and($activity->products)->toBe(2)
        ->and($activity->onboarding_total)->toBe(10)
        ->and($activity->onboarding_done)->toBeGreaterThan(0)
        ->and($activity->last_login_at->equalTo(now()->subHour()))->toBeTrue();

    // O comando de hora em hora lê todos os ativos.
    $this->artisan('platform:collect-activity')->assertSuccessful();
    expect($tenant->fresh()->activity->collected_at->equalTo(now()))->toBeTrue();
});

it('separa quem pede atenção: novos, teste acabando, inadimplentes, sem e-mail, travados e parados', function () {
    $new = provisionTenant('adm');
    $new->update(['subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(3), 'email_verified_at' => null]);

    $stuck = provisionTenant('adm');
    $stuck->update(['created_at' => now()->subDays(10), 'subscription_status' => 'past_due']);

    $idle = provisionTenant('adm');
    $idle->update(['created_at' => now()->subDays(60)]);
    $idle->activity()->create(['last_order_at' => now()->subDays(20), 'collected_at' => now()]);

    $selling = provisionTenant('adm');
    $selling->update(['created_at' => now()->subDays(60)]);
    $selling->activity()->create(['last_order_at' => now()->subDay(), 'collected_at' => now()]);

    expect(inSegment($new, 'novos'))->toBeTrue()
        ->and(inSegment($new, 'teste_vencendo'))->toBeTrue()
        ->and(inSegment($new, 'sem_email'))->toBeTrue()
        ->and(inSegment($new, 'travados'))->toBeFalse()          // chegou agora: ainda não travou
        ->and(inSegment($stuck, 'travados'))->toBeTrue()
        ->and(inSegment($stuck, 'inadimplentes'))->toBeTrue()
        ->and(inSegment($stuck, 'novos'))->toBeFalse()
        ->and(inSegment($idle, 'parados'))->toBeTrue()
        ->and(inSegment($idle, 'travados'))->toBeFalse()
        ->and(inSegment($selling, 'parados'))->toBeFalse()
        ->and(inSegment($selling, 'travados'))->toBeFalse();

    // Início: cada recorte com o número e o link para a lista filtrada.
    Livewire::actingAs($this->admin, 'platform')->test(Dashboard::class)
        ->assertSee('Pedem atenção')->assertSee('Travados no começo')->assertSee('Pararam de vender')
        ->assertSee(route('platform.tenants.index', ['filtro' => 'parados']), false)
        ->assertSee('Cadastros recentes');

    // Lista com o recorte e a busca pelo e-mail.
    Livewire::actingAs($this->admin, 'platform')->test(Index::class)
        ->set('filtro', 'parados')->assertSee($idle->slug)->assertDontSee($selling->slug)
        ->set('filtro', '')->set('search', $idle->slug)->assertSee($idle->slug)->assertDontSee($new->slug);

    $new->update(['billing_email' => 'ana.novo@exemplo.com']);
    Livewire::actingAs($this->admin, 'platform')->test(Index::class)->set('search', 'ana.novo@')->assertSee($new->slug)->assertSee('não confirmado');
});

it('exporta a lista em CSV com os mesmos filtros', function () {
    $tenant = provisionTenant('adm');
    $tenant->update(['billing_email' => 'csv@exemplo.com']);
    $tenant->activity()->create(['orders_30d' => 42, 'onboarding_done' => 5, 'onboarding_total' => 8, 'collected_at' => now()]);

    $response = $this->actingAs($this->admin, 'platform')->get(ADMIN_URL.'/tenants/exportar.csv?q='.$tenant->slug)->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('Estabelecimento;Slug;Domínio')
        ->toContain('"'.$tenant->name.'";'.$tenant->slug)
        ->toContain('csv@exemplo.com')
        ->toContain('5/8')
        ->toContain(';42;')
        ->not->toContain('Tenant Teste 1');
});

it('a equipe corrige o e-mail do dono e o link de confirmação vai para o endereço novo', function () {
    Notification::fake();
    $tenant = provisionTenant('adm');
    $tenant->update(['billing_email' => 'errado@exmplo.com', 'email_verified_at' => null]);

    Livewire::actingAs($this->admin, 'platform')->test(Show::class, ['tenant' => $tenant])
        ->assertSee('Corrigir e-mail')
        ->call('startEditing')->assertSet('billingEmail', 'errado@exmplo.com')
        ->set('billingEmail', 'nao-e-email')->call('saveDetails')->assertHasErrors(['billingEmail'])
        ->set('billingEmail', ' Certo@Exemplo.com ')->set('document', '12.345.678/0001-90')->call('saveDetails')->assertHasNoErrors();

    $tenant->refresh();
    expect($tenant->billing_email)->toBe('certo@exemplo.com')
        ->and($tenant->document)->toBe('12.345.678/0001-90')
        ->and($tenant->events()->where('type', 'details_updated')->first()->payload['billing_email'])->toBe(['antes' => 'errado@exmplo.com', 'depois' => 'certo@exemplo.com']);

    Notification::assertSentOnDemand(TenantNotice::class, fn ($notification, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'certo@exemplo.com');

    // Reenviar o link pelo aviso.
    Livewire::actingAs($this->admin, 'platform')->test(Show::class, ['tenant' => $tenant])->call('resendVerification');
    Notification::assertSentOnDemandTimes(TenantNotice::class, 2);
});

it('o detalhe mostra como o estabelecimento está indo, e o suporte não edita', function () {
    $tenant = provisionTenant('adm');

    Livewire::actingAs($this->admin, 'platform')->test(Show::class, ['tenant' => $tenant])
        ->assertSee('Como está indo')->assertSee('Primeiros passos: ')->assertSee('Pedido de teste')->assertSee('Editar dados');
    expect($tenant->fresh()->activity)->not->toBeNull();

    $support = createPlatformUser(PlatformUser::ROLE_SUPPORT);
    Livewire::actingAs($support, 'platform')->test(Show::class, ['tenant' => $tenant])
        ->assertDontSee('Editar dados')->call('startEditing')->assertForbidden();
});

it('busca rápida do admin acha o estabelecimento e o painel abre no Início', function () {
    $tenant = provisionTenant('adm');
    $tenant->update(['billing_email' => 'busca.rapida@exemplo.com']);

    $this->actingAs($this->admin, 'platform');
    $results = $this->get(ADMIN_URL.'/busca?q=busca.rapida')->assertOk()->json('results');
    expect($results)->toHaveCount(1)->and($results[0]['title'])->toBe($tenant->name)->and($results[0]['url'])->toEndWith('/tenants/'.$tenant->id);

    $this->get(ADMIN_URL.'/')->assertOk()->assertSee('Pedem atenção')->assertSee('x-data="commandPalette"', false)->assertSee('table table-cards', false);
});
