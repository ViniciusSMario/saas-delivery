<div class="space-y-6">
    <x-ui.page-header title="Prévia da nota" subtitle="Escolha uma venda para ver a nota que sairia dela e o que ainda falta. Nada é enviado à SEFAZ." />
    @include('livewire.tenant.fiscal.tabs', ['current' => 'fiscal.previews'])

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead><tr><th>Venda</th><th>Tipo</th><th>Data</th><th class="text-right">Total</th><th></th></tr></thead>
            <tbody>
                @forelse ($sales as $sale)
                    <tr wire:key="{{ $sale['kind'] }}-{{ $sale['id'] }}">
                        <td class="font-medium text-stone-900">{{ $sale['name'] }}</td>
                        <td>{{ $sale['type'] }}</td>
                        <td class="whitespace-nowrap">{{ $sale['date']->timezone($timezone)->format('d/m/Y H:i') }}</td>
                        <td class="text-right whitespace-nowrap tabular-nums">{{ $sale['total']->format() }}</td>
                        <td class="text-right"><a href="{{ route('fiscal.preview', [$sale['kind'], $sale['id']]) }}" class="btn-link whitespace-nowrap" wire:navigate>Ver a nota<span class="sr-only"> de {{ $sale['name'] }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty icon="file" title="Nenhuma venda ainda" text="Os pedidos e as contas fechadas aparecem aqui." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
