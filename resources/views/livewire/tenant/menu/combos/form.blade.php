<form wire:submit="save" data-guard class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('menu.combos.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-ink" wire:navigate><x-icon name="chevron-left" class="size-4" /> Combos</a>
            <h1 class="page-title mt-1">{{ $comboId ? 'Editar combo' : 'Novo combo' }}</h1>
        </div>
        <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar</button>
    </div>

    <section class="card card-body grid gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <label for="name" class="label">Nome</label>
            <input wire:model="name" id="name" type="text" class="input" placeholder="Ex.: Combo Família" required>
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="price" class="label">Preço do combo (R$)</label>
            <input wire:model.blur="price" id="price" type="text" inputmode="decimal" class="input" placeholder="59,90" required>
            @error('price') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="sm:col-span-3">
            <label for="description" class="label">Descrição</label>
            <textarea wire:model="description" id="description" rows="2" class="input"></textarea>
        </div>
        <label class="flex items-center gap-2 text-sm sm:col-span-3"><input type="checkbox" wire:model="is_active" class="checkbox"> Ativo</label>
        <div class="sm:col-span-3">@include('livewire.tenant.menu.partials.menu-hours')</div>
    </section>

    <section class="card card-body">
        <h2 class="section-title">Itens</h2>
        @error('items') <p class="field-error">{{ $message }}</p> @enderror

        <div class="mt-4 space-y-2">
            @foreach ($items as $index => $item)
                <div wire:key="item-{{ $index }}" class="grid grid-cols-[5rem_1fr_auto] items-start gap-2">
                    <div>
                        <input wire:model.live.debounce.400ms="items.{{ $index }}.quantity" type="number" min="1" max="20" class="input" aria-label="Quantidade">
                        @error("items.$index.quantity") <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <select wire:model.live="items.{{ $index }}.product_id" class="input" aria-label="Produto">
                            <option value="">Escolha um produto</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }} · {{ $product->category->name }} · {{ $product->priceLabel() }}</option>
                            @endforeach
                        </select>
                        @error("items.$index.product_id") <p class="field-error">{{ $message }}</p> @enderror
                        @php($chosen = $products->firstWhere('id', (int) $item['product_id']))
                        @if ($chosen?->isSized())
                            <select wire:key="size-{{ $index }}-{{ $chosen->id }}" wire:model.live="items.{{ $index }}.size_id" class="input mt-2" aria-label="Tamanho de {{ $chosen->name }}">
                                <option value="">Escolha o tamanho</option>
                                @foreach ($chosen->sizes->sortBy('size.position') as $row)
                                    <option value="{{ $row->category_size_id }}">{{ $row->size->name }} · {{ $row->price_cents->format() }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <button type="button" wire:click="removeItem({{ $index }})" class="btn-secondary h-9 px-3 text-accent-deep" aria-label="Remover item" @disabled(count($items) === 1)>×</button>
                </div>
            @endforeach
        </div>

        <button type="button" wire:click="addItem" class="btn-secondary mt-3">+ Adicionar item</button>

        <p class="mt-4 text-sm text-muted">
            Avulso: <strong>{{ $regular->format() }}</strong>
            @if ($priceValue && $regular->greaterThan($priceValue))
                · o cliente economiza <strong class="text-success-ink">{{ $regular->subtract($priceValue)->format() }}</strong>
            @elseif ($priceValue && ! $regular->isZero())
                · <span class="text-warning-ink">o combo não está mais barato que os itens avulsos</span>
            @endif
        </p>
    </section>

    <section class="card card-body">
        <h2 class="section-title">Foto</h2>
        <div class="mt-3 flex flex-wrap items-center gap-4">
            @if ($image && $image->isPreviewable() && ! $errors->has('image'))
                <img src="{{ $image->temporaryUrl() }}" alt="" class="size-24 rounded-lg object-cover">
            @elseif ($hasImage)
                <img src="{{ route('menu.combos.image', ['combo' => $comboId, 'p' => 1]) }}" alt="" class="size-24 rounded-lg object-cover">
            @endif
            <input wire:model="image" type="file" data-photo="1600" accept="image/jpeg,image/png,image/webp" class="file-input">
        </div>
        <div wire:loading wire:target="image" class="hint">Enviando…</div>
        @error('image') <p class="field-error">{{ $message }}</p> @enderror
    </section>
</form>
