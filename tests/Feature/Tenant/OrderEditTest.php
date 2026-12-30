<?php

use App\Livewire\Tenant\Delivery\Board as DeliveryBoard;
use App\Livewire\Tenant\Orders\Board;
use App\Livewire\Tenant\Orders\Edit;
use App\Livewire\Tenant\Orders\Show;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Cash\CashLedger;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Combo;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\EditOrder;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderEdit;
use App\Modules\Orders\OrderEditResult;
use App\Modules\Orders\PixAccount;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Promotions\CouponType;
use App\Modules\Promotions\Models\CouponRedemption;
use App\Modules\Push\Transports\FakePushTransport;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\MovementType;
use App\Modules\Tables\Actions\ManageCommand;
use App\Support\Money;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => FakePushTransport::reset());

/** Pedido de retirada: 2 hambúrgueres (R$ 30) e 1 refrigerante (R$ 8) = R$ 68. */
function lunchOrder(array $shop, string $method = 'cash', array $extra = []): Order
{
    return app(PlaceOrder::class)->handle($extra + [
        'lines' => [line($shop['burger'], 2), line($shop['soda'])],
        'fulfillment' => 'pickup',
        'customer' => ['name' => 'Rita', 'phone' => '11977775555'],
        'payment_method' => $method,
    ], OrderSource::Online);
}

/**
 * Altera como a tela faz: $quantities na ordem dos itens (null = fica como está).
 *
 * @param  list<int|null>  $quantities
 */
function editOrder(Order $order, User $actor, array $quantities = [], array $lines = [], ?array $seen = null): OrderEditResult
{
    $items = Order::find($order->id)->items;
    $wanted = [];

    foreach ($quantities as $i => $quantity) {
        if ($quantity !== null) {
            $wanted[$items[$i]->id] = $quantity;
        }
    }

    return app(EditOrder::class)->handle(Order::find($order->id), $wanted, $lines, $seen ?? $items->pluck('quantity', 'id')->all(), $actor);
}

function editError(Closure $edit): string
{
    try {
        $edit();
    } catch (ValidationException $e) {
        return collect($e->errors())->flatten()->first();
    }

    return 'nenhum erro';
}

/** @return list<string> "forma valor situação" */
function paymentsOf(Order $order): array
{
    return $order->payments()->with('method')->get()->map(fn ($p) => "{$p->method->code} {$p->amount_cents->format()} {$p->status->value}")->all();
}

function advanceTo(Order $order, OrderStatus ...$steps): void
{
    foreach ($steps as $step) {
        app(ChangeOrderStatus::class)->handle($order, $step);
    }
}

it('inclui e tira itens: o que já estava mantém o preço da venda, e o novo usa o cardápio de agora', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = lunchOrder($shop);
    $shop['burger']->update(['price_cents' => Money::parse('40')]);
    $shop['soda']->update(['price_cents' => Money::parse('10')]);

    $result = editOrder($order, $dono, [3, 0], [line($shop['soda'], 2)]);

    $order->refresh();
    expect($order->items->map(fn ($i) => "{$i->quantity} {$i->name} {$i->total_cents->format()}")->all())->toBe(['3 Hambúrguer R$ 90,00', '2 Refrigerante R$ 20,00'])
        ->and($order->subtotal_cents->format())->toBe('R$ 110,00')
        ->and($order->total_cents->format())->toBe('R$ 110,00')
        ->and($order->status)->toBe(OrderStatus::Received)
        ->and(paymentsOf($order))->toBe(['cash R$ 110,00 pending'])
        ->and($result->message($order->number))->toBe("Pedido #{$order->number} alterado. Novo total: R\$ 110,00.")
        ->and($result->needsAttention())->toBeFalse();

    $edit = OrderEdit::sole();
    expect($edit->summary())->toBe('+ 1× Hambúrguer, − 1× Refrigerante, + 2× Refrigerante')
        ->and($edit->total_before_cents->format())->toBe('R$ 68,00')
        ->and($edit->total_after_cents->format())->toBe('R$ 110,00')
        ->and($edit->user_id)->toBe($dono->id)
        ->and(AuditLog::where('action', 'order.edited')->where('subject_id', $order->id)->sole()->toJson(JSON_UNESCAPED_UNICODE))->toContain('+ 2× Refrigerante');
});

