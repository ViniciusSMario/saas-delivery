<?php

namespace App\Livewire\Platform;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Platform\Models\TenantActivity;
use App\Platform\SystemHealth;
use App\Platform\TenantActivityCollector;
use App\Platform\TenantSegments;
use App\Support\Money;
use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Início do admin: o que pede ação hoje (testes acabando, inadimplentes, quem travou no
 * começo ou parou de vender), os números da plataforma e os cadastros recentes.
 */
#[Layout('components.layouts.platform')]
#[Title('Início')]
class Dashboard extends Component
{
    use Toasts;

    /** Lê de novo o uso de todos os estabelecimentos (normalmente roda de hora em hora). */
    public function refreshActivity(TenantActivityCollector $collector): void
    {
        $this->authorize('platform.manage-tenants');

        $result = $collector->collectAll();
        $result['failed']
            ? $this->toast('Atualizado, com falha em: '.implode(', ', $result['failed']).'.', 'warning')
            : $this->toast("Números atualizados ({$result['collected']} estabelecimentos).");
    }

    public function render(SystemHealth $health)
    {
        $segments = collect(TenantSegments::LIST)->map(fn ($info, $key) => [
            'key' => $key,
            'title' => $info[0],
            'text' => $info[1],
            'icon' => $info[2],
            'tone' => $info[3],
            'count' => TenantSegments::apply(Tenant::query(), $key)->count(),
        ]);

        $live = TenantActivity::query()->whereHas('tenant', fn ($q) => $q->where('status', TenantStatus::Active->value));

        return view('livewire.platform.dashboard', [
            'segments' => $segments,
            'activeCount' => Tenant::query()->where('status', TenantStatus::Active->value)->count(),
            'mrr' => Money::cents((int) Tenant::query()->where('subscription_status', 'active')
                ->join('plans', 'plans.id', '=', 'tenants.plan_id')->sum('plans.price_cents')),
            'orders30d' => (int) (clone $live)->sum('orders_30d'),
            'revenue30d' => Money::cents((int) (clone $live)->sum('revenue_30d_cents')),
            'selling' => (clone $live)->where('last_order_at', '>=', now()->subDays(7))->count(),
            'collectedAt' => TenantActivity::query()->min('collected_at'),
            'health' => $health->summary(),
            'recent' => Tenant::query()->with(['plan', 'activity'])->latest()->limit(8)->get(),
        ]);
    }
}
