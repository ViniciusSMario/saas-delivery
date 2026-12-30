<form wire:submit="save" data-guard class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('menu.categories') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-ink" wire:navigate><x-icon name="chevron-left" class="size-4" /> Categorias</a>
            <h1 class="page-title mt-1">{{ $category->name }}: tamanhos e sabores</h1>
            <p class="mt-1 text-sm text-muted">Cada produto da categoria é um sabor. O cliente escolhe o tamanho e, se você deixar, divide em mais de um sabor.</p>
        </div>
        <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar</button>
    </div>

    <section class="card card-body">
        <h2 class="section-title">Tamanhos</h2>
        <p class="hint">Ex.: Broto, Média, Grande. Sem tamanhos, cada produto tem um preço só.</p>
        @error('sizes') <p class="field-error">{{ $message }}</p> @enderror

        <div class="mt-4 space-y-3">
            @foreach ($sizes as $key => $size)
                <div wire:key="size-{{ $key }}" class="grid grid-cols-2 items-end gap-3 rounded-xl border border-line p-3 sm:flex sm:flex-wrap">
                    <div class="col-span-2 sm:min-w-44 sm:flex-1">
                        <label for="size-name-{{ $key }}" class="label">Nome</label>
                        <input wire:model.blur="sizes.{{ $key }}.name" id="size-name-{{ $key }}" type="text" maxlength="40" class="input" placeholder="Ex.: Grande">
                    </div>
                    <div class="sm:w-44">
                        <label for="size-flavors-{{ $key }}" class="label">Sabores</label>
                        <select wire:model.live="sizes.{{ $key }}.max_flavors" id="size-flavors-{{ $key }}" class="input">
                            @foreach ($flavorOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($usesStock)
                        <div class="sm:w-36">
                            <label for="size-stock-{{ $key }}" class="label">Gasto da ficha (%)</label>
                            <input wire:model="sizes.{{ $key }}.stock_percent" id="size-stock-{{ $key }}" type="number" min="1" max="1000" class="input">
                        </div>
                    @endif
                    <label class="flex h-11 items-center gap-2 text-sm"><input type="checkbox" wire:model="sizes.{{ $key }}.is_active" class="checkbox"> À venda</label>
                    <div class="flex items-center justify-end gap-1">
                        <button type="button" wire:click="moveSize('{{ $key }}', -1)" class="btn-icon size-9" @disabled($loop->first) aria-label="Subir {{ $size['name'] }}"><x-icon name="chevron-down" class="size-4 rotate-180" /></button>
                        <button type="button" wire:click="moveSize('{{ $key }}', 1)" class="btn-icon size-9" @disabled($loop->last) aria-label="Descer {{ $size['name'] }}"><x-icon name="chevron-down" class="size-4" /></button>
                        <button type="button" wire:click="removeSize('{{ $key }}')" class="btn-icon btn-ghost size-9 text-accent hover:bg-accent-tint hover:text-accent-deep" aria-label="Tirar {{ $size['name'] ?: 'tamanho' }}"><x-icon name="trash" class="size-4" /></button>
                    </div>
                    @foreach (['name', 'max_flavors', 'stock_percent'] as $field)
                        @error("sizes.{$key}.{$field}") <p class="field-error col-span-2 sm:basis-full">{{ $message }}</p> @enderror
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($suggestions as $name)
                <button type="button" wire:key="sug-{{ $name }}" wire:click="addSize('{{ $name }}')" class="btn-secondary">+ {{ $name }}</button>
            @endforeach
            <button type="button" wire:click="addSize" class="btn-secondary">+ {{ $suggestions ? 'Outro tamanho' : 'Adicionar tamanho' }}</button>
        </div>
        @if ($usesStock && $sizes)
            <p class="hint">Gasto da ficha: quanto este tamanho consome da ficha técnica do produto. Se a ficha é a da grande, a broto pode ser 40%.</p>
        @endif
    </section>

    <section class="card card-body space-y-4">
        <h2 class="section-title">Dividir em sabores</h2>
        @if ($sizes === [])
            <div class="sm:max-w-xs">
                <label for="maxFlavors" class="label">Quantos sabores cabem em um item</label>
                <select wire:model.live="maxFlavors" id="maxFlavors" class="input">
                    @foreach ($flavorOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('maxFlavors') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        @elseif (! $divides)
            <p class="text-sm text-muted">Para vender meio a meio, escolha 2 sabores ou mais em um dos tamanhos acima.</p>
        @endif

        @if ($divides)
            <fieldset>
                <legend class="label">Se os sabores têm preços diferentes, cobrar</legend>
                <div class="mt-1 grid gap-2 sm:grid-cols-2">
                    @foreach ($rules as $option)
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 text-sm">
                            <input type="radio" wire:model="rule" value="{{ $option->value }}" class="mt-0.5 size-4 shrink-0 accent-ink">
                            <span>
                                <span class="font-semibold text-ink">{{ $option->label() }}</span>
                                <span class="block text-muted">Metade de R$ 50,00 e metade de R$ 60,00 sai por {{ \App\Support\Money::cents($option->price([5000, 6000]))->format() }}.</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <p class="alert-warning mt-3" x-data x-show="$wire.rule === 'highest'" @if ($rule !== 'highest') x-cloak @endif>Procons de várias cidades consideram abusivo cobrar pelo sabor mais caro e pedem a média. Confira a regra da sua cidade antes de usar esta opção.</p>
                <p class="hint">A regra aparece para o cliente na hora de escolher os sabores. Os adicionais (borda, por exemplo) são os do primeiro sabor.</p>
            </fieldset>
        @endif
    </section>

    @if ($sizes)
        <section class="card">
            <div class="card-body pb-0">
                <h2 class="section-title">Preço de cada produto</h2>
                <p class="hint">Em branco: não é vendido naquele tamanho. A linha toda em branco: continua com o preço único.</p>
            </div>
            @if ($products->isEmpty())
                <p class="card-body text-sm text-muted">Nenhum produto nesta categoria ainda. Salve os tamanhos e depois cadastre os sabores em Produtos.</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Produto</th>
                                @foreach ($sizes as $key => $size)
                                    <th wire:key="head-{{ $key }}" class="text-right">{{ $size['name'] ?: 'Sem nome' }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($products as $product)
                                <tr wire:key="price-{{ $product->id }}">
                                    <td class="min-w-36">
                                        <p class="font-medium text-ink">{{ $product->name }}</p>
                                        @unless ($product->isSized())<p class="text-xs text-muted">hoje {{ $product->price_cents->format() }}</p>@endunless
                                    </td>
                                    @foreach ($sizes as $key => $size)
                                        <td wire:key="price-{{ $product->id }}-{{ $key }}" class="text-right">
                                            <input wire:model="prices.{{ $product->id }}.{{ $key }}" type="text" inputmode="decimal" placeholder="0,00"
                                                   class="input ml-auto w-24 text-right tabular-nums" aria-label="{{ $product->name }}, {{ $size['name'] ?: 'tamanho sem nome' }} (R$)">
                                            @error("prices.{$product->id}.{$key}") <p class="field-error">{{ $message }}</p> @enderror
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    <div class="flex justify-end">
        <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar</button>
    </div>
</form>
