<?php

namespace App\Modules\Printing;

use App\Modules\Orders\Events\OrderEdited;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Events\OrderStatusChanged;
use App\Modules\Orders\Events\ScheduledOrderReleased;
use App\Modules\Printing\Listeners\PrintCancelledOrder;
use App\Modules\Printing\Listeners\PrintEditedOrder;
use App\Modules\Printing\Listeners\PrintNewOrder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class PrintingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(OrderPlaced::class, PrintNewOrder::class);
        Event::listen(ScheduledOrderReleased::class, PrintNewOrder::class);
        Event::listen(OrderEdited::class, PrintEditedOrder::class);
        Event::listen(OrderStatusChanged::class, PrintCancelledOrder::class);
    }
}
