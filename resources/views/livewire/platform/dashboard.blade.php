@php
    $tz = 'America/Sao_Paulo';
    $readAt = $collectedAt ? \Illuminate\Support\Carbon::parse($collectedAt) : null;
    $readAt = $readAt ? ($readAt->diffInSeconds(now()) < 60 ? 'agora há pouco' : $readAt->diffForHumans()) : null;
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Início" :subtitle="$readAt ? 'Uso dos estabelecimentos lido '.$readAt.' (atualiza de hora em hora).' : 'O uso dos estabelecimentos ainda não foi lido.'">
        @can('platform.manage-tenants')
            <button type="button" wire:click="refreshActivity" class="btn-secondary"><x-icon name="refresh" class="size-4" /> Atualizar agora</button>
        @endcan
        <a href="{{ route('platform.tenants.index') }}" class="btn-secondary" wire:navigate><x-icon name="store" class="size-4" /> Estabelecimentos</a>
    </x-ui.page-header>

    @if ($health['errors'] || $health['warnings'])
        <a href="{{ route('platform.health') }}" wire:navigate @class(['flex items-center gap-3 rounded-2xl border px-4 py-3 text-sm font-medium transition hover:shadow-md', 'border-red-200 bg-red-50 text-red-900' => $health['errors'], 'border-amber-200 bg-amber-50 text-amber-900' => ! $health['errors']])>
            <x-icon name="alert" class="size-5" />
            <span class="flex-1">Saúde do sistema: {{ $health['errors'] ? $health['errors'].' problema(s)' : '' }}{{ $health['errors'] && $health['warnings'] ? ' e ' : '' }}{{ $health['warnings'] ? $health['warnings'].' ponto(s) de atenção' : '' }}.</span>
            <span class="font-semibold underline">Ver</span>
        </a>
    @endif

    {{-- Números da plataforma --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="Estabelecimentos ativos" :value="$activeCount" icon="store" tone="brand" :hint="$selling.' venderam nos últimos 7 dias'" :href="route('platform.tenants.index', ['status' => 'active'])" />
        <x-ui.stat label="Receita recorrente (MRR)" :value="$mrr->format()" icon="trending" tone="green" hint="Assinaturas pagas" :href="route('platform.billing.index')" />
        <x-ui.stat label="Pedidos (30 dias)" :value="number_format($orders30d, 0, ',', '.')" icon="orders" tone="blue" hint="Somando todos os estabelecimentos" />
        <x-ui.stat label="Vendido pelos clientes (30 dias)" :value="$revenue30d->format()" icon="cash" tone="violet" hint="Pedidos não cancelados" />
    </div>

    {{-- O que pede ação --}}
    <section>
        <h2 class="section-title">Pedem atenção</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($segments as $segment)
                <a href="{{ route('platform.tenants.index', ['filtro' => $segment['key']]) }}" wire:navigate
                   @class(['card card-body flex items-start gap-4 transition hover:border-brand-300 hover:shadow-md', 'opacity-60' => ! $segment['count']])>
                    <x-ui.icon-badge :icon="$segment['icon']" :tone="$segment['count'] ? $segment['tone'] : 'gray'" />
                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="font-semibold text-stone-900">{{ $segment['title'] }}</span>
                            <span class="text-2xl font-bold tabular-nums">{{ $segment['count'] }}</span>
                        </span>
                        <span class="mt-0.5 block text-sm text-stone-500">{{ $segment['text'] }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Cadastros recentes --}}
    <section class="card overflow-hidden">
        <div class="card-header">
            <h2 class="section-title">Cadastros recentes</h2>
            <a href="{{ route('platform.tenants.index') }}" class="btn-link" wire:navigate>Ver todos</a>
        </div>
        <div class="overflow-x-auto">
            <table class="table table-cards">
                <thead><tr><th>Estabelecimento</th><th>Criado</th><th>Primeiros passos</th><th class="text-right">Pedidos (30 d)</th><th>Situação</th></tr></thead>
                <tbody>
                    @forelse ($recent as $tenant)
                        <tr wire:key="r-{{ $tenant->id }}">
                            <td>
                                <a href="{{ route('platform.tenants.show', $tenant) }}" class="font-semibold text-stone-900 hover:text-brand-700" wire:navigate>{{ $tenant->name }}</a>
                                <span class="block text-xs text-stone-500">{{ $tenant->plan?->name ?? 'Sem plano' }} · {{ $tenant->billing_email ?? $tenant->slug }}</span>
                            </td>
                            <td class="whitespace-nowrap text-stone-600">{{ $tenant->created_at->timezone($tz)->format('d/m H:i') }}</td>
                            <td>@include('livewire.platform.partials.onboarding-bar', ['activity' => $tenant->activity])</td>
                            <td class="text-right tabular-nums">{{ $tenant->activity?->orders_30d ?? '—' }}</td>
                            <td>
                                <span class="{{ $tenant->status->badge() }}">{{ $tenant->status->label() }}</span>
                                @if (! $tenant->email_verified_at)<span class="badge-amber">e-mail pendente</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty icon="store" title="Nenhum estabelecimento ainda" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
