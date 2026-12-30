<div class="space-y-6">
    <div>
        <h1 class="page-title">Auditoria</h1>
        <p class="mt-1 text-sm text-muted">Quem fez o quê no sistema deste estabelecimento.</p>
    </div>

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead>
                <tr>
                    <th data-card="field">Quando</th>
                    <th>Quem</th>
                    <th data-card="title">O quê</th>
                    <th>Detalhes</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr wire:key="log-{{ $log->id }}">
                        <td class="whitespace-nowrap text-muted">{{ $log->created_at->timezone($timezone)->format('d/m/Y H:i') }}</td>
                        <td>{{ $log->user?->name ?? 'Sistema' }}</td>
                        <td>
                            {{ $log->actionLabel() }}
                            @isset ($subjects[$log->id])
                                <span class="text-muted">· {{ $subjects[$log->id] }}</span>
                            @endisset
                        </td>
                        <td class="max-w-md">
                            @foreach (\App\Modules\Access\AuditText::lines($log) as [$field, $text])
                                <p class="line-clamp-3 text-xs text-muted"><span class="font-medium">{{ $field }}:</span> {{ $text }}</p>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty icon="list" title="Nenhum registro ainda" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links() }}
</div>
