<?php

namespace App\Modules\Push\Listeners;

use App\Modules\Orders\Events\OrderEdited;
use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Events\OrderStatusChanged;
use App\Modules\Orders\Events\ScheduledOrderConfirmed;
use App\Modules\Push\CustomerAlerts;
use Throwable;

/** O pedido andou, foi alterado ou o Pix foi confirmado: aviso no celular do cliente que pediu para acompanhar. */
class AlertCustomer
{
    public function __construct(private readonly CustomerAlerts $alerts) {}

    public function handle(OrderStatusChanged|OrderPaid|OrderEdited|ScheduledOrderConfirmed $event): void
    {
        if ($event instanceof OrderStatusChanged && $event->isCorrection()) {
            return;
        }

        // Aviso que falha nunca atrapalha o pedido.
        try {
            match (true) {
                $event instanceof OrderPaid => $this->alerts->pixConfirmed($event->order),
                $event instanceof ScheduledOrderConfirmed => $this->alerts->scheduleConfirmed($event->order),
                $event instanceof OrderEdited => $this->alerts->orderEdited($event->order, $event->edit),
                default => $this->alerts->statusChanged($event->order),
            };
        } catch (Throwable $e) {
            report($e);
        }
    }
}
