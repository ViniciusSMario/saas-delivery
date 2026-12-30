<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderEdit;
use App\Modules\Orders\Models\OrderItem;
use Illuminate\Foundation\Events\Dispatchable;

/** Itens incluídos ou tirados de um pedido que já tinha entrado (disparado depois do commit). */
class OrderEdited
{
    use Dispatchable;

    /** @param  list<array{0: OrderItem, 1: int}>  $changes  item (o tirado já não está no banco) e quanto mudou */
    public function __construct(
        public readonly Order $order,
        public readonly OrderEdit $edit,
        public readonly array $changes,
    ) {
    }
}
