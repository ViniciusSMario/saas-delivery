<?php

namespace App\Modules\Printing\Listeners;

use App\Modules\Orders\Events\OrderEdited;
use App\Modules\Printing\OrderTickets;
use Throwable;

/** Pedido alterado: a cozinha recebe um cupom com o que entrou e o que saiu. */
class PrintEditedOrder
{
    public function __construct(private readonly OrderTickets $tickets)
    {
    }

    public function handle(OrderEdited $event): void
    {
        // Problema na impressão nunca derruba a alteração.
        try {
            $this->tickets->queueEdit($event->order, $event->changes);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
