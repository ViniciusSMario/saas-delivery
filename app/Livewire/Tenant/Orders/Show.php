<?php

namespace App\Livewire\Tenant\Orders;

use App\Livewire\Tenant\Concerns\PrintsReceipts;
use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Messaging\WhatsAppSettings;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\ChangePaymentMethod;
use App\Modules\Orders\Actions\EditOrder;
use App\Modules\Orders\Actions\ScheduledOrders;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPayment;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Orders\PixAccount;
use App\Modules\Printing\OrderTickets;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use PrintsReceipts, Toasts;

    #[Locked]
    public int $orderId;

    /** O que falta fazer depois de alterar o pedido (devolver ou receber um valor). */
    #[Locked]
    public ?string $notice = null;

    public string $cancelReason = '';

    public bool $cancelling = false;

    /** Cancelamento de pedido já concluído (com estorno), aberto de propósito pelo botão. */
    #[Locked]
    public bool $cancellingCompleted = false;

    #[Locked]
    public ?int $changingPayment = null;

    public string $newMethod = '';

    public function mount(Order $order): void
    {
        $this->orderId = $order->id;
        $this->notice = session('order_notice');
    }

    /** Botão "Imprimir": o pedido inteiro, na bobina deste aparelho. */
    public function printOrder(OrderTickets $tickets): void
    {
        $this->authorize('orders.view');
        $this->printReceipt($tickets->customerCopy($this->order()));
    }

    /** Cada setor recebe de novo a parte dele. */
    public function reprint(OrderTickets $tickets): void
    {
        $this->authorize('orders.view');

        $count = $tickets->queue(Order::findOrFail($this->orderId), reprint: true)->count();
        session()->flash('status', $count ? 'Pedido enviado para as impressoras dos setores.' : 'Nenhuma impressora configurada (Administração → Impressoras).');
        $this->redirectRoute('orders.show', $this->orderId, navigate: true);
    }

    private function order(): Order
    {
        return Order::with(['items.addons', 'payments.method', 'history.user', 'createdBy', 'edits.user'])->findOrFail($this->orderId);
    }

    public function advance(ChangeOrderStatus $change): void
    {
        $this->authorize('orders.manage');
        $order = $this->order();

        if ($next = $order->status->next($order->fulfillment)) {
            $this->attempt(fn () => $change->handle($order, $next, Auth::guard('web')->user()));
        }
    }

    public function confirmSchedule(ScheduledOrders $scheduled): void
    {
        $this->authorize('orders.manage');
        $scheduled->confirm($this->order(), Auth::guard('web')->user());
    }

    public function cancel(ChangeOrderStatus $change): void
    {
        $this->authorize('orders.cancel');
        $this->validate(['cancelReason' => ['required', 'string', 'max:255']], attributes: ['cancelReason' => 'motivo']);

        $actor = Auth::guard('web')->user();

        $this->attempt(fn () => $this->cancellingCompleted
            ? $change->cancelCompleted($this->order(), $actor, $this->cancelReason)
            : $change->handle($this->order(), OrderStatus::Cancelled, $actor, $this->cancelReason));
        $this->stopCancelling();
    }

    public function startCancelling(): void
    {
        $this->authorize('orders.cancel');
        $this->cancelling = true;
        $this->cancellingCompleted = $this->order()->status === OrderStatus::Completed;
        $this->changingPayment = null;
    }

    public function stopCancelling(): void
    {
        $this->reset('cancelling', 'cancellingCompleted', 'cancelReason');
        $this->resetValidation('cancelReason');
    }

    public function startChangingPayment(int $paymentId): void
    {
        $payment = $this->order()->payments->firstWhere('id', $paymentId);
        abort_unless($payment !== null && $this->mayChange($payment), 403);

        $this->stopCancelling();
        $this->changingPayment = $payment->id;
        $this->newMethod = '';
        $this->resetValidation();
    }

    public function stopChangingPayment(): void
    {
        $this->reset('changingPayment', 'newMethod');
        $this->resetValidation('newMethod');
    }

    public function changePayment(ChangePaymentMethod $change): void
    {
        $order = $this->order();
        $payment = $order->payments->firstWhere('id', $this->changingPayment);
        abort_unless($payment !== null && $this->mayChange($payment), 403);
        $this->validate(['newMethod' => ['required', 'string', 'max:30']], attributes: ['newMethod' => 'forma de pagamento']);

        try {
            $changed = $change->handle($order, $payment->id, $this->newMethod, Auth::guard('web')->user());
        } catch (ValidationException $e) {
            $this->addError('newMethod', collect($e->errors())->flatten()->first());

            return;
        }

        $this->stopChangingPayment();
        $this->toast("Pagamento alterado para {$changed->method->name}.");
    }

    /** A receber: quem cuida do pedido. Já recebido mexe no caixa: só quem opera o caixa. */
    private function mayChange(OrderPayment $payment): bool
    {
        return Auth::guard('web')->user()->can($payment->status === PaymentStatus::Paid ? 'cash.operate' : 'orders.manage');
    }

    public function markPaid(ChangeOrderStatus $change): void
    {
        $this->authorize('orders.manage');
        $this->attempt(fn () => $change->markPaid($this->order(), Auth::guard('web')->user()));
    }

    private function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            $this->addError('status', collect($e->errors())->flatten()->first());
        }
    }

    public function render()
    {
        $order = $this->order();

        return view('livewire.tenant.orders.show', [
            'order' => $order,
            'timezone' => Setting::read('timezone', 'America/Sao_Paulo'),
            'next' => $order->status->next($order->fulfillment),
            'whatsapp' => WhatsAppSettings::enabled(),
            'whatsappSends' => WhatsAppSettings::automatic(),
            'pix' => PixAccount::current() ? $order->pendingPix() : null,
            'canEdit' => EditOrder::problem($order) === null,
            'canCancel' => ! $order->status->isFinal() || $order->completedCanBeCorrected(),
            'changeable' => ChangePaymentMethod::allowed($order)
                ? $order->payments->filter(fn (OrderPayment $p) => $p->status !== PaymentStatus::Refunded && $this->mayChange($p))->pluck('id')->all()
                : [],
            'methods' => $this->changingPayment ? PaymentMethod::active()->get() : collect(),
        ])->title('Pedido #'.$order->number);
    }
}
