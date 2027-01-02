<?php

namespace App\Livewire\Tenant\Orders;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Models\User;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\Timezone;
use App\Modules\Messaging\WhatsAppSettings;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\ScheduledOrders;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderEdit;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Orders\PixAccount;
use App\Modules\Printing\OrderTickets;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Painel da cozinha/atendimento: pedidos em andamento por status.
 * Atualiza por wire:poll (o documento deixa Reverb para quando o polling não bastar).
 */
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Painel de pedidos')]
class Board extends Component
{
    use Toasts;

    public int $lastSeenId = 0;

    public int $lastEditId = 0;

    public ?int $cancellingId = null;

    public string $cancelReason = '';

    public function mount(): void
    {
        $this->lastSeenId = (int) Order::max('id');
        $this->lastEditId = (int) OrderEdit::max('id');
    }

    public function advance(int $orderId, ChangeOrderStatus $change): void
    {
        $this->authorize('orders.manage');

        $order = Order::findOrFail($orderId);
        $next = $order->status->next($order->fulfillment);

        if (! $next) {
            return;
        }

        try {
            $change->handle($order, $next, $this->user());
            $this->toast("Pedido #{$order->number}: {$next->label()}.", 'info');
        } catch (ValidationException $e) {
            // Outro atendente mexeu no pedido antes: o painel só recarrega.
            $this->toast(collect($e->errors())->flatten()->first(), 'error');
        }
    }

    /** Garante o horário para o cliente; o pedido volta a tocar na hora de preparar. */
    public function confirmSchedule(int $orderId, ScheduledOrders $scheduled): void
    {
        $this->authorize('orders.manage');
        $order = Order::findOrFail($orderId);

        $scheduled->confirm($order, $this->user())
            ? $this->toast("Pedido #{$order->number} confirmado para ".OrderSchedule::label($order->scheduled_for).'.')
            : $this->toast("O pedido #{$order->number} não espera confirmação.", 'info');
    }

    /** A equipe viu o Pix cair no app do banco. */
    public function confirmPix(int $orderId, ChangeOrderStatus $change): void
    {
        $this->authorize('orders.manage');

        $order = Order::with('payments.method')->findOrFail($orderId);

        try {
            // Trocaram a forma de pagamento, ou outra pessoa confirmou antes: nada a lançar.
            $order->pendingPix() && $change->markPaid($order, $this->user())
                ? $this->toast("Pix do pedido #{$order->number} confirmado.")
                : $this->toast("O pedido #{$order->number} não tem Pix a conferir.", 'info');
        } catch (ValidationException $e) {
            $this->toast(collect($e->errors())->flatten()->first(), 'error');
        }
    }

    /** Manda o pedido de novo para as impressoras dos setores. */
    public function reprint(int $orderId, OrderTickets $tickets): void
    {
        $this->authorize('orders.view');

        $count = $tickets->queue(Order::findOrFail($orderId), reprint: true)->count();
        $count
            ? $this->toast('Enviado para a impressão.')
            : $this->toast('Nenhuma impressora configurada (Administração → Impressoras).', 'warning');
    }

    public function startCancel(int $orderId): void
    {
        $this->authorize('orders.cancel');
        $this->cancellingId = $orderId;
        $this->cancelReason = '';
        $this->resetErrorBag();
    }

    public function cancel(ChangeOrderStatus $change): void
    {
        $this->authorize('orders.cancel');
        $this->validate(['cancelReason' => ['required', 'string', 'max:255']], attributes: ['cancelReason' => 'motivo']);

        $order = Order::findOrFail($this->cancellingId);
        $change->handle($order, OrderStatus::Cancelled, $this->user(), $this->cancelReason);
        $this->reset('cancellingId', 'cancelReason');
        $this->toast("Pedido #{$order->number} cancelado.", 'info');
    }

    private function user(): User
    {
        return Auth::guard('web')->user();
    }

    public function render()
    {
        // Antes de montar as colunas: o agendado que deu a hora já aparece em Recebido.
        app(ScheduledOrders::class)->releaseDue();
        $orders = Order::open()->with(['items.addons', 'courier', 'payments.method', 'lastEdit'])->withExists('pushSubscriptions')->oldest()->get()->groupBy(fn (Order $o) => $o->status->value);
        $newest = (int) Order::max('id');

        // Pedido novo de balcão desde a última atualização: bipe curto. O pedido online e o de
        // mesa têm o alarme próprio, que repete até alguém aceitar (OrderAlarm).
        if ($newest > $this->lastSeenId) {
            $others = Order::where('id', '>', $this->lastSeenId)->where('source', OrderSource::Counter->value)->count();

            if ($others) {
                $this->dispatch('new-order', count: $others);
            }

            $this->lastSeenId = $newest;
        }

        // Pedido alterado: quem altera sai desta tela, então o painel aberto sempre avisa.
        $edits = OrderEdit::with('order')->where('id', '>', $this->lastEditId)->orderBy('id')->get();

        if ($edits->isNotEmpty()) {
            $this->lastEditId = $edits->last()->id;
            $this->dispatch('new-order', count: $edits->count());
            $edits->each(fn (OrderEdit $edit) => $this->toast("Pedido #{$edit->order->number} alterado: {$edit->summary()}.", 'warning'));
        }

        return view('livewire.tenant.orders.board', [
            'timezone' => Setting::read('timezone', 'America/Sao_Paulo'),
            'columns' => OrderStatus::active(),
            'scheduled' => Order::forLater()->with(['items', 'payments.method'])->orderBy('scheduled_for')->orderBy('id')->get(),
            'orders' => $orders,
            'whatsappSends' => WhatsAppSettings::automatic(),
            'pixAhead' => PixAccount::current() !== null,
            'todayDone' => Order::whereIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])
                ->where('updated_at', '>=', Timezone::now()->startOfDay()->utc())->count(),
        ]);
    }
}
