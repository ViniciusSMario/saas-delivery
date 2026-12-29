<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('stock.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-ink" wire:navigate><x-icon name="chevron-left" class="size-4" /> Estoque</a>
            <h1 class="page-title mt-1">Fichas técnicas</h1>
            <p class="text-sm text-muted">{{ $withRecipe }} de {{ $products->count() }} produtos com ficha. Sem ficha, a venda não baixa estoque.</p>
        </div>
        <a href="{{ route('imports.index', ['tipo' => 'fichas']) }}" class="btn-secondary" wire:navigate><x-icon name="file" class="size-4" /> Importar fichas</a>
    </div>

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead><tr><th>Produto</th><th class="text-right">Preço</th><th class="text-right">Custo (ficha)</th><th class="text-right">Margem</th><th></th></tr></thead>
            <tbody>
                @forelse ($products as $row)
                    <tr wire:key="p-{{ $row['product']->id }}">
                        <td>
                            <p class="font-medium text-ink">{{ $row['product']->name }}</p>
                            <p class="text-xs text-muted">{{ $row['product']->category->name }}</p>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            @foreach ($row['prices'] as $size)
                                <p>@if ($size['size'])<span class="text-xs text-muted">{{ $size['size'] }}</span> @endif{{ $size['price']->format() }}</p>
                            @endforeach
                        </td>
                        <td class="text-right whitespace-nowrap">
                            @foreach ($row['prices'] as $size)
                                <p>{{ $size['cost']?->format() ?? '—' }}</p>
                            @endforeach
                        </td>
                        <td class="text-right whitespace-nowrap font-medium">
                            @foreach ($row['prices'] as $size)
                                <p @class(['text-accent-deep' => $size['margin'] !== null && $size['margin'] < 50, 'text-success-ink' => $size['margin'] !== null && $size['margin'] >= 65])>{{ $size['margin'] !== null ? number_format($size['margin'], 1, ',', '.').'%' : '—' }}</p>
                            @endforeach
                        </td>
                        <td class="text-right"><a href="{{ route('stock.recipe.product', $row['product']) }}" class="btn-link" wire:navigate>{{ $row['recipe'] ? 'Editar ficha' : 'Criar ficha' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">
                        <x-ui.empty icon="file" title="Nenhum produto no cardápio" text="A ficha técnica diz quanto de cada insumo um produto gasta. Cadastre os produtos primeiro.">
                            <a href="{{ route('menu.products.index') }}" class="btn-secondary" wire:navigate>Ir para os produtos</a>
                        </x-ui.empty>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <section class="card card-body">
        <h2 class="section-title">Adicionais</h2>
        <p class="hint">Ex.: "Bacon extra" consome 50 g de bacon. Opções sem ficha não baixam estoque.</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
            @foreach ($groups as $group)
                <div>
                    <p class="text-sm font-semibold">{{ $group->name }}</p>
                    <ul class="mt-1 space-y-1 text-sm">
                        @foreach ($group->addons as $addon)
                            <li class="flex justify-between gap-2" wire:key="a-{{ $addon->id }}">
                                <span>{{ $addon->name }} <span class="text-xs text-muted">{{ isset($addonCosts[$addon->id]) ? '· custo '.$addonCosts[$addon->id]->format() : '' }}</span></span>
                                <a href="{{ route('stock.recipe.addon', $addon) }}" class="btn-link text-xs" wire:navigate>{{ isset($addonCosts[$addon->id]) ? 'Editar' : 'Ficha' }}</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>
</div>
