<form wire:submit="save" data-guard class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('menu.products.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-ink" wire:navigate><x-icon name="chevron-left" class="size-4" /> Produtos</a>
            <h1 class="page-title mt-1">{{ $productId ? 'Editar produto' : 'Novo produto' }}</h1>
        </div>
        <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar</button>
    </div>

    <section class="card card-body grid gap-4 sm:grid-cols-6">
        <div class="sm:col-span-4">
            <label for="name" class="label">Nome</label>
            <input wire:model="name" id="name" type="text" class="input" placeholder="Ex.: Pizza Calabresa" required>
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="sm:col-span-2">
            <label for="code" class="label">Código (PDV)</label>
            <input wire:model="code" id="code" type="text" class="input font-mono">
            @error('code') <p class="field-error">{{ $message }}</p> @enderror
            @if ($nextCode)
                <button type="button" wire:click="suggestCode" data-changes-form class="mt-1.5 text-xs font-semibold text-ink underline underline-offset-2 hover:no-underline">Usar o próximo livre: {{ $nextCode }}</button>
            @elseif ($codeIsSuggested)
                <p class="hint">Próximo código livre. Pode trocar.</p>
            @endif
        </div>
        <div class="sm:col-span-3">
            <label for="category_id" class="label">Categoria</label>
            <select wire:model.live="category_id" id="category_id" class="input">
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="sm:col-span-3">
            @if ($sizes->isEmpty() || ! $bySize)
                <label for="price" class="label">Preço (R$)</label>
                <input wire:model="price" id="price" type="text" inputmode="decimal" class="input" placeholder="39,90" required>
                @error('price') <p class="field-error">{{ $message }}</p> @enderror
            @endif
            @if ($sizes->isNotEmpty())
                <label @class(['flex items-center gap-2 text-sm', 'mt-2' => ! $bySize, 'sm:mt-8' => $bySize])><input type="checkbox" wire:model.live="bySize" class="checkbox"> Vender por tamanho</label>
            @endif
        </div>
        @if ($sizes->isNotEmpty() && $bySize)
            <fieldset class="sm:col-span-6">
                <legend class="label">Preço em cada tamanho (R$)</legend>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($sizes as $size)
                        <div wire:key="size-{{ $size->id }}">
                            <label for="size-{{ $size->id }}" class="text-sm text-muted">{{ $size->name }}{{ $size->is_active ? '' : ' (fora de venda)' }}</label>
                            <input wire:model="sizePrices.{{ $size->id }}" id="size-{{ $size->id }}" type="text" inputmode="decimal" class="input" placeholder="59,90">
                            @error("sizePrices.{$size->id}") <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                @error('bySize') <p class="field-error">{{ $message }}</p> @enderror
                <p class="hint">Em branco: não é vendido naquele tamanho. Os tamanhos são os mesmos para a categoria toda; mude em <a href="{{ route('menu.categories.sizes', $category_id) }}" class="btn-link text-xs" wire:navigate>Tamanhos e sabores</a>.</p>
            </fieldset>
        @endif
        <div class="sm:col-span-6">
            <label for="description" class="label">Descrição</label>
            <textarea wire:model="description" id="description" rows="3" class="input" placeholder="Ingredientes, tamanho, serve quantas pessoas..."></textarea>
            @error('description') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-wrap gap-6 sm:col-span-6">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="checkbox"> Ativo (aparece no cardápio)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_available" class="checkbox"> Disponível (desmarque se esgotar)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_featured" class="checkbox"> Destaque</label>
        </div>
        <div class="sm:col-span-6">@include('livewire.tenant.menu.partials.promo-price', ['bySize' => $bySize && $sizes->isNotEmpty()])</div>
        <div class="sm:col-span-6">@include('livewire.tenant.menu.partials.menu-hours')</div>
    </section>

    <section class="card card-body">
        <h2 class="section-title">Fotos</h2>
        <p class="hint">Até {{ $maxImages }} fotos (JPG, PNG ou WebP). Pode mandar direto do celular: nós reduzimos o tamanho. A primeira é a capa.</p>

        <div class="mt-4 flex flex-wrap gap-3">
            @foreach ($images as $image)
                <div wire:key="img-{{ $image->id }}" class="relative w-28">
                    <img src="{{ route('menu.images.show', ['image' => $image, 'p' => 1]) }}" alt="" class="aspect-square w-full rounded-lg border border-line object-cover">
                    <div class="mt-1 flex justify-between text-xs">
                        @if ($loop->first)
                            <span class="font-medium text-accent">Capa</span>
                        @else
                            <button type="button" wire:click="makeCover({{ $image->id }})" class="btn-link text-xs whitespace-nowrap">Virar capa</button>
                        @endif
                        <button type="button" wire:click="removeImage({{ $image->id }})" wire:confirm="Remover esta foto?" class="text-accent-deep hover:underline">Remover</button>
                    </div>
                </div>
            @endforeach

            @foreach ($newImages as $index => $file)
                <div wire:key="new-{{ $index }}" class="w-28">
                    @if ($file->isPreviewable() && ! $errors->has('newImages.'.$index))
                        <img src="{{ $file->temporaryUrl() }}" alt="" class="aspect-square w-full rounded-lg border-[1.5px] border-dashed border-primary object-cover">
                    @else
                        <div class="flex aspect-square w-full items-center justify-center rounded-lg border-[1.5px] border-dashed border-accent text-xs text-accent-deep">inválida</div>
                    @endif
                    <button type="button" wire:click="removeNewImage({{ $index }})" class="mt-1 text-xs text-accent-deep hover:underline">Remover</button>
                </div>
            @endforeach
        </div>

        @if ($images->count() + count($newImages) < $maxImages)
            <input wire:model="newImages" type="file" data-photo="1600" multiple accept="image/jpeg,image/png,image/webp" class="mt-4 file-input">
        @endif
        <div wire:loading wire:target="newImages" class="hint">Enviando…</div>
        @error('newImages') <p class="field-error">{{ $message }}</p> @enderror
        @error('newImages.*') <p class="field-error">{{ $message }}</p> @enderror
    </section>

    <section class="card card-body">
        <h2 class="section-title">Adicionais e opções</h2>
        <p class="hint">Grupos como "Escolha a borda" ou "Adicionais". Crie e edite os grupos em <a href="{{ route('menu.addon-groups.index') }}" class="btn-link text-xs" wire:navigate>Adicionais</a>.</p>

        @if ($selectedGroups->isNotEmpty())
            <ul class="mt-4 divide-y divide-line rounded-lg border border-line">
                @foreach ($selectedGroups as $group)
                    <li wire:key="sel-{{ $group->id }}" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                        <span>
                            <span class="font-medium">{{ $group->name }}</span>
                            <span class="text-xs text-muted">· {{ $group->rule() }} · {{ $group->addons_count }} opções{{ $group->is_active ? '' : ' · inativo' }}</span>
                        </span>
                        <span class="flex gap-1 whitespace-nowrap">
                            <button type="button" wire:click="moveAddonGroup({{ $group->id }}, -1)" class="btn-icon size-9" @disabled($loop->first) aria-label="Subir"><x-icon name="chevron-down" class="size-4 rotate-180" /></button>
                            <button type="button" wire:click="moveAddonGroup({{ $group->id }}, 1)" class="btn-icon size-9" @disabled($loop->last) aria-label="Descer"><x-icon name="chevron-down" class="size-4" /></button>
                            <button type="button" wire:click="$set('addonGroupIds', {{ json_encode(array_values(array_diff($addonGroupIds, [$group->id]))) }})" class="btn-secondary px-2 py-1 text-accent-deep">Tirar</button>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($availableGroups->isNotEmpty())
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($availableGroups as $group)
                    <button type="button" wire:key="av-{{ $group->id }}" wire:click="$set('addonGroupIds', {{ json_encode([...$addonGroupIds, $group->id]) }})"
                            class="rounded-full border border-dashed border-faint px-3 py-1 text-sm hover:border-primary hover:text-accent">+ {{ $group->name }}</button>
                @endforeach
            </div>
        @elseif ($selectedGroups->isEmpty())
            <p class="mt-4 text-sm text-muted">Nenhum grupo de adicionais criado ainda.</p>
        @endif
        @error('addonGroupIds') <p class="field-error">{{ $message }}</p> @enderror
    </section>

    <div class="flex justify-end">
        <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar</button>
    </div>
</form>
