<?php

use App\Livewire\Tenant\Cash\Couriers;
use App\Livewire\Tenant\Cash\Current;
use App\Livewire\Tenant\Delivery\Board;
use App\Livewire\Tenant\Establishment\EditSettings;
use App\Modules\Access\Models\User;
use App\Modules\Cash\CashLedger;
use App\Modules\Cash\CourierCash;
use App\Modules\Cash\Models\CashMovement;
use App\Modules\Cash\Models\CourierSettlement;
use App\Modules\Cash\MovementType;
use App\Modules\Delivery\Actions\Deliveries;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Finance\Models\FinancialEntry;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\ChangePaymentMethod;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    ['tenant' => $this->tenant, 'burger' => $this->burger] = salon();
    $this->rui = userIn($this->tenant, ['entregador']);
    $this->rui->update(['name' => 'Rui']);
    $this->caixa = userIn($this->tenant, ['caixa']);
    $this->paper = app(CashLedger::class);
});

/** Entrega de R$ 30 por hambúrguer, levada e concluída pelo entregador. */
function delivered(User $courier, $product, int $quantity = 1, string $method = 'cash', ?string $changeFor = null): Order
{
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($product, $quantity)], 'fulfillment' => 'delivery', 'payment_method' => $method, 'change_for' => $changeFor ? Money::parse($changeFor) : null,
        'customer' => ['name' => 'Rita', 'phone' => '11977775555'],
        'address' => ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro', 'city' => 'Campinas'],
    ], OrderSource::Online);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Ready);
    app(Deliveries::class)->take($order, $courier);

    return app(Deliveries::class)->complete($order->refresh(), $courier)->refresh();
}

function drawer($session): string
{
    return $session->refresh()->expectedByMethod()['cash']->format();
}

it('soma o dinheiro de cada entregador, com o troco, e dá baixa sem mexer no esperado do caixa', function () {
    $session = openCash($this->caixa, '100');
    delivered($this->rui, $this->burger, 2, changeFor: '100');
    delivered($this->rui, $this->burger);
    delivered($this->rui, $this->burger, method: 'pix');

    // 60 + 30 das entregas e 40 de troco que ele levou. O Pix não passa pela mão dele.
    $row = app(CourierCash::class)->pending()->get($this->rui->id);
    expect($row['total']->format())->toBe('R$ 130,00')->and($row['change']->format())->toBe('R$ 40,00')->and($row['orders'])->toHaveCount(2)
        ->and(drawer($session))->toBe('R$ 190,00');

    $this->actingAs($this->rui);
    Livewire::test(Board::class)->assertSee('R$ 130,00 em dinheiro com você');

    $this->actingAs($this->caixa);
    Livewire::test(Current::class)->assertSee('R$ 130,00 do esperado ainda estão com os entregadores');
    Livewire::test(Couriers::class)->assertSee('Rui')->assertSee('2 entregas em dinheiro')
        ->call('start', $this->rui->id)->assertSet('received', '130,00')
        ->set('withChange', false)->assertSet('received', '90,00')
        ->set('withChange', true)->assertSet('received', '130,00')
        ->call('settle')->assertHasNoErrors()->assertSet('courierId', null)->assertDispatched('courier-settled')
        ->assertSee('Nenhum entregador está com dinheiro agora')->assertDontSee('faltou');

    expect(app(CourierCash::class)->pending())->toBeEmpty()->and(drawer($session))->toBe('R$ 190,00')
        ->and(CourierSettlement::sole()->change_cents->format())->toBe('R$ 40,00');
    Livewire::test(Current::class)->assertDontSee('ainda estão com os entregadores');
    $this->actingAs($this->rui);
    Livewire::test(Board::class)->assertDontSee('em dinheiro com você');
});

it('guarda a diferença quando falta dinheiro, e o caixa mostra a falta no fechamento', function () {
    $session = openCash($this->caixa);
    delivered($this->rui, $this->burger, 2);
    $this->actingAs($this->caixa);

    Livewire::test(Couriers::class)->call('start', $this->rui->id)->set('received', '55')->assertSee('Faltam R$ 5,00')
        ->set('notes', 'cliente ficou devendo')->call('settle')->assertHasNoErrors()->assertSee('faltou R$ 5,00')->assertSee('cliente ficou devendo');

    expect(CourierSettlement::sole()->difference()->format())->toBe('-R$ 5,00')
        ->and($this->paper->close($session, $this->caixa, ['cash' => Money::parse('55')])->difference_cents->cents)->toBe(-500);
});

