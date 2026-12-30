<?php

use App\Livewire\Tenant\Orders\Show;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Access\Models\User;
use App\Modules\Cash\CashLedger;
use App\Modules\Cash\Models\CashMovement;
use App\Modules\Cash\Models\CashSession;
use App\Modules\Cash\MovementType;
use App\Modules\Finance\Models\FinancialEntry;
use App\Modules\Menu\Models\Product;
use App\Modules\Messaging\Models\WhatsAppMessage;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\ChangePaymentMethod;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Actions\ManageCommand;
use App\Support\Money;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Pedido de retirada em dinheiro (com troco), já concluído por quem está no caixa. */
function finishedOrder(Product $product, ?User $actor, string $method = 'cash', ?string $coupon = null): Order
{
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($product)], 'fulfillment' => 'pickup', 'payment_method' => $method, 'coupon' => $coupon,
        'change_for' => $method === 'cash' && ! $coupon ? Money::parse('50') : null, 'customer' => ['name' => 'Rita', 'phone' => '11977775555'],
    ], OrderSource::Online);

    foreach ([OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed] as $status) {
        app(ChangeOrderStatus::class)->handle($order, $status, $actor);
    }

    return $order->fresh();
}

/** @return array<string, string> saldo do caixa por forma (só as que têm valor) */
function cashBalance(CashSession $session): array
{
    return array_map(fn (Money $m) => $m->format(), array_filter($session->fresh()->expectedByMethod(), fn (Money $m) => ! $m->isZero()));
}

/** @return array<string, Money> tudo contado certo, para fechar sem diferença */
function countedAsExpected(CashSession $session): array
{
    return $session->fresh()->expectedByMethod();
}

it('o gerente cancela um pedido concluído: estorna no caixa, registra e não avisa o cliente', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $caixa = userIn($tenant, ['caixa']);
    $gerente = userIn($tenant, ['gerente']);
    $session = openCash($caixa, '100');
    $order = finishedOrder($burger, $caixa);
    expect(cashBalance($session))->toBe(['cash' => 'R$ 130,00']);

    // Caixa não cancela; o botão aparece só para quem pode.
    Livewire::actingAs($caixa)->test(Show::class, ['order' => $order])->assertDontSee('Cancelar pedido')->call('startCancelling')->assertForbidden();

    Livewire::actingAs($gerente)->test(Show::class, ['order' => $order])
        ->assertSee('Cancelar pedido')->call('startCancelling')->assertSee('já foi concluído')
        ->call('cancel')->assertHasErrors(['cancelReason'])
        ->set('cancelReason', 'Lançado em dobro')->call('cancel')->assertHasNoErrors()
        ->assertSee('Lançado em dobro')->assertDontSee('Cancelar pedido')->assertDontSee('Trocar forma de pagamento');

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->payments()->sole()->status)->toBe(PaymentStatus::Refunded)
        ->and(cashBalance($session))->toBe(['cash' => 'R$ 100,00'])
        ->and(AuditLog::where('action', 'order.cancelled')->where('subject_id', $order->id)->exists())->toBeTrue()
        ->and(WhatsAppMessage::where('order_id', $order->id)->where('event', 'cancelled')->exists())->toBeFalse();

    // Não dá para estornar duas vezes.
    expect(fn () => app(ChangeOrderStatus::class)->cancelCompleted($order->fresh(), $gerente, 'de novo'))->toThrow(ValidationException::class);
    expect(CashMovement::where('type', MovementType::Refund)->count())->toBe(1);
});

it('com o caixa da venda já fechado, o estorno sai do que está aberto agora e o financeiro acompanha', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $caixa = userIn($tenant, ['caixa']);
    $gerente = userIn($tenant, ['gerente']);
    $first = openCash($caixa);
    $order = finishedOrder($burger, $caixa, 'pix');
    app(CashLedger::class)->close($first, $caixa, countedAsExpected($first));

    // Sem caixa aberto, recusa: o valor sumiria das contas.
    Livewire::actingAs($gerente)->test(Show::class, ['order' => $order])->call('startCancelling')
        ->set('cancelReason', 'Cliente devolveu')->call('cancel')->assertHasErrors(['status'])->assertSee('Abra um caixa');
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);

    $second = openCash($caixa);
    app(ChangeOrderStatus::class)->cancelCompleted($order->fresh(), $gerente, 'Cliente devolveu');
    expect($second->movements()->sole()->type)->toBe(MovementType::Refund);

    // O dia só teve estorno em Pix: vira saída na conta, e não some.
    app(CashLedger::class)->close($second, $caixa, countedAsExpected($second));
    $entries = FinancialEntry::where('source_ref', 'like', 'cash_session:%:pix')->orderBy('id')->get();
    expect($entries->pluck('kind')->all())->toBe(['receivable', 'payable'])
        ->and($entries->map(fn ($e) => $e->amount_cents->format())->all())->toBe(['R$ 30,00', 'R$ 30,00'])
        ->and($entries->last()->description)->toStartWith('Estornos');
});