it('quem atende inclui, mas só quem pode cancelar tira; quem entrega não altera', function (string $role) {
    $shop = salon();
    $user = userIn($shop['tenant'], [$role]);
    $order = lunchOrder($shop);

    editOrder($order, $user, [3]);
    expect(editError(fn () => editOrder($order, $user, [2])))->toContain('permissão para tirar itens')
        ->and(editError(fn () => editOrder($order, $user, [0], [line($shop['soda'])])))->toContain('permissão para tirar itens')
        ->and($order->fresh()->total_cents->format())->toBe('R$ 98,00')
        ->and($order->items()->count())->toBe(2);

    // Na tela, o botão de diminuir não passa do que já estava no pedido.
    [$burger] = $order->items()->pluck('id')->all();
    Livewire::actingAs($user)->test(Edit::class, ['order' => $order])->assertSee('Você pode incluir itens')
        ->call('setItem', $burger, 1)->assertSet("quantities.{$burger}", 3)->call('setItem', $burger, 4)->assertSet("quantities.{$burger}", 4);

    $courier = userIn($shop['tenant'], ['entregador']);
    expect(editError(fn () => editOrder($order, $courier, [4])))->toContain('permissão para alterar');
    $this->actingAs($courier)->get(tenantUrl($shop['tenant'], "/pedidos/{$order->id}/alterar"))->assertForbidden();
})->with(['garcom', 'caixa', 'cozinha']);

it('recusa pedido que já saiu ou terminou, sem itens, sem mudança, e item fora do cardápio', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = lunchOrder($shop);

    expect(editError(fn () => editOrder($order, $dono, [0, 0])))->toContain('cancele o pedido')
        ->and(editError(fn () => editOrder($order, $dono, [2, 1])))->toBe('Nada mudou no pedido.')
        ->and(editError(fn () => editOrder($order, $dono, [100])))->toBe('Quantidade inválida.')
        ->and(editError(fn () => editOrder($order, $dono, [], array_fill(0, 49, line($shop['soda'])))))->toContain('itens demais');
    $shop['soda']->update(['is_available' => false]);
    expect(editError(fn () => editOrder($order, $dono, [], [line($shop['soda'])])))->toContain('esgotado');

    advanceTo($order, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed);
    expect(editError(fn () => editOrder($order, $dono, [1])))->toContain('não pode mais ser alterado');

    $delivery = couponOrder($shop['burger'], null);
    advanceTo($delivery, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Dispatched);
    expect(editError(fn () => editOrder($delivery, $dono, [1])))->toContain('já saiu para entrega')
        ->and(OrderEdit::count())->toBe(0)
        ->and($order->fresh()->total_cents->format())->toBe('R$ 68,00');

    $this->actingAs($dono);
    Livewire::test(Edit::class, ['order' => $delivery])->assertRedirect(route('orders.show', $delivery));
    Livewire::test(Show::class, ['order' => $delivery])->assertDontSee('Alterar itens');
});

it('duas pessoas alterando juntas: a segunda confere os itens antes de salvar', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = lunchOrder($shop);
    [$burger, $soda] = $order->items()->pluck('id')->all();

    $page = Livewire::actingAs($dono)->test(Edit::class, ['order' => $order])->call('setItem', $burger, 1)->call('addProduct', $shop['soda']->id);
    editOrder($order, $dono, [5]);

    $page->call('save')->assertHasErrors(['status'])->assertSee('Outra pessoa alterou')
        ->assertSet('seen', [$burger => 5, $soda => 1])->assertSet('quantities', [$burger => 5, $soda => 1])->assertCount('cart', 1);
    expect($order->fresh()->total_cents->format())->toBe('R$ 158,00')->and(OrderEdit::count())->toBe(1);

    $page->call('save')->assertHasNoErrors()->assertRedirect(route('orders.show', $order));
    expect($order->fresh()->total_cents->format())->toBe('R$ 166,00');
});

