<?php

use App\Livewire\Tenant\Dashboard;
use App\Livewire\Tenant\Establishment\EditEstablishment;
use App\Livewire\Tenant\Establishment\SpecialDays;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\SpecialHour;
use App\Modules\Establishment\OpeningSchedule;
use App\Modules\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// 2026-10-09 é sexta-feira; São Paulo é UTC-3.
beforeEach(function () {
    $this->tenant = provisionTenant('rot');
    $this->owner = createTenantUser($this->tenant);
    $this->travelTo(CarbonImmutable::parse('2026-10-09 10:00', 'America/Sao_Paulo'));
    activateTenant($this->tenant);
    OpeningHour::seedDefaults();
    OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '18:00', 'closes_at' => '02:00']);
});

function menuPage(): Illuminate\Testing\TestResponse
{
    $tenant = tenant();
    $response = test()->get(tenantUrl($tenant, '/cardapio'))->assertOk();
    activateTenant($tenant);

    return $response;
}

it('cadastra um feriado, as férias de uma vez e um horário diferente', function () {
    Livewire::actingAs($this->owner)->test(SpecialDays::class)
        ->set('date', '2026-10-12')->set('note', 'Feriado')->call('add')->assertHasNoErrors()
        ->set('date', '2026-10-20')->set('until', '2026-10-25')->set('note', 'Férias')->call('add')->assertHasNoErrors()
        ->set('date', '2026-10-31')->set('kind', 'hours')->set('opensAt', '12:00')->set('closesAt', '16:00')->call('add')->assertHasNoErrors()
        ->assertSeeHtmlInOrder(['12/10 (segunda)', 'Feriado', 'Fechado', '20/10 a 25/10', 'Férias', '31/10 (sábado)', '12:00 às 16:00']);

    expect(SpecialHour::count())->toBe(8)
        ->and(AuditLog::where('action', 'opening_hours.updated')->count())->toBe(3);

    // Mesma data de novo corrige, não duplica; remover o período tira todos os dias dele.
    Livewire::actingAs($this->owner)->test(SpecialDays::class)
        ->set('date', '2026-10-12')->set('kind', 'hours')->set('opensAt', '19:00')->set('closesAt', '23:00')->call('add')->assertHasNoErrors()
        ->call('remove', '2026-10-20', '2026-10-25')
        ->assertDontSee('20/10 a 25/10');

    expect(SpecialHour::count())->toBe(2)
        ->and(SpecialHour::where('date', '2026-10-12')->sole()->hours())->toBe('19:00 às 23:00');
});

it('explica o que falta na data e não grava pela metade', function () {
    Livewire::actingAs($this->owner)->test(SpecialDays::class)
        ->call('add')->assertHasErrors('date')->assertSee('Escolha a data.')
        ->set('date', '2026-10-08')->call('add')->assertSee('Escolha uma data de hoje em diante.')
        ->set('date', '2026-10-12')->set('until', '2026-10-11')->call('add')->assertSee('O último dia não pode ser antes do primeiro.')
        ->set('until', '2027-02-12')->call('add')->assertSee('Cadastre até 60 dias por vez.')
        ->set('until', '')->set('kind', 'hours')->call('add')->assertSee('Informe a que horas abre.')->assertSee('Informe a que horas fecha.')
        ->set('opensAt', '18:00')->set('closesAt', '18:00')->call('add')->assertSee('A hora de fechar precisa ser diferente da de abrir.');

    expect(SpecialHour::count())->toBe(0);
});

it('só quem cuida do estabelecimento mexe nas datas', function () {
    $waiter = createTenantUser($this->tenant, ['garcom']);
    activateTenant($this->tenant);
    SpecialHour::create(['date' => '2026-10-12', 'is_closed' => true]);

    Livewire::actingAs($waiter)->test(SpecialDays::class)->set('date', '2026-10-13')->call('add')->assertForbidden();
    Livewire::actingAs($waiter)->test(SpecialDays::class)->call('remove', '2026-10-12', '2026-10-12')->assertForbidden();

    expect(SpecialHour::count())->toBe(1);
});

it('o cardápio fechado diz quando abre', function () {
    menuPage()->assertSee('Fechado agora')->assertSee('Abre hoje às 18:00')
        ->assertSee('Estamos fechados agora. Abrimos hoje às 18:00. Enquanto isso, você pode ver o cardápio.');

    OpeningHour::where('weekday', 5)->update(['is_closed' => true]);
    menuPage()->assertSee('Abre amanhã às 18:00');

    $this->travelTo(CarbonImmutable::parse('2026-10-10 21:00', 'America/Sao_Paulo'));
    menuPage()->assertSee('Aberto agora')->assertSee('Hoje: 18:00 às 02:00')->assertDontSee('Estamos fechados agora');
});

it('no feriado o cardápio fecha sozinho, diz o motivo e recusa o pedido com a data em que abre', function () {
    SpecialHour::create(['date' => '2026-10-09', 'is_closed' => true, 'note' => 'Aniversário da casa']);
    SpecialHour::create(['date' => '2026-10-12', 'is_closed' => true, 'note' => 'Feriado']);
    $menu = orderMenu($this->tenant);
    activateTenant($this->tenant);
    OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '18:00', 'closes_at' => '02:00']);
    $this->travelTo(CarbonImmutable::parse('2026-10-09 20:00', 'America/Sao_Paulo'));

    menuPage()->assertSee('Estamos fechados agora. Hoje: Aniversário da casa. Abrimos amanhã às 18:00.')
        ->assertSee('Fechado · Aniversário da casa')
        ->assertSeeInOrder(['Próximas datas diferentes', '12/10 (segunda)', 'Feriado']);

    expect(errorOf(fn () => placeOnline($this->tenant, onlineOrderInput($menu))))
        ->toBe('O restaurante está fechado agora. Abre amanhã às 18:00.');
    activateTenant($this->tenant);
    expect(Order::count())->toBe(0);

    Livewire::actingAs($this->owner)->test(Dashboard::class)->assertSee('Fechado hoje: Aniversário da casa');
});

it('salvar o estabelecimento não mexe nas datas especiais', function () {
    SpecialHour::create(['date' => '2026-10-12', 'is_closed' => true, 'note' => 'Feriado']);

    Livewire::actingAs($this->owner)->test(EditEstablishment::class)
        ->assertSee('Feriados e folgas')->assertSee('data-guard', false)
        ->set('form.trade_name', 'Casa Nova')->call('save')->assertHasNoErrors();

    expect(SpecialHour::sole()->note)->toBe('Feriado')
        ->and(OpeningSchedule::load()->isOpenAt(CarbonImmutable::parse('2026-10-12 20:00')))->toBeFalse()
        ->and(OpeningSchedule::load()->isOpenAt(CarbonImmutable::parse('2026-10-13 20:00')))->toBeTrue();
});
