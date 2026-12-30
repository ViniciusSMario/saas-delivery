<?php

namespace App\Livewire\Tenant\Fiscal;

use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\Models\Command;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Últimas vendas, para abrir a prévia da nota sem depender das telas de pedidos e mesas. */
#[Title('Prévia da nota')]
class Previews extends Component
{
    private const LIMIT = 20;

    public function boot(): void
    {
        abort_unless(FiscalFeature::enabled(), 404);
    }

    public function render()
    {
        $orders = Order::whereNull('command_id')->where('status', '!=', OrderStatus::Cancelled->value)->latest()->limit(self::LIMIT)->get()
            ->map(fn (Order $order) => [
                'kind' => Preview::ORDER, 'id' => $order->id, 'name' => "Pedido #{$order->number}", 'type' => $order->fulfillment->label(),
                'date' => $order->created_at, 'total' => $order->total_cents,
            ]);
        $commands = Command::with('diningTable')->where('status', CommandStatus::Closed)->latest('closed_at')->limit(self::LIMIT)->get()
            ->map(fn (Command $command) => [
                'kind' => Preview::COMMAND, 'id' => $command->id, 'name' => "Conta #{$command->number}", 'type' => $command->displayName(),
                'date' => $command->closed_at, 'total' => $command->total_cents,
            ]);

        return view('livewire.tenant.fiscal.previews', [
            'sales' => $orders->toBase()->concat($commands)->sortByDesc('date')->take(self::LIMIT),
            'timezone' => Setting::read('timezone', 'America/Sao_Paulo'),
        ]);
    }
}