it('o cupom acompanha o total novo e sai quando o pedido fica abaixo do mínimo', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    makeCoupon(['min_order_cents' => Money::parse('50'), 'usage_limit' => 1]);
    $order = couponOrder($shop['burger'], 'PROMO10', 2, 'pickup'); // 60 − 6

    // O cupom já esgotou (foi usado aqui mesmo): continua valendo neste pedido.
    editOrder($order, $dono, [3]);
    expect($order->fresh()->only(['discount_cents', 'total_cents']))->toEqual(['discount_cents' => Money::parse('9'), 'total_cents' => Money::parse('81')])
        ->and(CouponRedemption::sole()->discount_cents->cents)->toBe(900);

    Livewire::actingAs($dono)->test(Edit::class, ['order' => $order])->call('setItem', $order->items()->value('id'), 1)->assertSee('vale a partir de R$ 50,00');
    $result = editOrder($order, $dono, [1]);
    $order->refresh();
    expect($order->coupon_code)->toBeNull()
        ->and($order->discount_cents->isZero())->toBeTrue()
        ->and($order->total_cents->format())->toBe('R$ 30,00')
        ->and(CouponRedemption::count())->toBe(0)
        ->and($result->message(7))->toContain('O cupom PROMO10 deixou de valer')
        ->and($result->needsAttention())->toBeTrue();
});

it('entrega grátis com a taxa maior que os itens é aceita, no pedido novo e no alterado', function () {
    $shop = salon();
    Setting::write('delivery_fee_cents', 1200);
    makeCoupon(['code' => 'GRATIS', 'type' => CouponType::FreeDelivery, 'percent' => null, 'per_customer_limit' => null]);

    expect(couponOrder($shop['soda'], 'GRATIS', 1)->total_cents->format())->toBe('R$ 8,00');

    $order = couponOrder($shop['soda'], 'GRATIS', 3, 'delivery', '11966665555');
    editOrder($order, createTenantUser($shop['tenant']), [1]);
    expect($order->fresh()->total_cents->format())->toBe('R$ 8,00');
});

it('o desconto dado à mão não passa dos itens que sobraram', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($shop['burger']), line($shop['soda'])], 'fulfillment' => 'pickup', 'payment_method' => 'cash', 'discount' => Money::parse('10'),
    ], OrderSource::Counter, $dono);

    editOrder($order, $dono, [0]);
    expect($order->fresh()->only(['discount_cents', 'total_cents']))->toEqual(['discount_cents' => Money::parse('8'), 'total_cents' => Money::zero()])
        ->and(paymentsOf($order))->toBe(['cash R$ 0,00 pending']);
});

it('o troco combinado sai quando não cobre mais o total', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = lunchOrder($shop, extra: ['change_for' => Money::parse('100')]);

    editOrder($order, $dono, [3]); // 98
    expect($order->payments()->sole()->change()->format())->toBe('R$ 2,00');

    $result = editOrder($order, $dono, [4]); // 128
    expect($order->payments()->sole()->change_for_cents)->toBeNull()
        ->and($result->message(1))->toContain('O troco era para R$ 100,00');
});

it('pedido já pago: a diferença a mais fica a receber, e o caixa recebe só ela', function () {
    $shop = pixShop();
    $dono = createTenantUser($shop['tenant']);
    $session = openCash($dono);
    $order = lunchOrder($shop, 'pix', ['fulfillment' => 'delivery', 'address' => ['street' => 'Rua A', 'number' => '1', 'district' => 'Centro']]);
    app(ChangeOrderStatus::class)->markPaid($order, $dono);

    $result = editOrder($order, $dono, [], [line($shop['soda'])]);
    $order = $order->fresh();
    expect(paymentsOf($order))->toBe(['pix R$ 68,00 paid', 'pix R$ 8,00 pending'])
        ->and($result->message(3))->toBe('Pedido #3 alterado. Novo total: R$ 76,00. Falta receber R$ 8,00 (Pix).')
        ->and($order->isPaid())->toBeFalse()
        ->and($order->isPartlyPaid())->toBeTrue()
        // O QR do cliente cobra só a diferença.
        ->and(PixAccount::current()->charge($order)['amount'])->toBe('R$ 8,00');

    $url = tenantUrl($shop['tenant'], "/cardapio/pedido/{$order->public_token}");
    asCustomer($shop['tenant'], fn () => $this->get($url))->assertSee('É só a diferença')->assertSee('Pix · R$ 68,00 · Pago')->assertSee('Entrou: 1× Refrigerante');

    // Outra alteração acerta a mesma diferença, sem criar uma terceira parte.
    editOrder($order, $dono, [null, null, 2]);
    expect(paymentsOf($order))->toBe(['pix R$ 68,00 paid', 'pix R$ 16,00 pending']);

    $this->actingAs($dono);
    Livewire::test(Board::class)->assertSee('Pix a conferir: R$ 16,00')->assertSee('Confirmar o Pix de R$ 16,00');
    advanceTo($order->fresh(), OrderStatus::Preparing, OrderStatus::Ready);
    Livewire::test(DeliveryBoard::class)->assertSee('R$ 16,00')->assertSee('R$ 68,00 já foram pagos')->assertDontSee('R$ 84,00');

    app(ChangeOrderStatus::class)->markPaid($order->fresh(), $dono);
    expect(cashBalance($session))->toBe(['pix' => 'R$ 84,00'])->and($order->fresh()->isPaid())->toBeTrue();
});

