<?php

namespace App\Livewire\Platform\Tenants;

use App\Platform\Actions\ChangeTenantStatus;
use App\Platform\Models\TenantActivity;
use App\Platform\TenantSegments;
use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.platform')]
#[Title('Estabelecimentos')]
class Index extends Component
{
    use WithPagination;

    public const SORTS = [
        'recentes' => 'Mais recentes',
        'pedidos' => 'Mais pedidos (30 dias)',
        'ultimo_pedido' => 'Último pedido',
        'nome' => 'Nome',
    ];

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    /** Recorte pronto (TenantSegments): novos, teste acabando, inadimplentes... */
    #[Url]
    public string $filtro = '';

    #[Url(as: 'ordem')]
    public string $sort = 'recentes';

    public function updated($property): void
    {
        if (in_array($property, ['search', 'status', 'filtro', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'filtro');
        $this->resetPage();
    }

    public function suspend(string $tenantId, ChangeTenantStatus $action): void
    {
        $this->authorize('platform.manage-tenants');

        $tenant = $action->suspend(Tenant::findOrFail($tenantId), Auth::guard('platform')->user()->email);
        session()->flash('status', "{$tenant->name} foi suspenso.");
        $this->redirectRoute('platform.tenants.index', navigate: true);
    }

    public function reactivate(string $tenantId, ChangeTenantStatus $action): void
    {
        $this->authorize('platform.manage-tenants');

        $tenant = $action->reactivate(Tenant::findOrFail($tenantId), Auth::guard('platform')->user()->email);
        session()->flash('status', "{$tenant->name} foi reativado.");
        $this->redirectRoute('platform.tenants.index', navigate: true);
    }

    /** A mesma busca serve à tela e à exportação em CSV. */
    public static function query(string $search, string $status, string $filtro, string $sort): Builder
    {
        $query = Tenant::query()
            ->with(['plan', 'activity', 'domains' => fn ($q) => $q->orderByDesc('is_primary')])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when(TenantSegments::exists($filtro), fn ($q) => TenantSegments::apply($q, $filtro))
            ->when(trim($search) !== '', function ($q) use ($search) {
                $term = '%'.mb_strtolower(trim($search)).'%';
                $digits = preg_replace('/\D/', '', $search);
                $q->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$term])
                    ->orWhere('slug', 'like', $term)
                    ->orWhereRaw('lower(billing_email) like ?', [$term])
                    ->orWhere('document', 'like', $term)
                    ->when(strlen($digits) >= 4, fn ($q) => $q->orWhereRaw("regexp_replace(coalesce(document, ''), '[^0-9]', '', 'g') like ?", ['%'.$digits.'%'])));
            });

        $activity = fn (string $column) => TenantActivity::query()->select($column)->whereColumn('tenant_activity.tenant_id', 'tenants.id');

        return match ($sort) {
            'pedidos' => $query->orderByRaw('('.$activity('orders_30d')->toSql().') desc nulls last')->latest(),
            'ultimo_pedido' => $query->orderByRaw('('.$activity('last_order_at')->toSql().') desc nulls last')->latest(),
            'nome' => $query->orderBy('name'),
            default => $query->latest(),
        };
    }

    public function render()
    {
        $counts = Tenant::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('livewire.platform.tenants.index', [
            'tenants' => self::query($this->search, $this->status, $this->filtro, $this->sort)->paginate(25),
            'counts' => $counts,
            'statuses' => TenantStatus::cases(),
            'segments' => TenantSegments::LIST,
            'sorts' => self::SORTS,
        ]);
    }
}
