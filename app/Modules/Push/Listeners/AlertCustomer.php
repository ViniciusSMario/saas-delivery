<?php

namespace App\Modules\Push\Listeners;

use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Events\OrderStatusChanged;
use App\Modules\Push\CustomerAlerts;
use Throwable;

/** O pedido andou ou o Pix foi confirmado: aviso no celular do cliente que pediu para acompanhar. */
class AlertCustomer
{
    public function __construct(private readonly CustomerAlerts $alerts) {}

    public function handle(OrderStatusChanged|OrderPaid $event): void
    {
        if ($event instanceof OrderStatusChanged && $event->isCorrection()) {
            return;
        }

        // Aviso que falha nunca atrapalha o pedido.
        try {
            $event instanceof OrderPaid ? $this->alerts->pixConfirmed($event->order) : $this->alerts->statusChanged($event->order);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
