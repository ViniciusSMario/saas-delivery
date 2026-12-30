<div class="space-y-6">
    <x-ui.page-header title="Produtos" subtitle="“Esgotado” mantém o produto no cardápio, sem permitir pedido.">
        <a href="{{ url('/cardapio') }}" target="_blank" class="btn-secondary"><x-icon name="external" class="size-4" /> Ver cardápio</a>
        <a href="{{ route('menu.import') }}" class="btn-secondary" wire:navigate><x-icon name="file" class="size-4" /> Importar planilha</a>
        @if ($categories->isNotEmpty())
            <a href="{{ route('menu.products.create') }}" class="btn-primary" wire:navigate><x-icon name="plus" class="size-4" /> Novo produto</a>
        @endif
    </x-ui.page-header>

    @if ($categories->isEmpty())
        <div class="alert-warning">
            <x-icon name="alert" class="mt-0.5 size-4" />
            <span>Crie uma categoria antes de cadastrar produtos. <a href="{{ route('menu.categories') }}" class="font-semibold underline" wire:navigate>Ir para categorias</a>
                ou <a href="{{ route('menu.import') }}" class="font-semibold underline" wire:navigate>importe o cardápio de uma planilha</a> (as categorias são criadas sozinhas).</span>
        </div>
    @endif

    <div class="card overflow-hidden">
        <div class="flex flex-wrap gap-2 border-b border-line p-3">
            <label class="relative min-w-56 flex-1">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-faint" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Buscar por nome ou código" class="input pl-9" aria-label="Buscar">
            </label>
            <select wire:model.live="categoryId" class="input w-auto" aria-label="Categoria">
                <option value="">Todas as categorias</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="status" class="input w-auto" aria-label="Situação">
                <option value="">Todas as situações</option>
                <option value="active">Ativos</option>
                <option value="inactive">Inativos</option>
                <option value="sold_out">Esgotados</option>
                <option value="promo">Com promoção</option>
            </select>
        </div>

        @if ($withoutCode)
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-surface px-4 py-2.5 text-sm">
                <span class="text-muted"><strong class="text-ink">{{ $withoutCode }}</strong> {{ $withoutCode === 1 ? 'produto está' : 'produtos estão' }} sem código do PDV.</span>
                <button type="button" wire:click="previewNumbering" class="btn-secondary btn-sm bg-white">Numerar {{ $withoutCode === 1 ? 'o produto' : 'todos' }}</button>
            </div>
        @endif

        <div class="overflow-x-auto">
            <table class="table table-cards">
                <thead>
                    <tr><th>Produto</th><th>Categoria</th><th class="text-right">Preço</th><th class="text-right">Ações</th></tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">
                            <td>
                                <div class="flex items-center gap-3">
                                    @if ($product->cover)
                                        <img src="{{ route('menu.images.show', ['image' => $product->cover, 'p' => 1]) }}" alt="" class="size-11 rounded-xl object-cover" loading="lazy">
                                    @else
                                        <div class="flex size-11 items-center justify-center rounded-full bg-primary-tint text-primary"><x-icon name="utensils" class="size-5" /></div>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="font-semibold text-ink">
                                            @if ($product->code)<span class="mr-1 font-mono text-xs font-normal text-muted">{{ $product->code }}</span>@endif
                                            {{ $product->name }}
                                        </p>
                                        <p class="mt-0.5 flex flex-wrap gap-1">
                                            @unless ($product->is_active)<span class="badge-gray">inativo</span>@endunless
                                            @unless ($product->is_available)<span class="badge-amber">esgotado</span>@endunless
                                            @if ($product->is_featured)<span class="badge-brand">destaque</span>@endif
                                            @if ($promo = $product->promoPrice())<span @class(['badge-green' => $promo->isOn(), 'badge-gray' => ! $promo->isOn()])>{{ $promo->hasEnded() ? 'promoção encerrada' : 'promoção: '.$promo->label() }}</span>@endif
                                            @if ($hours = $product->menuHours())<span class="badge-gray">{{ $hours->label() }}</span>@endif
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="text-muted">{{ $product->category->name }}</td>
                            <td class="text-right font-semibold whitespace-nowrap tabular-nums">@if ($product->isSized())<span class="block text-xs font-normal text-muted">a partir de</span>@endif<x-ui.price :product="$product" /></td>
                            <td class="text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" wire:click="toggleAvailability({{ $product->id }})" @class(['btn-sm', 'btn-ghost text-warning-ink hover:bg-primary-tint' => $product->is_available, 'btn-secondary' => ! $product->is_available])>
                                        {{ $product->is_available ? 'Marcar esgotado' : 'Voltou' }}
                                    </button>
                                    <a href="{{ route('menu.products.edit', $product) }}" class="btn-icon btn-ghost size-8" wire:navigate title="Editar" aria-label="Editar {{ $product->name }}"><x-icon name="edit" class="size-4" /></a>
                                    <button type="button" wire:click="delete({{ $product->id }})" wire:confirm="Excluir {{ $product->name }}? Ele sai do cardápio; pedidos antigos não são afetados." class="btn-icon btn-ghost size-8 text-accent hover:bg-accent-tint hover:text-accent-deep" title="Excluir" aria-label="Excluir {{ $product->name }}"><x-icon name="trash" class="size-4" /></button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4">
                            @if ($search !== '' || $categoryId || $status !== '')
                                <x-ui.empty icon="search" title="Nenhum produto encontrado" text="Nada com essa busca ou filtro.">
                                    <button type="button" wire:click="clearFilters" class="btn-secondary">Limpar filtros</button>
                                </x-ui.empty>
                            @else
                                <x-ui.empty icon="book" title="Seu cardápio ainda está vazio" text="Cadastre um produto de cada vez ou traga tudo de uma vez pela planilha (Excel ou CSV), com categorias, preços e adicionais.">
                                    @if ($categories->isEmpty())
                                        <a href="{{ route('menu.categories') }}" class="btn-primary" wire:navigate><x-icon name="plus" class="size-4" /> Criar categoria</a>
                                    @else
                                        <a href="{{ route('menu.products.create') }}" class="btn-primary" wire:navigate><x-icon name="plus" class="size-4" /> Novo produto</a>
                                    @endif
                                    <a href="{{ route('menu.import') }}" class="btn-secondary" wire:navigate><x-icon name="file" class="size-4" /> Importar planilha</a>
                                    @can('establishment.manage')
                                        <a href="{{ route('onboarding', ['step' => 'menu']) }}" class="btn-ghost" wire:navigate>Usar um modelo pronto</a>
                                    @endcan
                                </x-ui.empty>
                            @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $products->links() }}

    @if ($numbering)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-ink/50 p-4 sm:items-center" wire:click.self="cancelNumbering" x-data @keydown.escape.window="$wire.cancelNumbering()">
            <form wire:submit="saveNumbering" class="card flex max-h-full w-full max-w-lg flex-col gap-4 p-5" role="dialog" aria-modal="true" aria-label="Numerar produtos sem código">
                <div>
                    <h3 class="text-lg font-extrabold">Confira os códigos</h3>
                    <p class="text-sm text-muted">Cada categoria segue a própria numeração. Quem já tem código não muda, e depois você pode trocar qualquer um no produto.</p>
                </div>
                @error('numbering') <p class="alert-warning"><x-icon name="alert" class="mt-0.5 size-4" /> <span>{{ $message }}</span></p> @enderror
                <div class="min-h-0 flex-1 overflow-y-auto rounded-xl border border-line text-sm" tabindex="0" aria-label="Códigos novos">
                    @foreach ($numberingGroups as $category => $rows)
                        <section wire:key="numbering-{{ $rows->first()['product']->category_id }}">
                            <h4 class="sticky top-0 border-b border-line bg-surface px-4 py-2 font-bold">{{ $category }}</h4>
                            <ul class="divide-y divide-line">
                                @foreach ($rows as $row)
                                    <li class="flex items-baseline gap-3 px-4 py-2">
                                        <span class="w-12 shrink-0 font-mono font-bold">{{ $row['code'] }}</span>
                                        <span class="min-w-0 flex-1 break-words">{{ $row['product']->name }}</span>
                                        @unless ($row['product']->is_active)<span class="badge-gray">inativo</span>@endunless
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="cancelNumbering" class="btn-secondary">Cancelar</button>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar {{ count($numbering) === 1 ? 'o código' : count($numbering).' códigos' }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