it('pedido já pago: a diferença a menos sai do caixa, e só quem opera o caixa devolve', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $session = openCash($dono);
    $order = lunchOrder($shop, 'pix');
    app(ChangeOrderStatus::class)->markPaid($order, $dono);
    editOrder($order, $dono, [], [line($shop['soda'])]); // falta receber 8

    // Volta ao que era: some o valor a receber, sem mexer no caixa.
    editOrder($order, $dono, [null, null, 0]);
    expect(paymentsOf($order))->toBe(['pix R$ 68,00 paid'])->and(cashBalance($session))->toBe(['pix' => 'R$ 68,00']);

    Role::create(['name' => 'Chefe de cozinha', 'slug' => 'chefe'])->syncPermissions(['orders.view', 'orders.manage', 'orders.cancel']);
    $chefe = userIn($shop['tenant'], ['chefe']);
    expect(editError(fn () => editOrder($order, $chefe, [1])))->toContain('Só quem opera o caixa')
        ->and($order->items()->count())->toBe(2);

    $result = editOrder($order, $dono, [1]);
    expect(paymentsOf($order))->toBe(['pix R$ 38,00 paid'])
        ->and($result->message(3))->toBe('Pedido #3 alterado. Novo total: R$ 38,00. Devolva R$ 30,00 ao cliente (Pix).')
        ->and(cashBalance($session))->toBe(['pix' => 'R$ 38,00']);

    // Cancelar depois devolve só o que sobrou: o caixa zera.
    app(ChangeOrderStatus::class)->handle($order->fresh(), OrderStatus::Cancelled, $dono, 'Desistiu');
    expect(cashBalance($session))->toBe([]);
});

it('com o caixa do pagamento já fechado, a devolução espera um caixa aberto', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $session = openCash($dono);
    $order = lunchOrder($shop, 'pix');
    app(ChangeOrderStatus::class)->markPaid($order, $dono);
    app(CashLedger::class)->close($session, $dono, countedAsExpected($session));

    expect(editError(fn () => editOrder($order, $dono, [1])))->toContain('Abra um caixa')
        ->and($order->fresh()->total_cents->format())->toBe('R$ 68,00')
        ->and($order->items()->sum('quantity'))->toBe(3);

    $other = openCash($dono, '100');
    editOrder($order, $dono, [1]);
    expect($other->fresh()->expectedByMethod()['pix']->cents)->toBe(-3000);
});

it('o estoque baixa o que entrou, e o que saiu depois do preparo vira perda', function () {
    $k = kitchen();
    $dono = createTenantUser($k['tenant']);
    $order = pizzaOrder($k, 2, withBacon: false);

    // Antes do preparo nada foi baixado: a alteração também não mexe.
    editOrder($order, $dono, [3]);
    expect(StockMovement::whereNotNull('order_id')->count())->toBe(0);
    advanceTo($order->fresh(), OrderStatus::Preparing);
    expect($k['cheese']->fresh()->quantity)->toBe('4.400')->and($k['box']->fresh()->quantity)->toBe('97.000');

    editOrder($order, $dono, [4]);
    expect($k['cheese']->fresh()->quantity)->toBe('4.200')->and($k['box']->fresh()->quantity)->toBe('96.000');

    editOrder($order, $dono, [1]);
    $sum = fn (MovementType $type) => (float) StockMovement::where('order_id', $order->id)->where('stock_item_id', $k['box']->id)->where('type', $type)->sum('quantity');
    expect($k['cheese']->fresh()->quantity)->toBe('4.200')
        ->and($k['box']->fresh()->quantity)->toBe('96.000')
        ->and($sum(MovementType::Sale))->toBe(-1.0)
        ->and($sum(MovementType::Loss))->toBe(-3.0);

    app(ChangeOrderStatus::class)->handle($order->fresh(), OrderStatus::Cancelled, $dono, 'Desistiu');
    expect($sum(MovementType::Sale))->toBe(0.0)->and($sum(MovementType::Loss))->toBe(-4.0)->and($k['box']->fresh()->quantity)->toBe('96.000');
});

