<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Access\Audit;
use App\Modules\Access\Models\User;
use App\Modules\Access\Permission;
use App\Modules\Cash\CashLedger;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Events\OrderEdited;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\OrderPayment;
use App\Modules\Orders\OrderEditResult;
use App\Modules\Promotions\Models\Coupon;
use App\Modules\Promotions\Models\CouponRedemption;
use App\Modules\Stock\StockLedger;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inclui ou tira itens de um pedido que já entrou, enquanto ele está no restaurante.
 *
 * O que já estava no pedido mantém o preço da venda; o que entra usa o cardápio de agora. O total,
 * o cupom, o pagamento, o caixa e o estoque são acertados juntos, com o pedido travado.
 * Incluir exige orders.manage; tirar, orders.cancel ("Cancelar pedidos e itens").
 */
class EditOrder
{
    public function __construct(
        private readonly PlaceOrder $placeOrder,
        private readonly CashLedger $ledger,
        private readonly StockLedger $stock,
    ) {
    }

    /** Motivo para não dar para alterar, ou null quando dá. */
    public static function problem(Order $order): ?string
    {
        return match (true) {
            $order->status === OrderStatus::Dispatched => "O pedido #{$order->number} já saiu para entrega e não pode mais ser alterado.",
            $order->status->isFinal() => "O pedido #{$order->number} está \"{$order->status->label()}\" e não pode mais ser alterado.",
            default => null,
        };
    }

    /**
     * @param  array<int, int>  $quantities  id do item => quantidade que deve ficar (0 tira); o que não vier fica como está
     * @param  list<array<string, mixed>>  $lines  itens novos, no formato de PlaceOrder
     * @param  array<int, int>  $seen  id do item => quantidade que estava na tela: se outra pessoa mexeu antes, recusa
     */
    public function handle(Order $order, array $quantities, array $lines, array $seen, User $actor): OrderEditResult
    {
        if (! $actor->hasPermission(Permission::OrdersManage)) {
            $this->fail('status', 'Você não tem permissão para alterar pedidos.');
        }

        $priced = $lines === [] ? [] : $this->placeOrder->priced($lines);

        [$result, $event] = DB::connection('tenant')->transaction(function () use ($order, $quantities, $priced, $seen, $actor) {
            // A comanda é travada antes do pedido, como no fechamento da conta.
            $command = $order->command_id ? Command::lockForUpdate()->find($order->command_id) : null;
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($problem = self::problem($locked)) {
                $this->fail('status', $problem);
            }

            if ($locked->command_id !== $order->command_id || ($command && ! $command->status->isOpen())) {
                $this->fail('status', 'A conta desta mesa mudou. Volte para a comanda e confira.');
            }

            $items = $locked->items()->with([
                'addons', 'flavors', 'product.category', 'comboProducts.product.category',
                'combo.items.product.category', 'combo.items.product.sizes', 'combo.items.size',
            ])->get();

            if ($items->pluck('quantity', 'id')->all() != $seen) {
                $this->fail('changed', "Outra pessoa alterou o pedido #{$locked->number} agora há pouco. Confira os itens e faça a alteração de novo.");
            }

            $needBefore = $locked->stock_deducted_at ? $this->stock->requirements($locked) : null;
            $changes = [...$this->changeQuantities($items->all(), $quantities, $actor), ...$this->add($locked, $items->count(), $priced)];

            if ($changes === []) {
                $this->fail('status', 'Nada mudou no pedido.');
            }

            $locked->unsetRelation('items');
            $subtotal = $locked->items->reduce(fn (Money $sum, OrderItem $item) => $sum->add($item->total_cents), Money::zero());

            if ($locked->items->isEmpty()) {
                $this->fail('status', 'O pedido ficaria sem itens. Para isso, cancele o pedido.');
            }

            $before = $locked->total_cents;
            $quote = $this->quote($locked, $subtotal);
            $lostCoupon = $quote['lost_coupon'];

            $this->saveCoupon($locked, $quote['discount'], $lostCoupon !== null);
            $locked->fill([
                'subtotal_cents' => $subtotal,
                'discount_cents' => $quote['discount'],
                'total_cents' => $quote['total'],
                'coupon_code' => $lostCoupon ? null : $locked->coupon_code,
            ]);

            // Já estava pronto e entrou coisa nova: volta para a cozinha, e ninguém leva sem o item.
            if ($locked->status === OrderStatus::Ready && array_filter($changes, fn (array $change) => $change[1] > 0)) {
                $locked->fill(['status' => OrderStatus::Preparing, 'runner_id' => null, 'runner_claimed_at' => null]);
                $locked->history()->create(['from_status' => OrderStatus::Ready, 'to_status' => OrderStatus::Preparing, 'user_id' => $actor->id, 'note' => 'Itens incluídos']);
            }

            $locked->save();
            $money = $locked->command_id ? [] : $this->settle($locked, $quote['total'], $actor);

            if ($needBefore !== null) {
                $this->stock->orderEdited($locked, $needBefore, $actor);
            }

            $edit = $locked->edits()->create([
                'user_id' => $actor->id,
                'items' => array_map(fn (array $change) => ['quantity' => $change[1], 'name' => $change[0]->name, 'details' => $this->details($change[0])], $changes),
                'total_before_cents' => $before,
                'total_after_cents' => $quote['total'],
            ]);

            Audit::record('order.edited', $locked, [
                'numero' => $locked->number,
                'mudou' => $edit->summary(),
                'total_antes' => $before->format(),
                'total_depois' => $quote['total']->format(),
            ], $actor);

            $order->setRawAttributes($locked->getAttributes(), true)->setRelations([]);

            return [
                new OrderEditResult($edit, $quote['total'], $money['due'] ?? Money::zero(), $money['refunded'] ?? Money::zero(), $money['method'] ?? null, $lostCoupon, $money['lost_change'] ?? null),
                new OrderEdited($order, $edit, $changes),
            ];
        });

        event($event);

        return $result;
    }

