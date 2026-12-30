<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class OrderStatusChanged
{
    use Dispatchable;

    /** @param  ?OrderStatus  $from  situação anterior, quando quem avisa sabe */
    public function __construct(public readonly Order $order, public readonly ?OrderStatus $from = null)
    {
    }

    /** Pedido já entregue que a loja cancelou depois: acerto interno, sem aviso automático ao cliente. */
    public function isCorrection(): bool
    {
        return $this->from === OrderStatus::Completed;
    }
}
