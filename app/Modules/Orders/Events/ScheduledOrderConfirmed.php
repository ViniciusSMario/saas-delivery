<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;

/** A equipe viu o pedido agendado e garantiu o horário. */
class ScheduledOrderConfirmed
{
    public function __construct(public readonly Order $order)
    {
    }
}