    /**
     * Como ficam desconto, total e pagamento com outro subtotal (a tela mostra antes de salvar).
     *
     * @return array{discount: Money, total: Money, paid: Money, due: Money, refund: Money, lost_coupon: string|null, coupon_minimum: Money|null}
     */
    public function quote(Order $order, Money $subtotal): array
    {
        $coupon = $order->coupon_code ? $this->couponOf($order) : null;
        $lost = $coupon?->min_order_cents && $coupon->min_order_cents->greaterThan($subtotal);

        // O cupom já foi usado neste pedido: não se confere validade nem limite de novo, só o pedido mínimo.
        $discount = match (true) {
            $lost => Money::zero(),
            $coupon !== null => $coupon->discountFor($subtotal, $order->delivery_fee_cents),
            $order->discount_cents->greaterThan($subtotal) => $subtotal,
            default => $order->discount_cents,
        };

        $total = $subtotal->subtract($discount)->add($order->delivery_fee_cents);
        $paid = $order->amountPaid();

        return [
            'discount' => $discount,
            'total' => $total,
            'paid' => $paid,
            'due' => $order->command_id === null && $total->greaterThan($paid) ? $total->subtract($paid) : Money::zero(),
            'refund' => $paid->greaterThan($total) ? $paid->subtract($total) : Money::zero(),
            'lost_coupon' => $lost ? $order->coupon_code : null,
            'coupon_minimum' => $lost ? $coupon->min_order_cents : null,
        ];
    }

    /**
     * @param  list<OrderItem>  $items
     * @param  array<int, int>  $quantities
     * @return list<array{0: OrderItem, 1: int}>
     */
    private function changeQuantities(array $items, array $quantities, User $actor): array
    {
        $changes = [];

        foreach ($items as $item) {
            $wanted = (int) ($quantities[$item->id] ?? $item->quantity);
            $delta = $wanted - $item->quantity;

            if ($delta === 0) {
                continue;
            }

            if ($wanted < 0 || $wanted > PlaceOrder::MAX_QUANTITY) {
                $this->fail('status', 'Quantidade inválida.');
            }

            if ($delta < 0 && ! $actor->hasPermission(Permission::OrdersCancel)) {
                $this->fail('status', 'Você não tem permissão para tirar itens do pedido.');
            }

            $changes[] = [$item, $delta];

            if ($wanted === 0) {
                $item->delete();
            } else {
                // Preço da venda: o cardápio pode ter mudado desde então.
                $item->update(['quantity' => $wanted, 'total_cents' => $item->unit_price_cents->add($item->addons_cents)->multiply($wanted)]);
            }
        }

        return $changes;
    }

