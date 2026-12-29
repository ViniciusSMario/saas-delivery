<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/** A equipe confirmou o recebimento com o pedido ainda em andamento (ao concluir, o pagamento já entra junto). */
class OrderPaid
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
