{{-- Resultados da busca do cardápio (dentro do Alpine menuApp): combos e produtos que batem com o termo. --}}
<div class="space-y-3">
    <p class="text-sm text-muted" x-show="results.length || comboResults.length"
       x-text="(results.length + comboResults.length) + ((results.length + comboResults.length) === 1 ? ' resultado' : ' resultados') + ' para “' + term.trim() + '”'"></p>
    <template x-for="combo in comboResults" :key="'c' + combo.id">
        <div class="card flex items-center gap-3 p-3">
            <template x-if="combo.image"><img :src="combo.image" alt="" loading="lazy" class="size-20 rounded-2xl object-cover"></template>
            <div class="min-w-0 flex-1">
                <p class="font-semibold" x-text="combo.name"></p>
                <p class="truncate text-xs text-muted" x-text="combo.items"></p>
                <p class="mt-1 text-sm font-bold" x-text="money(combo.price)"></p>
                <p class="text-xs font-semibold text-muted" x-show="combo.when" x-text="'Só ' + combo.when"></p>
            </div>
            <button type="button" x-show="ordering && ! combo.when" class="btn-icon btn-primary" aria-label="Adicionar combo"
                    @click="$store.cart.add({ type: 'combo', id: combo.id, name: combo.name, unit: combo.price, addons: [], quantity: 1, notes: '' })">
                <x-icon name="plus" class="size-5" />
            </button>
        </div>
    </template>
    <template x-for="product in results" :key="product.id">
        <button type="button" @click="$dispatch('open-product', product.id)" class="card flex w-full items-center gap-3 p-3 text-left active:scale-[0.99]">
            <template x-if="product.thumb"><img :src="product.thumb" alt="" loading="lazy" class="size-20 rounded-2xl object-cover" :class="! product.available && 'grayscale'"></template>
            <template x-if="! product.thumb">
                <span class="flex size-20 items-center justify-center rounded-2xl bg-surface text-muted"><x-icon name="utensils" class="size-6" /></span>
            </template>
            <span class="min-w-0 flex-1">
                <span class="block truncate font-semibold" x-text="product.name"></span>
                <span class="block text-xs text-muted" x-text="product.category"></span>
                <span class="mt-1 flex flex-wrap items-center gap-2 text-sm font-bold">
                    <span><span class="font-normal text-muted" x-show="product.sizes.length">A partir de </span><s class="mr-1 font-normal text-muted" x-show="product.was" x-text="money(product.was || 0)"></s><span x-text="money(product.price)"></span></span>
                    <span class="badge-green" x-show="product.promo" x-text="'−' + product.promo + '%'"></span>
                    <span class="badge-gray" x-show="! product.available && ! product.when">Esgotado</span>
                    <span class="text-xs font-semibold text-muted" x-show="product.when" x-text="'Só ' + product.when"></span>
                    <span class="badge-brand" x-show="$store.cart.qty(product.id)" x-text="$store.cart.qty(product.id) + ' {{ $table ? 'no pedido' : 'na sacola' }}'"></span>
                </span>
            </span>
            <x-icon name="chevron-right" class="size-5 text-faint" />
        </button>
    </template>
    <div class="card" x-show="! results.length && ! comboResults.length">
        <x-ui.empty icon="search" title="Nada encontrado" text="Tente outro nome ou veja as categorias do cardápio." />
    </div>
</div>
