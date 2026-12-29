@php
    $tz = 'America/Sao_Paulo';
    $style = [
        'ok' => ['check', 'green', 'Tudo certo'],
        'warning' => ['alert', 'amber', 'Atenção'],
        'error' => ['alert', 'red', 'Problema'],
    ];
    $worst = collect($checks)->contains('status', 'error') ? 'error' : (collect($checks)->contains('status', 'warning') ? 'warning' : 'ok');
@endphp
<div class="space-y-6" wire:poll.60s>
    <x-ui.page-header title="Saúde do sistema" subtitle="Fila, agendador, backups, cobrança e disco. Atualiza sozinha a cada minuto." />

    <div @class(['flex items-center gap-3 rounded-2xl border px-4 py-3 text-sm font-medium', 'border-success bg-success-tint text-success-ink' => $worst === 'ok', 'border-primary bg-primary-tint text-ink' => $worst === 'warning', 'border-accent bg-accent-tint text-accent-deep' => $worst === 'error'])>
        <x-icon :name="$style[$worst][0]" class="size-5" />
        {{ ['ok' => 'Tudo funcionando.', 'warning' => 'Funcionando, com pontos de atenção.', 'error' => 'Tem coisa precisando de ajuda.'][$worst] }}
    </div>

    <div class="grid gap-3 *:min-w-0 md:grid-cols-2">
        @foreach ($checks as $check)
            @php
                [$icon, $tone, $label] = $style[$check['status']];
            @endphp
            <section class="card card-body flex items-start gap-4" wire:key="check-{{ $check['key'] }}">
                <x-ui.icon-badge :icon="$icon" :tone="$tone" />
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-semibold text-ink">{{ $check['title'] }}</h2>
                        <span class="badge-{{ $tone }}">{{ $label }}</span>
                    </div>
                    <p class="mt-1 text-sm text-muted">{{ $check['message'] }}</p>
                    @if (! empty($check['details']))
                        <p class="mt-2 flex flex-wrap gap-1">
                            @foreach ($check['details'] as $slug)
                                <a href="{{ route('platform.tenants.index', ['q' => $slug]) }}" class="badge-gray hover:bg-surface-2" wire:navigate>{{ $slug }}</a>
                            @endforeach
                        </p>
                    @endif
                </div>
            </section>
        @endforeach
    </div>

    <section class="card overflow-hidden">
        <div class="card-header">
            <h2 class="section-title">Tarefas que falharam</h2>
            <span class="text-xs text-muted">Últimas 20</span>
        </div>
        <div class="overflow-x-auto">
            <table class="table table-cards">
                <thead><tr><th data-card="field">Quando</th><th data-card="title">Tarefa</th><th>Fila</th><th>Erro</th><th class="text-right">Ações</th></tr></thead>
                <tbody>
                    @forelse ($failed as $job)
                        <tr wire:key="job-{{ $job['uuid'] }}">
                            <td class="whitespace-nowrap text-muted">{{ \Illuminate\Support\Carbon::parse($job['failed_at'])->timezone($tz)->format('d/m H:i') }}</td>
                            <td class="font-medium text-ink">{{ $job['name'] }}</td>
                            <td class="text-muted">{{ $job['queue'] }}</td>
                            <td class="max-w-md font-mono text-xs text-accent-deep">{{ $job['error'] }}</td>
                            <td class="text-right whitespace-nowrap">
                                @can('platform.manage-tenants')
                                    <button type="button" wire:click="retry('{{ $job['uuid'] }}')" class="btn-link">Tentar de novo</button>
                                    <button type="button" wire:click="forget('{{ $job['uuid'] }}')" wire:confirm="Descartar esta tarefa? Ela não roda mais." class="btn-link ml-3 text-accent-deep">Descartar</button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty icon="check" title="Nenhuma tarefa com falha" text="E-mails, impressões, backups e avisos estão rodando." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