it('dinheiro que chega depois do caixa fechado entra no caixa aberto, sem virar receita de novo', function () {
    $noite = openCash($this->caixa);
    delivered($this->rui, $this->burger, 1, changeFor: '50');
    $this->paper->close($noite, $this->caixa, []);
    $semCaixa = delivered($this->rui, $this->burger, 2);
    expect($semCaixa->payments->first()->cash_session_id)->toBeNull();

    // Ninguém com caixa aberto: avisa e não perde o que já foi digitado.
    $this->actingAs($this->caixa);
    Livewire::test(Couriers::class)->call('start', $this->rui->id)->set('received', '100')->set('notes', 'conferido')
        ->call('settle')->assertHasErrors('received')->assertSee('Abra o caixa antes de receber')->assertSet('received', '100')->assertSet('notes', 'conferido');

    $manha = openCash($this->caixa, '10');
    Livewire::test(Couriers::class)->call('start', $this->rui->id)->assertSet('received', '110,00')->call('settle')->assertHasNoErrors();

    // 10 de fundo + 60 da venda que não tinha caixa + 30 da noite + 20 de troco.
    expect(drawer($manha))->toBe('R$ 120,00')->and($semCaixa->payments()->first()->cash_session_id)->toBe($manha->id);

    $this->paper->close($manha, $this->caixa, ['cash' => Money::parse('120')]);
    expect($manha->refresh()->difference_cents->isZero())->toBeTrue()
        ->and(FinancialEntry::where('source_ref', 'like', 'cash_session:%:cash')->get()->sum(fn ($entry) => $entry->amount_cents->cents))->toBe(9000);
});

it('com dois caixas abertos, o dinheiro sai de um e entra no outro', function () {
    $ana = userIn($this->tenant, ['caixa']);
    $daAna = openCash($ana);
    $this->travel(1)->minutes();
    $doCaixa = openCash($this->caixa);
    delivered($this->rui, $this->burger);
    expect(drawer($doCaixa))->toBe('R$ 30,00');

    $this->actingAs($ana);
    Livewire::test(Couriers::class)->call('start', $this->rui->id)->call('settle')->assertHasNoErrors();
    expect(drawer($doCaixa))->toBe('R$ 0,00')->and(drawer($daAna))->toBe('R$ 30,00')
        ->and(CashMovement::where('type', MovementType::Withdrawal)->sole()->reason)->toContain('Rui');
});

it('recusa a baixa quando as entregas mudaram e quando alguém já recebeu', function () {
    openCash($this->caixa);
    $first = delivered($this->rui, $this->burger);
    delivered($this->rui, $this->burger, 2);
    $this->actingAs($this->caixa);

    $page = Livewire::test(Couriers::class)->call('start', $this->rui->id)->assertSet('received', '90,00');
    app(ChangePaymentMethod::class)->handle($first, $first->payments->first()->id, 'pix', $this->caixa);
    $page->call('settle')->assertHasErrors('received')->assertSet('received', '60,00')->assertSee('mudaram enquanto você conferia');
    expect(CourierSettlement::count())->toBe(0);

    $other = Livewire::test(Couriers::class)->call('start', $this->rui->id);
    $page->call('settle')->assertHasNoErrors();
    $other->call('settle')->assertSet('courierId', null)->assertDispatched('toast');
    expect(CourierSettlement::count())->toBe(1);
});

it('entrega cancelada sai da conta do entregador', function () {
    openCash($this->caixa);
    $order = delivered($this->rui, $this->burger);
    app(ChangeOrderStatus::class)->cancelCompleted($order, $this->caixa, 'Marcado errado');
    expect(app(CourierCash::class)->pending())->toBeEmpty();
});

it('quem não usa desliga nas configurações, e ao religar começa do zero', function () {
    openCash($this->caixa);
    $dono = userIn($this->tenant, ['gerente']);
    $this->actingAs($dono);
    delivered($this->rui, $this->burger);
    Livewire::test(Board::class)->assertSee('R$ 30,00 em dinheiro com os entregadores');

    Livewire::test(EditSettings::class)->assertSet('track_courier_cash', true)->set('track_courier_cash', false)->call('save')->assertHasNoErrors();
    expect(Setting::read(CourierCash::SETTING))->toBeFalse()->and(app(CourierCash::class)->pending())->toBeEmpty();
    Livewire::test(Board::class)->assertDontSee('em dinheiro com os entregadores');
    Livewire::test(Couriers::class)->assertDontSee('Dinheiro com os entregadores');

    Livewire::test(EditSettings::class)->set('track_courier_cash', true)->call('save')->assertHasNoErrors();
    expect(CourierCash::enabled())->toBeTrue()->and(app(CourierCash::class)->pending())->toBeEmpty();
});

it('só quem opera o caixa recebe do entregador', function () {
    openCash($this->caixa);
    delivered($this->rui, $this->burger);
    $this->actingAs($this->rui);
    Livewire::test(Couriers::class)->call('start', $this->rui->id)->assertForbidden();
});
