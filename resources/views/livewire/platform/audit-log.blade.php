@php
    $tz = 'America/Sao_Paulo';
    // Detalhes legíveis: "campo: antes → depois" ou "campo: valor".
    $describe = function (array $payload): string {
        return collect($payload)->map(function ($value, $key) {
            if (is_array($value) && array_key_exists('antes', $value)) {
                $from = is_array($value['antes']) ? json_encode($value['antes'], JSON_UNESCAPED_UNICODE) : ($value['antes'] ?? '—');
                $to = is_array($value['depois']) ? json_encode($value['depois'], JSON_UNESCAPED_UNICODE) : ($value['depois'] ?? '—');

                return "{$key}: {$from} → {$to}";
            }

            return $key.': '.(is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (is_bool($value) ? ($value ? 'sim' : 'não') : $value));
        })->implode(' · ');
    };
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Registro" subtitle="Tudo o que a equipe fez no admin: estabelecimentos, planos, equipe e avisos." />

    <div class="flex flex-wrap gap-3">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Estabelecimento, plano ou pessoa afetada" class="input sm:max-w-xs" aria-label="Buscar">
        <select wire:model.live="actor" class="input w-auto" aria-label="Quem fez">
            <option value="">Todas as pessoas</option>
            @foreach ($actors as $email)
                <option value="{{ $email }}">{{ $email }}</option>
            @endforeach
        </select>
        <select wire:model.live="action" class="input w-auto" aria-label="Ação">
            <option value="">Todas as ações</option>
            @foreach ($groups as $group => $options)
                <optgroup label="{{ $group }}">
                    @foreach ($options as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead><tr><th data-card="field">Quando</th><th>Quem</th><th data-card="title">O quê</th><th>Onde</th><th>Detalhes</th></tr></thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr wire:key="log-{{ $log->id }}">
                        <td class="whitespace-nowrap text-stone-500" title="{{ $log->ip }}">{{ $log->created_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                        <td class="text-stone-700">{{ $log->actor ?? '—' }}</td>
                        <td class="font-medium text-stone-900">{{ $log->label() }}</td>
                        <td>
                            @if ($log->tenant)
                                <a href="{{ route('platform.tenants.show', $log->tenant) }}" class="font-medium text-brand-700 hover:underline" wire:navigate>{{ $log->tenant->name }}</a>
                            @else
                                {{ $log->subject ?? '—' }}
                            @endif
                        </td>
                        <td class="max-w-md text-xs text-stone-500">{{ $describe($log->payload ?? []) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty icon="list" title="Nada registrado" text="As ações da equipe no admin aparecem aqui." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links() }}
</div>
