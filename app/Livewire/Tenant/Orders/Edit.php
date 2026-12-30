<?php

namespace App\Livewire\Tenant\Orders;

use App\Livewire\Tenant\Concerns\PicksMenuItems;
use App\Modules\Access\Models\User;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\EditOrder;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\PixAccount;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Altera um pedido que já entrou: muda a quantidade ou tira o que estava nele e inclui itens do
 * cardápio. Nada vale antes de salvar; os valores da tela são conferidos de novo em EditOrder.
 */
#[Layout('components.layouts.app', ['wide' => true])]
class Edit extends Component
{
    use PicksMenuItems;

    #[Locked]
    public int $orderId;

    /** @var array<int, int> itens do pedido como estavam ao abrir a tela (id => quantidade) */
    #[Locked]
    public array $seen = [];

    /** @var array<int, int> como devem ficar */
    #[Locked]
    public array $quantities = [];

    public function mount(Order $order): void
    {
        $this->orderId = $order->id;

        if ($problem = EditOrder::problem($order)) {
            session()->flash('error', $problem);
            $this->leave($order);

            return;
        }

        $this->loadItems($order);
    }

    private function loadItems(Order $order): void
    {
        $this->seen = $this->quantities = $order->items()->pluck('quantity', 'id')->all();
    }

    public function setItem(int $itemId, int $quantity): void
    {
        if (! isset($this->seen[$itemId])) {
            return;
        }

        $least = $this->user()->can('orders.cancel') ? 0 : $this->seen[$itemId];
        $this->quantities[$itemId] = max($least, min(99, $quantity));
        $this->resetErrorBag('status');
    }

    /** O cliente já tinha pago: confirmado antes, a alteração cobra só a diferença. */
    public function confirmPix(ChangeOrderStatus $change): void
    {
        $this->authorize('orders.manage');
        $this->attempt(fn () => $change->markPaid($this->order(), $this->user()));
    }

    public function save(EditOrder $edit): void
    {
        $this->authorize('orders.manage');

        $this->attempt(function () use ($edit) {
            $order = $this->order();
            $result = $edit->handle($order, $this->quantities, $this->cartLines(), $this->seen, $this->user());

            // Dinheiro a devolver ou a receber não pode sumir com o aviso rápido: fica na página do pedido.
            session()->flash($result->needsAttention() && ! $order->command_id ? 'order_notice' : 'status', $result->message($order->number));
            $this->leave($order);
        });
    }

    private function attempt(callable $callback): void
    {
        $this->resetErrorBag();

        try {
            $callback();
        } catch (ValidationException $e) {
            $this->addError('status', collect($e->errors())->flatten()->first());

            if (isset($e->errors()['changed'])) {
                $this->loadItems($this->order());
            }
        }
    }

    private function leave(Order $order): void
    {
        $order->command_id && $this->user()->canAny(['tables.manage', 'cash.operate'])
            ? $this->redirectRoute('tables.command', $order->command_id, navigate: true)
            : $this->redirectRoute('orders.show', $order, navigate: true);
    }

    private function order(): Order
    {
        return Order::with(['items.addons', 'payments.method'])->findOrFail($this->orderId);
    }

    private function user(): User
    {
        return Auth::guard('web')->user();
    }

    public function render(EditOrder $edit)
    {
        $order = $this->order();
        $kept = $order->items->reduce(fn (Money $sum, OrderItem $item) => $sum->add($this->lineTotal($item)), Money::zero());
        $subtotal = $kept->add($this->cartSubtotal());
        $grew = $this->cart !== [] || array_filter($this->quantities, fn (int $quantity, int $id) => $quantity > $this->seen[$id], ARRAY_FILTER_USE_BOTH) !== [];

        return view('livewire.tenant.orders.edit', $this->pickerData() + [
            'order' => $order,
            'subtotal' => $subtotal,
            'quote' => $edit->quote($order, $subtotal),
            'changed' => $this->cart !== [] || $this->quantities !== $this->seen,
            'empty' => $this->cart === [] && array_sum($this->quantities) === 0,
            'backToKitchen' => $grew && $order->status === OrderStatus::Ready,
            'pix' => PixAccount::current() ? $order->pendingPix() : null,
            'canRemove' => $this->user()->can('orders.cancel'),
            'canRefund' => $this->user()->can('cash.operate'),
            'back' => $order->command_id ? route('tables.command', $order->command_id) : route('orders.show', $order),
        ])->title("Alterar pedido #{$order->number}");
    }

    public function lineTotal(OrderItem $item): Money
    {
        return $item->unit_price_cents->add($item->addons_cents)->multiply($this->quantities[$item->id] ?? $item->quantity);
    }
}
