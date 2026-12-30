<div class="space-y-6">
    <div>
        <h1 class="page-title">Categorias</h1>
        <p class="mt-1 text-sm text-muted">A ordem aqui é a ordem do cardápio. Categoria inativa some do cardápio público.</p>
    </div>

    <form wire:submit="save" class="card card-body grid gap-4 sm:grid-cols-[1fr_1.5fr] sm:items-start">
        <div>
            <label for="name" class="label">{{ $editingId ? 'Editar categoria' : 'Nova categoria' }}</label>
            <input wire:model="name" id="name" type="text" class="input" placeholder="Ex.: Pizzas" required>
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="description" class="label">Descrição (opcional)</label>
            <input wire:model="description" id="description" type="text" class="input" placeholder="Ex.: Massa de fermentação natural">
            @error('description') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>@include('livewire.tenant.menu.partials.menu-hours')</div>
        <div class="flex gap-2 sm:justify-end">
            <button type="submit" class="btn-primary">{{ $editingId ? 'Salvar' : 'Adicionar' }}</button>
            @if ($editingId)
                <button type="button" wire:click="cancel" class="btn-secondary">Cancelar</button>
            @endif
        </div>
    </form>

    @error('list') <div class="alert-error">{{ $message }}</div> @enderror

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead>
                <tr><th class="w-20" data-card="field">Ordem</th><th data-card="title">Categoria</th><th>Produtos</th><th>Tamanhos e sabores</th><th class="text-right">Ações</th></tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr wire:key="cat-{{ $category->id }}">
                        <td class="whitespace-nowrap">
                            <button type="button" wire:click="move({{ $category->id }}, -1)" class="btn-icon size-9" @disabled($loop->first) aria-label="Subir"><x-icon name="chevron-down" class="size-4 rotate-180" /></button>
                            <button type="button" wire:click="move({{ $category->id }}, 1)" class="btn-icon size-9" @disabled($loop->last) aria-label="Descer"><x-icon name="chevron-down" class="size-4" /></button>
                        </td>
                        <td>
                            <p class="font-medium text-ink">
                                {{ $category->name }}
                                @unless ($category->is_active)
                                    <span class="badge ml-1 bg-surface-2 text-muted">inativa</span>
                                @endunless
                            </p>
                            <p class="text-xs text-muted">{{ $category->description }}</p>
                            @if ($hours = $category->menuHours())<p class="mt-0.5 flex items-center gap-1 text-xs text-muted"><x-icon name="clock" class="size-3.5" /> {{ \Illuminate\Support\Str::ucfirst($hours->label()) }}</p>@endif
                        </td>
                        <td>
                            <a href="{{ route('menu.products.index', ['categoria' => $category->id]) }}" class="btn-link" wire:navigate>{{ $category->products_count }}</a>
                        </td>
                        <td>
                            <a href="{{ route('menu.categories.sizes', $category) }}" class="btn-link" wire:navigate aria-label="Tamanhos e sabores de {{ $category->name }}">{{ $category->choicesSummary() ?: 'Definir' }}</a>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" wire:click="edit({{ $category->id }})" class="btn-link">Editar</button>
                            <button type="button" wire:click="toggle({{ $category->id }})" class="btn-link ml-3">{{ $category->is_active ? 'Desativar' : 'Ativar' }}</button>
                            <button type="button" wire:click="delete({{ $category->id }})" wire:confirm="Excluir a categoria {{ $category->name }}?" class="btn-link ml-3 text-accent-deep">Excluir</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">
                        <x-ui.empty icon="tag" title="Nenhuma categoria ainda" text="Crie acima (ex.: Pizzas, Bebidas, Sobremesas) ou importe o cardápio pela planilha: as categorias vêm junto.">
                            <a href="{{ route('menu.import') }}" class="btn-secondary" wire:navigate><x-icon name="file" class="size-4" /> Importar planilha</a>
                        </x-ui.empty>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
