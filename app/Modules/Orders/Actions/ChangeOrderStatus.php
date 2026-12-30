<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Access\Audit;
use App\Modules\Access\Models\User;
use App\Modules\Cash\CashLedger;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Events\OrderStatusChanged;
use App\Modules\Orders\Events\ScheduledOrderReleased;
use App\Modules\Orders\Models\Order;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Avança ou cancela um pedido. A permissão (orders.manage / orders.cancel) é
 * conferida por quem chama; aqui ficam as regras do fluxo.
 */
class ChangeOrderStatus
{
    public function __construct(private readonly CashLedger $ledger)
    {
    }

    /**
     * @param  (Closure(Order): void)|null  $guard  regra extra conferida com a linha travada (ex.: "o pedido ainda é seu"); lança ValidationException para recusar
     * @param  array<string, mixed>  $attributes  gravados junto com o status, na mesma transação (ex.: entregador e hora de saída)
     */
    public function handle(Order $order, OrderStatus $to, ?User $actor = null, ?string $reason = null, ?Closure $guard = null, array $attributes = []): Order
    {
        $reason = trim((string) $reason) ?: null;

        $early = false;

        $from = DB::connection('tenant')->transaction(function () use ($order, $to, $actor, $reason, $guard, $attributes, &$early) {
            // Trava a linha: dois atendentes clicando ao mesmo tempo não pulam etapas.
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $locked->status;

            if ($guard) {
                $guard($locked);
            }

            if (! $from->canTransitionTo($to, $locked->fulfillment)) {
                throw ValidationException::withMessages([
                    'status' => "O pedido #{$locked->number} está \"{$from->label()}\" e não pode ir para \"{$to->label()}\".",
                ]);
            }

            if ($to === OrderStatus::Cancelled && ! $reason) {
                throw ValidationException::withMessages(['reason' => 'Informe o motivo do cancelamento.']);
            }

            // Agendado que a equipe resolveu começar antes da hora.
            if ($early = $locked->isForLater() && $to !== OrderStatus::Cancelled) {
                $locked->schedule_released_at = now();
                $locked->schedule_confirmed_at ??= now();
            }

            $locked->fill($attributes);
            $locked->status = $to;

            if ($to === OrderStatus::Completed) {
                $locked->completed_at = now();
                // Entrega/retirada: o pagamento é recebido na conclusão e entra no caixa aberto.
                $this->receivePending($locked, $actor);
            }

            if ($to === OrderStatus::Cancelled) {
                $this->cancelled($locked, $reason, $actor);
            }

            $locked->save();
            $locked->history()->create(['from_status' => $from, 'to_status' => $to, 'user_id' => $actor?->id, 'note' => $reason]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $from;
        });

        if ($early) {
            event(new ScheduledOrderReleased($order, early: true));
        }

        event(new OrderStatusChanged($order, $from));

        return $order;
    }

    /** O cliente desiste na página do pedido. Só enquanto o restaurante não aceitou, conferido com a linha travada. */
    public function cancelByCustomer(Order $order): Order
    {
        return $this->handle($order, OrderStatus::Cancelled, reason: Order::CANCELLED_BY_CUSTOMER, guard: function (Order $locked) {
            if ($problem = $locked->customerCancelProblem()) {
                throw ValidationException::withMessages(['status' => $problem]);
            }
        });
    }

    /**
     * Cancela um pedido já concluído: devolve o pagamento pelo caixa e tira a venda dos relatórios.
     * Fica fora do handle() de propósito: quem cancela por uma tela desatualizada, sem saber que o
     * pedido acabou de ser concluído, continua sendo barrado.
     */
    public function cancelCompleted(Order $order, User $actor, string $reason): Order
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Informe o motivo do cancelamento.']);
        }

        DB::connection('tenant')->transaction(function () use ($order, $actor, $reason) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $locked->status;

            if (! $locked->completedCanBeCorrected()) {
                throw ValidationException::withMessages(['status' => match (true) {
                    $from !== OrderStatus::Completed => "O pedido #{$locked->number} está \"{$from->label()}\". Atualize a página.",
                    $locked->command_id !== null => 'Pedido de mesa: a conta da comanda já foi fechada e não dá para cancelar por aqui.',
                    default => 'Só dá para cancelar até '.Order::CORRECTION_DAYS.' dias depois de concluído.',
                }]);
            }

            $locked->status = OrderStatus::Cancelled;
            $this->cancelled($locked, $reason, $actor, afterCompletion: true);
            $locked->save();
            $locked->history()->create(['from_status' => $from, 'to_status' => OrderStatus::Cancelled, 'user_id' => $actor->id, 'note' => $reason]);

            $order->setRawAttributes($locked->getAttributes(), true);
        });

        event(new OrderStatusChanged($order, OrderStatus::Completed));

        return $order;
    }

    private function cancelled(Order $order, string $reason, ?User $actor, bool $afterCompletion = false): void
    {
        $order->cancelled_at = now();
        $order->cancel_reason = mb_substr($reason, 0, 255);

        foreach ($order->payments()->where('status', PaymentStatus::Paid)->with('method')->get() as $payment) {
            $this->ledger->refundOrderPayment($payment, $actor, mustRecord: $afterCompletion);
            $payment->update(['status' => PaymentStatus::Refunded]);
        }

        Audit::record('order.cancelled', $order, ['numero' => $order->number, 'motivo' => $reason] + ($afterCompletion ? ['ja_concluido' => 'sim'] : []), $actor);
    }

    /** @return bool false se não havia nada a receber (ex.: outra pessoa acabou de confirmar) */
    public function markPaid(Order $order, ?User $actor = null): bool
    {
        $updated = DB::connection('tenant')->transaction(function () use ($order, $actor) {
            // Trava o pedido: duas pessoas confirmando juntas não lançam o valor duas vezes no caixa.
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages(['status' => 'Pedido cancelado não pode ser marcado como pago.']);
            }

            return $this->receivePending($locked, $actor);
        });

        if (! $updated) {
            return false;
        }

        Audit::record('order.paid', $order, ['numero' => $order->number], $actor);
        event(new OrderPaid($order));

        return true;
    }

    private function receivePending(Order $order, ?User $actor): int
    {
        $pending = $order->payments()->where('status', PaymentStatus::Pending)->with('method')->get();

        foreach ($pending as $payment) {
            $payment->update(['status' => PaymentStatus::Paid, 'paid_at' => now()]);
            $this->ledger->recordOrderPayment($payment, $actor);
        }

        return $pending->count();
    }
}