it('pedido pronto com item novo volta para o preparo; só tirando, continua pronto', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = lunchOrder($shop);
    advanceTo($order, OrderStatus::Preparing, OrderStatus::Ready);

    editOrder($order, $dono, [1]);
    expect($order->fresh()->status)->toBe(OrderStatus::Ready);

    Livewire::actingAs($dono)->test(Edit::class, ['order' => $order])->assertDontSee('volta para')->call('addProduct', $shop['soda']->id)->assertSee('volta para');
    editOrder($order, $dono, [], [line($shop['soda'])]);
    expect($order->fresh()->status)->toBe(OrderStatus::Preparing)
        ->and($order->history()->get()->last()->only(['from_status', 'to_status', 'note']))->toBe(['from_status' => OrderStatus::Ready, 'to_status' => OrderStatus::Preparing, 'note' => 'Itens incluídos']);

    advanceTo($order->fresh(), OrderStatus::Ready, OrderStatus::Completed);
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('cada setor imprime só o que mudou nele, e a expedição recebe o pedido inteiro de novo', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $before = lunchOrder($shop); // antes de existir impressora
    $kitchen = PrintStation::create(['name' => 'Cozinha', 'is_default' => true]);
    $bar = PrintStation::create(['name' => 'Bar']);
    $dispatch = PrintStation::create(['name' => 'Expedição', 'prints_full_order' => true]);
    $shop['soda']->update(['category_id' => Category::create(['name' => 'Bebidas', 'print_station_id' => $bar->id])->id]);
    $combo = Combo::create(['name' => 'Combo da casa', 'price_cents' => Money::parse('35')]);
    $combo->items()->createMany([['product_id' => $shop['burger']->id, 'quantity' => 1], ['product_id' => $shop['soda']->id, 'quantity' => 2]]);

    editOrder($before, $dono, [1]);
    expect(PrintJob::count())->toBe(0);

    $order = lunchOrder($shop, 'pix');
    PrintJob::query()->delete();
    editOrder($order, $dono, [1]);
    expect(PrintJob::count())->toBe(0); // o papel do pedido não existe mais na fila: nada a corrigir

    $order = lunchOrder($shop, 'pix');
    $last = PrintJob::max('id');
    $new = function () use (&$last) {
        $jobs = PrintJob::where('id', '>', $last)->get()->keyBy('print_station_id');
        $last = PrintJob::max('id');

        return $jobs;
    };

    editOrder($order, $dono, [1], [['notes' => 'bem passado'] + line($shop['burger'])]);
    $jobs = $new();
    expect($jobs->keys()->sort()->values()->all())->toBe([$kitchen->id, $dispatch->id])
        ->and(ticketText($jobs[$kitchen->id]))->toContain('*** PEDIDO ALTERADO ***')->toContain(">>> TIRAR\n1x Hambúrguer")->toContain(">>> INCLUIR\n1x Hambúrguer")->toContain('OBS: bem passado')->not->toContain('Refrigerante')
        ->and($jobs[$kitchen->id]->title)->toBe("Pedido #{$order->number} alterado")
        ->and(ticketText($jobs[$dispatch->id]))->toContain('PEDIDO ALTERADO')->toContain('1x Refrigerante')->toContain('TOTAL');

    editOrder($order, $dono, [], [['type' => 'combo', 'id' => $combo->id, 'quantity' => 2]]);
    expect(ticketText($new()[$bar->id]))->toContain('2x Combo da casa')->toContain('- 4x Refrigerante')->not->toContain('Hambúrguer');

    // Combo tirado: o item já não está no banco, e o setor ainda recebe o aviso.
    editOrder($order, $dono, [null, null, null, 0]);
    expect(ticketText($new()[$bar->id]))->toContain(">>> TIRAR\n2x Combo da casa")->toContain('- 4x Refrigerante');
});

