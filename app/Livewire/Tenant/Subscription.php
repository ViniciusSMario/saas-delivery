<?php

namespace App\Livewire\Tenant;

use App\Modules\Establishment\Models\Establishment;
use App\Support\TaxId;
use App\Tenancy\Contracts\SubscriptionPortal;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Plano, uso, faturas e troca de plano. Só o dono (billing.manage). */
#[Title('Assinatura')]
class Subscription extends Component
{
    /** CPF ou CNPJ de quem paga; começa com o do cadastro do estabelecimento. */
    public string $document = '';

    public function mount(): void
    {
        $this->document = TaxId::format(tenant()->document ?: Establishment::current()->document);
    }

    public function subscribe(string $plan): void
    {
        $this->authorize('billing.manage');
        $this->resetErrorBag();

        $payUrl = app(SubscriptionPortal::class)->subscribe(tenant(), $plan, Auth::user()->email, $this->document);

        session()->flash('status', $payUrl ? 'Plano escolhido. Pague a fatura para confirmar.' : 'Plano atualizado.');
        $this->redirectRoute('subscription', navigate: true);
    }

    public function cancel(): void
    {
        $this->authorize('billing.manage');

        app(SubscriptionPortal::class)->cancel(tenant(), Auth::user()->email);

        session()->flash('status', 'Assinatura cancelada. O acesso continua até o fim do período pago.');
        $this->redirectRoute('subscription', navigate: true);
    }

    public function render()
    {
        return view('livewire.tenant.subscription', [
            'data' => app(SubscriptionPortal::class)->overview(tenant()),
        ]);
    }
}
