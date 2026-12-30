<?php

namespace App\Modules\Orders\Jobs;

use App\Modules\Orders\Actions\ScheduledOrders;
use App\Modules\Orders\Models\Order;
use App\Tenancy\Jobs\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Marcado para a hora de preparar o pedido agendado. O painel aberto também confere (ScheduledOrders::releaseDue). */
class ReleaseScheduledOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public function __construct(public int $orderId)
    {
        $this->afterCommit();
    }

    public function handle(ScheduledOrders $scheduled): void
    {
        if ($order = Order::find($this->orderId)) {
            $scheduled->release($order);
        }
    }
}
