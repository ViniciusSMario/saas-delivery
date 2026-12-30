<?php

namespace App\Modules\Printing\Listeners;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderStatusChanged;
use App\Modules\Printing\OrderTickets;
use Throwable;

/** Pedido cancelado enquanto a cozinha ainda ia preparar, ou preparava: o papel avisa para parar. */
class PrintCancelledOrder
{
    public function __construct(private readonly OrderTickets $tickets)
    {
    }

    public function handle(OrderStatusChanged $event): void
    {
        if ($event->order->status !== OrderStatus::Cancelled || ! in_array($event->from, [OrderStatus::Received, OrderStatus::Preparing], true)) {
            return;
        }

        // Problema na impressão nunca impede o cancelamento.
        try {
            $this->tickets->queueCancellation($event->order);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
