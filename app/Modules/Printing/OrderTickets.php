<?php

namespace App\Modules\Printing;

use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Printing\Jobs\SendToNetworkPrinter;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Tables\Models\Command;
use Illuminate\Support\Collection;

/**
 * Separa os itens de um pedido pelos setores de produção (categoria → setor) e põe
 * um cupom na fila de cada impressora. Setor marcado como "pedido completo" (expedição,
 * caixa) recebe o pedido inteiro, com valores.
 */
class OrderTickets
{
    /** @return Collection<int, PrintJob> */
    public function queue(Order $order, bool $reprint = false): Collection
    {
        $order->loadMissing([
            'items.addons', 'items.flavors', 'items.product.category', 'items.comboProducts.product.category',
            'items.combo.items.product.category', 'items.combo.items.product.sizes', 'items.combo.items.size',
        ]);

        return $this->print($order, $order->items->map(fn (OrderItem $item) => [$item, $item->quantity])->all(), $reprint ? 'REIMPRESSÃO' : null);
    }

    /**
     * Pedido alterado: cada setor recebe só o que mudou nele, e o "pedido completo" sai inteiro de
     * novo. Pedido que nunca foi impresso não tem papel para corrigir.
     *
     * @param  list<array{0: OrderItem, 1: int}>  $changes  item e quanto mudou (negativo: tirado)
     * @return Collection<int, PrintJob>
     */
    public function queueEdit(Order $order, array $changes): Collection
    {
        return PrintJob::where('order_id', $order->id)->exists() ? $this->print($order, $changes, 'PEDIDO ALTERADO', edited: true) : collect();
    }

    /**
     * Pedido cancelado antes de ficar pronto: cupom que ainda não saiu nem sai mais, e o setor que
     * já tem o papel na mão recebe outro mandando parar.
     *
     * @return Collection<int, PrintJob>
     */
    public function queueCancellation(Order $order): Collection
    {
        $order->loadMissing(['items.flavors', 'items.combo']);
        PrintJob::where('order_id', $order->id)->where('status', 'pending')->delete();

        return PrintStation::active()
            ->whereIn('id', PrintJob::where('order_id', $order->id)->select('print_station_id'))
            ->orderBy('id')
            ->get()
            ->map(function (PrintStation $station) use ($order) {
                $ticket = $this->header($order, $station, 'PEDIDO CANCELADO')->big('NÃO PREPARAR');

                foreach ($order->items as $item) {
                    $ticket->line("{$item->quantity}x {$item->kitchenTitle()}");
                }

                $ticket->rule()->line('Motivo: '.$order->cancel_reason)->rule('=');

                return $this->store($station, $order, $station->prints_full_order ? 'receipt' : 'production', $ticket, "Pedido #{$order->number} cancelado");
            });
    }

    /**
     * @param  list<array{0: OrderItem, 1: int}>  $entries
     * @return Collection<int, PrintJob>
     */
    private function print(Order $order, array $entries, ?string $mark, bool $edited = false): Collection
    {
        $stations = PrintStation::active()->orderBy('id')->get()->keyBy('id');

        if ($stations->isEmpty()) {
            return collect();
        }

        $default = $stations->firstWhere('is_default', true) ?? $stations->first();

        // setor => [ [item, componentes do combo que são deste setor, quantidade] ]
        $routed = [];

        foreach ($entries as [$item, $quantity]) {
            if ($item->combo) {
                $byStation = $item->productsInCombo()->groupBy(fn ($component) => $this->stationFor($component->product?->category?->print_station_id, $stations, $default));

                foreach ($byStation as $stationId => $components) {
                    $routed[$stationId][] = [$item, $components, $quantity];
                }

                continue;
            }

            $routed[$this->stationFor($item->product?->category?->print_station_id, $stations, $default)][] = [$item, null, $quantity];
        }

        $jobs = collect();
        $title = $edited ? "Pedido #{$order->number} alterado" : null;

        foreach ($stations as $station) {
            if ($station->prints_full_order) {
                $jobs->push($this->store($station, $order, 'receipt', $this->receipt($order, $station, $mark), $title));
            } elseif (! empty($routed[$station->id])) {
                $jobs->push($this->store($station, $order, 'production', $this->production($order, $station, $routed[$station->id], $mark, $edited), $title));
            }
        }

        return $jobs;
    }

    public function test(PrintStation $station): PrintJob
    {
        return $this->store($station, null, 'test', Receipts::test($station->name), 'Teste de impressão');
    }

    private function stationFor(?int $stationId, Collection $stations, PrintStation $default): int
    {
        return $stationId && $stations->has($stationId) ? $stationId : $default->id;
    }