    /** @return list<array{0: OrderItem, 1: int}> */
    private function add(Order $order, int $current, array $priced): array
    {
        if ($current + count($priced) > PlaceOrder::MAX_LINES) {
            $this->fail('status', 'Pedido com itens demais.');
        }

        return array_map(fn (OrderItem $item) => [$item, $item->quantity], $this->placeOrder->addItems($order, $priced));
    }

    private function couponOf(Order $order): ?Coupon
    {
        return CouponRedemption::with('coupon')->where('order_id', $order->id)->first()?->coupon;
    }

    /** Cupom que deixou de valer volta para o cliente; o que continua guarda o desconto novo. */
    private function saveCoupon(Order $order, Money $discount, bool $lost): void
    {
        $redemption = CouponRedemption::where('order_id', $order->id);
        $lost ? $redemption->delete() : $redemption->update(['discount_cents' => $discount->cents]);
    }

    /**
     * Acerta o pagamento com o total novo. O que já foi recebido fica: a diferença a mais vira um
     * valor a receber, e a de menos sai do caixa como devolução.
     *
     * @return array{due: Money, refunded: Money, method: string|null, lost_change: Money|null}
     */
    private function settle(Order $order, Money $total, User $actor): array
    {
        $payments = $order->payments()->with('method')->get();
        $received = $payments->where('status', PaymentStatus::Paid);
        $pending = $payments->where('status', PaymentStatus::Pending)->values();
        $paid = $received->reduce(fn (Money $sum, OrderPayment $payment) => $sum->add($payment->amount_cents), Money::zero());
        $done = ['due' => Money::zero(), 'refunded' => Money::zero(), 'method' => null, 'lost_change' => null];

        // Nada recebido ainda, ou falta receber uma parte: um único valor a receber.
        if ($received->isEmpty() || $total->greaterThan($paid)) {
            $due = $total->subtract($paid);
            $open = $pending->first() ?? $order->payments()->make(['payment_method_id' => $received->last()?->payment_method_id, 'status' => PaymentStatus::Pending]);
            // O troco combinado não cobre mais o valor: a equipe combina de novo.
            $lostChange = $open->change_for_cents && $due->greaterThan($open->change_for_cents) ? $open->change_for_cents : null;
            $open->fill(['amount_cents' => $due, 'change_for_cents' => $lostChange ? null : $open->change_for_cents])->save();

            return ['due' => $due, 'method' => $open->method?->name, 'lost_change' => $lostChange] + $done;
        }

        $pending->each->delete();
        $refund = $paid->subtract($total);

        if ($refund->isZero()) {
            return $done;
        }

        if (! $actor->hasPermission(Permission::CashOperate)) {
            $this->fail('status', "O cliente já pagou {$paid->format()} e a alteração devolve {$refund->format()}. Só quem opera o caixa pode fazer isso.");
        }

        $left = $refund;

        foreach ($received->reverse() as $payment) {
            if ($left->isZero()) {
                break;
            }

            $part = $left->greaterThan($payment->amount_cents) ? $payment->amount_cents : $left;
            $this->ledger->refundPart($payment, $part, $actor, "Pedido #{$order->number} alterado");
            $left = $left->subtract($part);
        }

        return ['refunded' => $refund, 'method' => $received->last()->method?->name] + $done;
    }

    /** "Catupiry, Bacon · Obs.: sem cebola" */
    private function details(OrderItem $item): ?string
    {
        return collect([
            $item->addons->pluck('name')->implode(', '),
            $item->notes ? 'Obs.: '.$item->notes : null,
        ])->filter()->implode(' · ') ?: null;
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
