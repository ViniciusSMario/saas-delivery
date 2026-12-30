<?php

namespace App\Modules\Push\Listeners;

use App\Modules\Delivery\Events\CourierAssigned;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Events\OrderReviewed;
use App\Modules\Orders\Events\OrderStatusChanged;
use App\Modules\Orders\Events\ScheduledOrderReleased;
use App\Modules\Push\StaffAlerts;
use App\Modules\Tables\Events\BillRequested;
use Throwable;

/** Pedido novo, pedido pronto, conta pedida, entrega mandada para alguém ou avaliação ruim: aviso no celular da equipe. */
class AlertStaff
{
    public function __construct(private readonly StaffAlerts $alerts) {}

    public function handle(OrderPlaced|OrderStatusChanged|CourierAssigned|OrderReviewed|BillRequested|ScheduledOrderReleased $event): void
    {
        // Aviso que falha nunca atrapalha o pedido.
        try {
            match (true) {
                $event instanceof OrderPlaced => $this->alerts->orderPlaced($event->order),
                $event instanceof ScheduledOrderReleased => $event->early ? null : $this->alerts->scheduledDue($event->order),
                $event instanceof CourierAssigned => $this->alerts->courierAssigned($event->order, $event->courier),
                $event instanceof BillRequested => $this->alerts->billRequested($event->command, $event->actor),
                $event instanceof OrderReviewed => $this->alerts->badReview($event->review),
                $event->order->status === OrderStatus::Cancelled => $this->alerts->cancelledByCustomer($event->order),
                default => $this->alerts->orderReady($event->order),
            };
        } catch (Throwable $e) {
            report($e);
        }
    }
}