it('pedido de mesa: a conta acompanha, e com a conta fechada não dá mais', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $manage = app(ManageCommand::class);
    $command = $manage->open($shop['t1'], null, 2, $dono);
    $order = $manage->addItems($command, [line($shop['burger'], 2), line($shop['soda'])], $dono);
    $this->actingAs($dono);

    Livewire::test(CommandPage::class, ['command' => $command])->assertSee(route('orders.edit', $order), false);
    $page = Livewire::test(Edit::class, ['order' => $order])->call('setItem', $order->items()->value('id'), 1)->assertDontSee('Falta receber');
    $page->call('save')->assertHasNoErrors()->assertRedirect(route('tables.command', $command));
    expect($command->fresh()->itemsSubtotal()->format())->toBe('R$ 38,00')->and($order->payments()->count())->toBe(0);

    $stale = Livewire::test(Edit::class, ['order' => $order])->call('addProduct', $shop['soda']->id);
    openCash($dono);
    $manage->close($command->fresh(), $dono, [['method' => 'pix', 'amount' => Money::parse('38')]], serviceFee: false);
    $stale->call('save')->assertHasErrors(['status']);
    expect($order->fresh()->total_cents->format())->toBe('R$ 38,00');
});

it('a cozinha vê e ouve o que mudou, e o cliente é avisado', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $order = lunchOrder($shop);
    $base = tenantUrl($shop['tenant'], "/cardapio/pedido/{$order->public_token}");
    asCustomer($shop['tenant'], fn () => $this->postJson($base.'/avisos', browserSubscription()))->assertSuccessful();
    asCustomer($shop['tenant'], fn () => $this->getJson($base.'/status'))->assertJsonPath('edit', 0);
    $this->actingAs($dono);
    $board = Livewire::test(Board::class)->assertDontSee('Alterado às')->assertSee(route('orders.edit', $order), false);

    editOrder($order, $dono, [null, 0], [['notes' => 'sem cebola'] + line($shop['burger'])]);

    $board->call('$refresh')->assertDispatched('new-order')->assertDispatched('toast', fn ($name, $params) => str_contains($params['message'], 'alterado: − 1× Refrigerante, + 1× Hambúrguer'))
        ->assertSee('Alterado às')->assertSee('Tirar 1× Refrigerante')->assertSee('Incluir 1× Hambúrguer')->assertSee('Obs.: sem cebola');
    $board->call('$refresh')->assertNotDispatched('new-order');
    Livewire::test(Board::class)->assertNotDispatched('new-order')->assertSee('Alterado às'); // abriu depois: vê, sem tocar
    Livewire::test(Show::class, ['order' => $order])->assertSee('Alterações')->assertSee('R$ 68,00 → R$ 90,00')->assertSee('Alterar itens');

    expect(json_encode(customerPushes($order), JSON_UNESCAPED_UNICODE))->toContain("Pedido #{$order->number} alterado")->toContain('Novo total: R$ 90,00');
    asCustomer($shop['tenant'], fn () => $this->getJson($base.'/status'))->assertJsonPath('edit', OrderEdit::sole()->id)->assertJsonPath('total', 'R$ 90,00');
    asCustomer($shop['tenant'], fn () => $this->get($base))->assertSee('O restaurante alterou este pedido')->assertSee('Saiu: 1× Refrigerante')->assertSee('Entrou: 1× Hambúrguer');
});

it('a tela mostra antes de salvar o que devolver ou receber, e o aviso fica na página do pedido', function () {
    $shop = pixShop();
    $dono = createTenantUser($shop['tenant']);
    openCash($dono);
    $order = lunchOrder($shop, 'pix');
    [$burger, $soda] = $order->items()->pluck('id')->all();
    $this->actingAs($dono);

    // O cliente pode já ter pago o valor antigo: confirma ali mesmo e cobra só a diferença.
    $page = Livewire::test(Edit::class, ['order' => $order])->assertSee('ainda não foi confirmado')->call('confirmPix')->assertDontSee('ainda não foi confirmado');
    $page->call('addProduct', $shop['soda']->id)->assertSee('Falta receber R$ 8,00')
        ->call('setItem', $burger, 0)->assertSee('Sai do pedido')->assertSee('Devolver R$ 52,00')->assertSee('R$ 16,00')
        ->call('setItem', $soda, 0)->call('setQuantity', $page->get('cart')[0]['key'], 0)->assertSee('ficaria sem itens')
        ->call('setItem', $soda, 1)->call('save')->assertHasNoErrors()->assertRedirect(route('orders.show', $order));

    expect($order->fresh()->total_cents->format())->toBe('R$ 8,00')->and(session('order_notice'))->toContain('Devolva R$ 60,00 ao cliente (Pix)');
    $this->withSession(['order_notice' => 'Devolva R$ 60,00 ao cliente (Pix).'])->get(tenantUrl($shop['tenant'], "/pedidos/{$order->id}"))->assertOk()->assertSee('Devolva R$ 60,00');
});
