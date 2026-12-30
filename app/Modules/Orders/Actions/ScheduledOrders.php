<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Access\Audit;
use App\Modules\Access\Models\User;
use App\Modules\Orders\Events\ScheduledOrderConfirmed;
use App\Modules\Orders\Events\ScheduledOrderReleased;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\OrderSchedule;

/** O caminho do pedido agendado até a cozinha: a equipe confirma e, na hora, ele é liberado. */
class ScheduledOrders
{
    public function confirm(Order $order, User $actor): bool
    {
        // Só quem muda avisa: dois cliques juntos confirmam uma vez.
        if (! Order::forLater()->whereKey($order->id)->whereNull('schedule_confirmed_at')->update(['schedule_confirmed_at' => now()])) {
            return false;
        }

        $order->refresh();
        Audit::record('order.schedule_confirmed', $order, ['pedido' => $order->number, 'para' => OrderSchedule::dateLabel($order->scheduled_for)], $actor);
        event(new ScheduledOrderConfirmed($order));

        return true;
    }

    /** Vai para a cozinha se já deu a hora. Pode ser chamado de novo sem repetir cupom nem aviso. */
    public function release(Order $order): bool
    {
        if (! Order::forLater()->whereKey($order->id)->where('prepare_at', '<=', now())->update(['schedule_released_at' => now()])) {
            return false;
        }

        event(new ScheduledOrderReleased($order->refresh()));

        return true;
    }

    /** Os que já passaram da hora: garante a liberação mesmo se a fila parou ou perdeu o agendamento. */
    public function releaseDue(): void
    {
        Order::forLater()->where('prepare_at', '<=', now())->oldest('prepare_at')->limit(20)->get()->each($this->release(...));
    }
}
