<form wire:submit="save" data-guard class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('stock.recipes') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-ink" wire:navigate><x-icon name="chevron-left" class="size-4" /> Fichas técnicas</a>
            <h1 class="page-title mt-1">Ficha técnica · {{ $owner->name }}</h1>
            <p class="text-sm text-muted">{{ $ownerType === 'addon' ? 'Adicional: consumo extra por unidade do item.' : 'O que uma unidade do produto consome.' }}</p>
        </div>
        <button type="submit" class="btn-primary"><x-icon name="check" class="size-4" /> Salvar ficha</button>
    </div>

    @if ($items->isEmpty())
        <div class="alert-error">Cadastre os insumos antes. <a href="{{ route('stock.index') }}" class="font-medium underline" wire:navigate>Ir para o estoque</a></div>
    @endif

    <section class="card card-body">
        <div class="space-y-2">
            @foreach ($lines as $i => $line)
                @php($item = $items->firstWhere('id', (int) $line['stock_item_id']))
                <div wire:key="line-{{ $i }}" class="grid grid-cols-[1fr_7rem_6rem_auto] items-start gap-2">
                    <select wire:model.live="lines.{{ $i }}.stock_item_id" class="input" aria-label="Insumo">
                        <option value="">Insumo</option>
                        @foreach ($items as $option)
                            <option value="{{ $option->id }}">{{ $option->name }} ({{ $option->unit->code }})</option>
                        @endforeach
                    </select>
                    <input wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" type="text" inputmode="decimal" class="input text-right" placeholder="Qtd." aria-label="Quantidade">
                    <select wire:model.live="lines.{{ $i }}.unit_id" class="input" aria-label="Unidade">
                        @foreach ($units as $unit)
                            @if (! $item || $unit->compatibleWith($item->unit))
                                <option value="{{ $unit->id }}">{{ $unit->code }}</option>
                            @endif
                        @endforeach
                    </select>
                    <button type="button" wire:click="removeLine({{ $i }})" class="btn-secondary h-9 px-3 text-accent-deep" aria-label="Remover">×</button>
                    @error("lines.$i") <p class="field-error col-span-4">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
        <button type="button" wire:click="addLine" class="btn-secondary mt-3">+ Insumo</button>
    </section>

    <section class="card card-body grid gap-4 text-sm sm:grid-cols-3">
        @foreach ($prices as $row)
            @php($size = $row['size'] ? ' · '.$row['size'] : '')
            <div><p class="text-muted">Custo pela ficha{{ $size }}</p><p class="text-lg font-semibold">{{ $row['cost']->format() }}</p></div>
            <div><p class="text-muted">Preço de venda{{ $size }}</p><p class="text-lg font-semibold">{{ $row['price']->format() }}</p></div>
            <div><p class="text-muted">Margem{{ $size }}</p><p class="text-lg font-semibold">{{ $row['margin'] !== null ? number_format($row['margin'], 1, ',', '.').'%' : '—' }}</p></div>
        @endforeach
        <p class="hint sm:col-span-3">Custo calculado pelo custo médio atual de cada insumo (atualizado a cada entrada).{{ $prices->count() > 1 ? ' Cada tamanho gasta a parte da ficha definida em Categorias, Tamanhos e sabores.' : '' }}</p>
    </section>
</form>