it('quem cancela por uma tela desatualizada não desfaz um pedido que acabou de ser concluído', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $gerente = userIn($tenant, ['gerente']);
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($burger)], 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'customer' => ['name' => 'Rita', 'phone' => '11977775555'],
    ], OrderSource::Online);
    $screen = Livewire::actingAs($gerente)->test(Show::class, ['order' => $order])->call('startCancelling')->assertDontSee('já foi concluído');

    foreach ([OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed] as $status) {
        app(ChangeOrderStatus::class)->handle($order, $status, $gerente);
    }

    $screen->set('cancelReason', 'demorou')->call('cancel')->assertHasErrors(['status']);
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('não cancela nem troca depois de 7 dias, nem pedido de mesa', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $gerente = userIn($tenant, ['gerente']);
    openCash($gerente);
    $old = finishedOrder($burger, $gerente);

    $commands = app(ManageCommand::class);
    $command = $commands->open($t1, null, 2, $gerente);
    $table = app(PlaceOrder::class)->handle(['lines' => [line($burger)], 'fulfillment' => 'table', 'command_id' => $command->id], OrderSource::Table, $gerente);
    $table->update(['status' => OrderStatus::Completed, 'completed_at' => now()]);
    expect(fn () => app(ChangeOrderStatus::class)->cancelCompleted($table, $gerente, 'erro'))->toThrow(ValidationException::class, 'comanda');

    $this->travel(Order::CORRECTION_DAYS + 1)->days();
    expect(fn () => app(ChangeOrderStatus::class)->cancelCompleted($old, $gerente, 'erro'))->toThrow(ValidationException::class, '7 dias');
    Livewire::actingAs($gerente)->test(Show::class, ['order' => $old])->assertDontSee('Cancelar pedido')->assertDontSee('Trocar forma de pagamento');
});

it('troca a forma de pagamento de um pedido concluído e acerta o caixa', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $caixa = userIn($tenant, ['caixa']);
    $garcom = userIn($tenant, ['garcom']);
    $session = openCash($caixa);
    $order = finishedOrder($burger, $caixa);
    $payment = $order->payments()->sole();

    // Dinheiro já recebido: só quem opera o caixa.
    Livewire::actingAs($garcom)->test(Show::class, ['order' => $order])->assertDontSee('Trocar forma de pagamento')
        ->call('startChangingPayment', $payment->id)->assertForbidden();

    Livewire::actingAs($caixa)->test(Show::class, ['order' => $order])->call('startChangingPayment', $payment->id)
        ->call('changePayment')->assertHasErrors(['newMethod'])
        ->set('newMethod', 'cash')->call('changePayment')->assertHasErrors(['newMethod'])
        ->set('newMethod', 'inventada')->call('changePayment')->assertHasErrors(['newMethod'])
        ->set('newMethod', 'pix')->call('changePayment')->assertHasNoErrors()->assertSet('changingPayment', null);

    expect($payment->fresh()->method->code)->toBe('pix')
        ->and($payment->fresh()->change_for_cents)->toBeNull()
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Paid)
        ->and(cashBalance($session))->toBe(['pix' => 'R$ 30,00'])
        ->and(AuditLog::where('action', 'order.payment_changed')->where('subject_id', $order->id)->exists())->toBeTrue();

    // Cancelado depois da troca: o estorno sai da forma nova.
    app(ChangeOrderStatus::class)->cancelCompleted($order->fresh(), userIn($tenant, ['gerente']), 'Desistiu');
    expect(cashBalance($session))->toBe([]);
});

it('troca a forma antes de receber sem mexer no caixa', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $cozinha = userIn($tenant, ['garcom']);
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($burger)], 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'customer' => ['name' => 'Rita', 'phone' => '11977775555'],
    ], OrderSource::Online);

    Livewire::actingAs($cozinha)->test(Show::class, ['order' => $order])->call('startChangingPayment', $order->payments()->sole()->id)
        ->set('newMethod', 'cash')->call('changePayment')->assertHasNoErrors();

    expect($order->payments()->sole()->method->code)->toBe('cash')
        ->and($order->payments()->sole()->status)->toBe(PaymentStatus::Pending)
        ->and(CashMovement::count())->toBe(0);
});

it('a tela aberta antes de concluir não deixa quem não opera o caixa mexer no valor recebido', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $order = finishedOrder($burger, null, 'pix');

    expect(fn () => app(ChangePaymentMethod::class)->handle($order, $order->payments()->sole()->id, 'cash', userIn($tenant, ['garcom'])))
        ->toThrow(ValidationException::class, 'opera o caixa');
});

it('conclui, com o caixa aberto, um pedido que saiu de graça pelo cupom', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $caixa = userIn($tenant, ['caixa']);
    $session = openCash($caixa);
    makeCoupon(['code' => 'GRATIS', 'type' => 'percent', 'percent' => 100]);
    $order = finishedOrder($burger, $caixa, 'pix', 'GRATIS');

    expect($order->status)->toBe(OrderStatus::Completed)->and($order->total_cents->isZero())->toBeTrue()->and($session->movements()->count())->toBe(0);
});

it('na página do pedido o aviso de pedidos novos vem encolhido, para não cobrir a troca de pagamento', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($burger)], 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'customer' => ['name' => 'Rita', 'phone' => '11977775555'],
    ], OrderSource::Online);

    $this->actingAs(userIn($tenant, ['gerente']))->get(tenantUrl($tenant, "/pedidos/{$order->id}"))->assertOk()
        ->assertSee('Trocar forma de pagamento')->assertSee('compact: true', false);
});
