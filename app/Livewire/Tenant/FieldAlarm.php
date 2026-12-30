<?php

namespace App\Livewire\Tenant;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Models\User;
use App\Modules\Delivery\Actions\Deliveries;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Models\Command;
use App\Modules\Tables\ServeQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Aviso do "modo app", em qualquer tela (inclusive com uma comanda aberta): som, vibração e
 * cartão até alguém pegar o pedido ou silenciar neste celular (resources/js/alarm.js).
 *
 * - Garçom: pedido de mesa pronto que ninguém vai levar ainda ("Vou levar").
 * - Entregador: entrega pronta que ninguém pegou ("Pegar").
 *
 * Na própria tela da lista o cartão some (o pedido já está ali); o som continua.
 */
class FieldAlarm extends Component
{
    use Toasts;

    public const SHOWN = 3;

    #[Locked]
    public string $current = '';

    public function mount(): void
    {
        $this->current = (string) request()->route()?->getName();
    }

    /** Pegou, serviu ou entregou em outra parte da tela: atualiza na hora. */
    #[On('field-refresh')]
    public function refresh(): void {}

    public function claim(int $orderId, ServeQueue $queue): void
    {
        $this->authorize('orders.manage');

        $this->attempt(function () use ($orderId, $queue) {
            $order = $queue->claim($this->toServe()->findOrFail($orderId), $this->user());
            $this->toast("Pedido #{$order->number} é seu. Depois de levar, marque “Servido” em Prontos.");
        });
    }

    public function take(int $orderId, Deliveries $deliveries): void
    {
        $this->authorize('deliveries.operate');

        $this->attempt(function () use ($orderId, $deliveries) {
            $order = $deliveries->take(Order::findOrFail($orderId), $this->user());
            $this->toast("Pedido #{$order->number} está com você.");
        });
    }

    /** Outro foi mais rápido: diz quem, e o cartão atualiza. */
    private function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            $this->toast(collect($e->errors())->flatten()->first(), 'error');
        }

        $this->dispatch('field-refresh');
    }

    /** Pedidos de mesa prontos (o "Vou levar" confere de novo, com a linha travada, se alguém já pegou). */
    private function toServe(): Builder
    {
        return ServeQueue::query();
    }

    private function toDeliver(): Builder
    {
        return Order::query()->where('fulfillment', Fulfillment::Delivery->value)->where('status', OrderStatus::Ready->value);
    }

    private function user(): User
    {
        return Auth::guard('web')->user();
    }

    public function render()
    {
        $user = $this->user();
        $serve = $user->can('tables.manage') ? $this->toServe()->whereNull('runner_id')->with('items')->oldest('updated_at')->get() : collect();
        $deliver = $user->can('deliveries.operate') ? $this->toDeliver()->withSum('items as items_count', 'quantity')->oldest('updated_at')->get() : collect();

        $this->dispatch('order-alarm', serve: $serve->pluck('id')->all(), deliver: $deliver->pluck('id')->all());

        $serve = $this->current === 'tables.ready' ? collect() : $serve;
        $deliver = $this->current === 'delivery.board' ? collect() : $deliver;

        return view('livewire.tenant.field-alarm', [
            'serve' => $serve,
            'deliver' => $deliver,
            'commands' => Command::with('diningTable')->whereIn('id', $serve->pluck('command_id'))->get()->keyBy('id'),
            'title' => collect([
                $serve->count() ? ($serve->count() === 1 ? 'Pedido pronto para servir' : "{$serve->count()} pedidos prontos para servir") : null,
                $deliver->count() ? ($deliver->count() === 1 ? 'Entrega esperando' : "{$deliver->count()} entregas esperando") : null,
            ])->filter()->implode(' · '),
        ]);
    }
}