    /** @param  list<array{0: OrderItem, 1: Collection|null, 2: int}>  $entries */
    private function production(Order $order, PrintStation $station, array $entries, ?string $mark, bool $edited): Ticket
    {
        $ticket = $this->header($order, $station, $mark);

        foreach ($entries as [$item, $components, $change]) {
            $quantity = abs($change);

            if ($edited) {
                $ticket->bold($change > 0 ? '>>> INCLUIR' : '>>> TIRAR');
            }

            $ticket->big("{$quantity}x {$item->kitchenTitle()}", 'left');

            foreach ($item->flavors as $flavor) {
                $ticket->bold('  '.$flavor->label());
            }

            foreach ($components ?? [] as $component) {
                $ticket->bold('  - '.($component->quantity * $quantity).'x '.$component->name);
            }

            foreach ($item->addons as $addon) {
                $ticket->line('  + '.$addon->name);
            }

            if ($item->notes) {
                $ticket->bold('  OBS: '.$item->notes);
            }
        }

        return $this->footer($ticket, $order);
    }

    /** Botão "Imprimir" do pedido: o pedido inteiro, com os dados do restaurante. */
    public function customerCopy(Order $order): Ticket
    {
        $order->loadMissing('items.addons');

        return Receipts::unofficial($this->receipt($order, null, $order->status === OrderStatus::Cancelled ? 'CANCELADO' : null));
    }

    private function receipt(Order $order, ?PrintStation $station, ?string $mark): Ticket
    {
        $ticket = $this->header($order, $station, $mark);

        foreach ($order->items as $item) {
            $ticket->pair("{$item->quantity}x {$item->name}", $item->total_cents->format(), 'bold');

            if ($item->description) {
                $ticket->line('  '.$item->description);
            }

            foreach ($item->addons as $addon) {
                $ticket->line('  + '.$addon->name);
            }

            if ($item->notes) {
                $ticket->line('  OBS: '.$item->notes);
            }
        }

        $ticket->rule()->pair('Subtotal', $order->subtotal_cents->format());

        if (! $order->discount_cents->isZero()) {
            $ticket->pair($order->coupon_code ? 'Cupom '.$order->coupon_code : 'Desconto', '- '.$order->discount_cents->format());
        }

        if ($order->fulfillment === Fulfillment::Delivery) {
            $ticket->pair('Entrega', $order->delivery_fee_cents->format());
        }

        $ticket->pair('TOTAL', $order->total_cents->format(), 'tall');

        $order->loadMissing('payments.method');

        foreach ($order->payments as $payment) {
            // Pedido alterado depois de pago tem duas partes: a paga e a diferença.
            $amount = $order->payments->count() > 1 ? ' '.$payment->amount_cents->format() : '';
            $ticket->line('Pagamento: '.$payment->method?->name.$amount.' ('.$payment->status->label().')');

            if ($payment->change()) {
                $ticket->bold('Troco para '.$payment->change_for_cents->format().': levar '.$payment->change()->format());
            }
        }

        if ($order->fulfillment === Fulfillment::Delivery) {
            $ticket->rule()->bold('ENTREGA')->line($order->address());

            if ($order->address_reference) {
                $ticket->line('Ref.: '.$order->address_reference);
            }
        }

        return $this->footer($ticket, $order, last: $station !== null);
    }

    private function header(Order $order, ?PrintStation $station, ?string $mark): Ticket
    {
        $ticket = new Ticket;

        if ($mark) {
            $ticket->bold("*** {$mark} ***", 'center');
        }

        $where = $order->command_id ? Command::with('diningTable')->find($order->command_id)?->displayName() : null;

        $station
            ? $ticket->line(Establishment::current()->trade_name ?: '', 'center')->bold(mb_strtoupper($station->name), 'center')
            : Receipts::shop($ticket)->rule();

        $ticket->big($where ? mb_strtoupper($where) : 'PEDIDO #'.$order->number)
            ->line(($where ? 'Pedido #'.$order->number.' · ' : '').$order->fulfillment->label().' · '.$order->created_at->timezone($this->timezone())->format('d/m H:i'), 'center');

        if ($order->scheduled_for) {
            $ticket->bold('AGENDADO: '.OrderSchedule::dateLabel($order->scheduled_for), 'center');
        }

        if ($order->customer_name) {
            $ticket->line('Cliente: '.$order->customer_name);
        }

        if ($order->customer_phone) {
            $ticket->line('Telefone: '.Customer::formatPhone($order->customer_phone));
        }

        return $ticket->rule();
    }

    private function footer(Ticket $ticket, Order $order, bool $last = true): Ticket
    {
        if ($order->notes) {
            $ticket->rule()->bold('OBS DO PEDIDO: '.$order->notes);
        }

        return $last ? $ticket->rule('=') : $ticket;
    }

    private function store(PrintStation $station, ?Order $order, string $kind, Ticket $ticket, ?string $title = null): PrintJob
    {
        $job = PrintJob::create([
            'print_station_id' => $station->id,
            'order_id' => $order?->id,
            'kind' => $kind,
            'title' => $title ?? ($order ? 'Pedido #'.$order->number : $station->name),
            'lines' => $ticket->lines(),
        ]);

        if ($station->isNetwork() && config('printing.network_enabled')) {
            SendToNetworkPrinter::dispatch($job->id);
        }

        return $job;
    }

    private function timezone(): string
    {
        return Setting::read('timezone', 'America/Sao_Paulo');
    }
}
