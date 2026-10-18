@php
    $subscriptionLabels = \App\Platform\Billing\Portal::STATUS_LABELS + ['courtesy' => 'Cortesia'];
    $subscriptionBadges = ['trialing' => 'badge-blue', 'active' => 'badge-green', 'past_due' => 'badge-red', 'canceled' => 'badge-gray', 'courtesy' => 'badge-violet'];
    $port = parse_url(config('app.url'), PHP_URL_PORT);
    $tz = 'America/Sao_Paulo';
    $filtered = trim($search) !== '' || $status !== '' || $filtro !== '';
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Estabelecimentos" :subtitle="($counts['active'] ?? 0).' ativos · '.($counts['suspended'] ?? 0).' suspensos · '.$counts->sum().' no total'">
        <a href="{{ route('platform.tenants.export', array_filter(['q' => $search, 'status' => $status, 'filtro' => $filtro, 'ordem' => $sort])) }}" class="btn-secondary">
            <x-icon name="download" class="size-4" /> Exportar CSV
        </a>
        @can('platform.manage-tenants')
            <a href="{{ route('platform.tenants.create') }}" class="btn-primary" wire:navigate><x-icon name="plus" class="size-4" /> Novo estabelecimento</a>
        @endcan
    </x-ui.page-header>

    {{-- Recortes prontos (os mesmos do Início) --}}
    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 scrollbar-none sm:mx-0 sm:flex-wrap sm:px-0">
        <button type="button" wire:click="$set('filtro', '')" @class(['chip', 'chip-active' => $filtro === ''])>Todos</button>
        @foreach ($segments as $key => [$label])
            <button type="button" wire:click="$set('filtro', '{{ $key }}')" @class(['chip', 'chip-active' => $filtro === $key])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-3">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Nome, slug, e-mail ou CNPJ" class="input sm:max-w-xs" aria-label="Buscar">
        <select wire:model.live="status" class="input w-auto" aria-label="Status">
            <option value="">Todos os status</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}">{{ $s->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="sort" class="input w-auto" aria-label="Ordenar">
            @foreach ($sorts as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    @if (isset($segments[$filtro]))
        <p class="-mt-2 text-sm text-stone-500"><strong class="text-stone-700">{{ $segments[$filtro][0] }}:</strong> {{ $segments[$filtro][1] }}</p>
    @endif

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead>
                <tr>
                    <th>Estabelecimento</th>
                    <th>Assinatura</th>
                    <th>Primeiros passos</th>
                    <th class="text-right">Pedidos (30 d)</th>
                    <th>Último pedido</th>
                    <th>Status</th>
                    <th class="text-right">Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    @php
                        $domain = $tenant->domains->first()?->domain;
                        $subscription = $tenant->subscription_status ?? 'courtesy';
                        $activity = $tenant->activity;
                    @endphp
                    <tr wire:key="tenant-{{ $tenant->id }}">
                        <td>
                            <a href="{{ route('platform.tenants.show', $tenant) }}" class="font-semibold text-stone-900 hover:text-brand-700" wire:navigate>{{ $tenant->name }}</a>
                            <p class="text-xs text-stone-500">
                                @if ($domain)
                                    <a href="http://{{ $domain }}{{ $port ? ':'.$port : '' }}" target="_blank" class="hover:underline">{{ $domain }}</a>
                                @else
                                    {{ $tenant->slug }}
                                @endif
                            </p>
                            @if ($tenant->billing_email)
                                <p class="flex items-center gap-1 text-xs text-stone-500">
                                    {{ $tenant->billing_email }}
                                    @if (! $tenant->email_verified_at)<span class="badge-amber">não confirmado</span>@endif
                                </p>
                            @endif
                        </td>
                        <td>
                            <span class="{{ $subscriptionBadges[$subscription] ?? 'badge-gray' }}">{{ $subscriptionLabels[$subscription] ?? $subscription }}</span>
                            <span class="block text-xs text-stone-500">
                                {{ $tenant->plan?->name ?? 'Sem plano' }}
                                @if ($subscription === 'trialing' && $tenant->trial_ends_at) · até {{ $tenant->trial_ends_at->timezone($tz)->format('d/m') }}@endif
                            </span>
                        </td>
                        <td>@include('livewire.platform.partials.onboarding-bar', ['activity' => $activity])</td>
                        <td class="text-right tabular-nums">{{ $activity ? number_format($activity->orders_30d, 0, ',', '.') : '—' }}</td>
                        <td class="whitespace-nowrap text-stone-600">
                            @if ($activity?->last_order_at)
                                <span title="{{ $activity->last_order_at->timezone($tz)->format('d/m/Y H:i') }}">{{ $activity->last_order_at->diffForHumans() }}</span>
                            @else
                                <span class="text-stone-400">nunca</span>
                            @endif
                        </td>
                        <td><span class="{{ $tenant->status->badge() }}">{{ $tenant->status->label() }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            @can('platform.manage-tenants')
                                @if ($tenant->status->value === 'active')
                                    <button type="button" wire:click="suspend('{{ $tenant->id }}')" wire:confirm="Suspender {{ $tenant->name }}? O app e o cardápio ficam bloqueados até a reativação." class="btn-link text-amber-700">Suspender</button>
                                @elseif ($tenant->status->value === 'suspended')
                                    <button type="button" wire:click="reactivate('{{ $tenant->id }}')" wire:confirm="Reativar {{ $tenant->name }}?" class="btn-link">Reativar</button>
                                @endif
                            @endcan
                            <a href="{{ route('platform.tenants.show', $tenant) }}" class="btn-link ml-3" wire:navigate>Detalhes</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">
                        @if ($filtered)
                            <x-ui.empty icon="search" title="Nenhum estabelecimento encontrado" :text="isset($segments[$filtro]) && trim($search) === '' && $status === '' ? 'Ninguém neste recorte agora. Bom sinal!' : 'Nada com essa busca ou filtro.'">
                                <button type="button" wire:click="clearFilters" class="btn-secondary">Limpar filtros</button>
                            </x-ui.empty>
                        @else
                            <x-ui.empty icon="store" title="Nenhum estabelecimento ainda" />
                        @endif
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $tenants->links() }}
</div>
