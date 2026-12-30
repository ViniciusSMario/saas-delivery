<?php

namespace App\Livewire\Tenant\Cash;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Models\User;
use App\Modules\Cash\Actions\SettleCourier;
use App\Modules\Cash\CourierCash;
use App\Modules\Cash\Models\CourierSettlement;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Dinheiro que está com os entregadores e o acerto quando eles voltam (dentro da tela do Caixa). */
class Couriers extends Component
{
    use Toasts;

    #[Locked]
    public ?int $courierId = null;

    /** @var list<int> as entregas mostradas na conferência */
    #[Locked]
    public array $orderIds = [];

    public bool $withChange = true;

    public string $received = '';

    public string $notes = '';

    public function start(int $courierId, CourierCash $cash): void
    {
        $this->authorize('cash.operate');
        $row = $cash->pending()->get($courierId);

        if (! $row) {
            $this->cancel();
            $this->toast('Este dinheiro já foi recebido.', 'info');

            return;
        }

        $this->resetErrorBag();
        $this->courierId = $courierId;
        $this->orderIds = $row['orders']->pluck('id')->all();
        $this->withChange = true;
        $this->notes = '';
        $this->received = $this->expected($this->chosen())->decimal();
    }

    public function updatedWithChange(): void
    {
        $this->received = $this->expected($this->chosen())->decimal();
    }

    public function cancel(): void
    {
        $this->reset('courierId', 'orderIds', 'withChange', 'received', 'notes');
        $this->resetErrorBag();
    }

    public function settle(SettleCourier $settle): void
    {
        $this->authorize('cash.operate');
        $this->validate(['notes' => ['nullable', 'string', 'max:255']]);

        if (! Money::isValid($this->received)) {
            $this->addError('received', 'Informe quanto ele entregou, ex.: 120,00.');

            return;
        }

        $courier = User::findOrFail($this->courierId);

        try {
            $settlement = $settle->handle($courier, $this->orderIds, Money::parse($this->received), $this->withChange, $this->user(), $this->notes);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();

            // As entregas mudaram: a conferência recomeça com o que vale agora. Senão, nada se perde.
            if ($this->chosen()->count() !== count($this->orderIds)) {
                $this->start($courier->id, app(CourierCash::class));
            }

            if ($this->courierId) {
                $this->addError('received', $message);
            }

            return;
        }

        $this->cancel();
        $this->dispatch('courier-settled');
        $difference = $settlement->difference();
        $this->toast(match (true) {
            $difference->isZero() => "Recebido de {$courier->name}: {$settlement->received_cents->format()}.",
            $difference->cents < 0 => "Recebido de {$courier->name}. Faltaram ".Money::cents(-$difference->cents)->format().'.',
            default => "Recebido de {$courier->name}. Sobraram {$difference->format()}.",
        }, $difference->isZero() ? 'success' : 'warning');
    }

    /** @return Collection<int, \App\Modules\Orders\Models\Order> */
    private function chosen(): Collection
    {
        return $this->courierId
            ? CourierCash::query()->where('courier_id', $this->courierId)->whereKey($this->orderIds)->with('payments.method')->orderBy('completed_at')->get()->toBase()
            : collect();
    }

    private function expected(Collection $orders): Money
    {
        return CourierCash::sum($orders, $this->withChange ? CourierCash::total(...) : CourierCash::cash(...));
    }

    private function user(): User
    {
        return Auth::guard('web')->user();
    }

    public function render(CourierCash $cash)
    {
        $orders = $this->chosen();

        return view('livewire.tenant.cash.couriers', [
            'pending' => $cash->pending(),
            'courier' => $this->courierId ? User::find($this->courierId) : null,
            'orders' => $orders,
            'change' => CourierCash::sum($orders, CourierCash::change(...)),
            'expected' => $this->expected($orders),
            'difference' => Money::isValid($this->received) && $this->courierId ? Money::parse($this->received)->subtract($this->expected($orders)) : null,
            'recent' => CourierCash::enabled() ? CourierSettlement::with(['courier', 'receiver'])->latest('id')->limit(10)->get() : collect(),
        ]);
    }
}
