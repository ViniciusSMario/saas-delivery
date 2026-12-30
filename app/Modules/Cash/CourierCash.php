<?php

namespace App\Modules\Cash;

use App\Modules\Access\Models\User;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPayment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Dinheiro que está com os entregadores: entregas concluídas e pagas em dinheiro, até ele
 * entregar no caixa (SettleCourier). A venda já entrou no caixa quando a entrega foi concluída.
 */
class CourierCash
{
    /** O restaurante controla isso? Quem não quer desliga em Configurações. */
    public const SETTING = 'track_courier_cash';

    public static function enabled(): bool
    {
        return (bool) Setting::read(self::SETTING, true);
    }

    /** Religar não traz de volta o que foi entregue enquanto estava desligado. */
    public static function startFresh(): void
    {
        self::query()->update(['courier_settled_at' => now()]);
    }

    /** Entregas concluídas cujo dinheiro ainda não foi entregue no caixa. */
    public static function query(): Builder
    {
        return Order::query()->where('status', OrderStatus::Completed->value)->whereNotNull('courier_id')->whereNull('courier_settled_at')
            ->whereHas('payments', fn (Builder $q) => $q->where('status', PaymentStatus::Paid->value)->where('amount_cents', '>', 0)
                ->whereHas('method', fn (Builder $method) => $method->where('code', 'cash')));
    }

    /**
     * Por entregador, de quem está há mais tempo com o dinheiro para o mais recente.
     *
     * @return Collection<int, array{courier: User, orders: Collection<int, Order>, change: Money, total: Money}>  por id do entregador
     */
    public function pending(?User $courier = null): Collection
    {
        if (! self::enabled()) {
            return collect();
        }

        return self::query()->when($courier, fn (Builder $q) => $q->where('courier_id', $courier->id))
            ->with(['courier', 'payments.method'])->orderBy('completed_at')->orderBy('id')->get()->toBase()
            ->groupBy('courier_id')
            ->map(fn (Collection $orders) => ['courier' => $orders->first()->courier, 'orders' => $orders, 'change' => self::sum($orders, self::change(...)), 'total' => self::sum($orders, self::total(...))]);
    }

    /** @return Collection<int, OrderPayment> pagamentos em dinheiro já recebidos deste pedido */
    public static function payments(Order $order): Collection
    {
        return $order->payments->filter(fn (OrderPayment $payment) => $payment->status === PaymentStatus::Paid && $payment->method->code === 'cash')->values()->toBase();
    }

    public static function cash(Order $order): Money
    {
        return self::payments($order)->reduce(fn (Money $sum, OrderPayment $payment) => $sum->add($payment->amount_cents), Money::zero());
    }

    /** Troco que ele precisou levar. */
    public static function change(Order $order): Money
    {
        return self::payments($order)->reduce(fn (Money $sum, OrderPayment $payment) => $sum->add($payment->change() ?? Money::zero()), Money::zero());
    }

    /** O que ele tem na mão por este pedido: o cliente pagou a conta e devolveu o troco que ele levou. */
    public static function total(Order $order): Money
    {
        return self::cash($order)->add(self::change($order));
    }

    /** @param  Collection<int, Order>  $orders */
    public static function sum(Collection $orders, callable $value): Money
    {
        return $orders->reduce(fn (Money $sum, Order $order) => $sum->add($value($order)), Money::zero());
    }
}
