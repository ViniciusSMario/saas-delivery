<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;

/** Chegou a hora de preparar um pedido agendado: ele vai para a cozinha como um pedido novo. */
class ScheduledOrderReleased
{
    /** @param  bool  $early  a equipe começou antes por conta própria: não precisa de aviso */
    public function __construct(public readonly Order $order, public readonly bool $early = false)
    {
    }
}
