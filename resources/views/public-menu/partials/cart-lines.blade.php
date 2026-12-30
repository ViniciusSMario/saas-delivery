{{-- Itens da sacola no fechamento (site e mesa), com o que mudou no cardápio desde a escolha. --}}
<ul class="divide-y divide-line">
    <template x-for="(item, index) in $store.cart.items" :key="item.sig">
        <li class="flex gap-3 p-4">
            <div class="min-w-0 flex-1">
                <p class="font-semibold" x-text="item.name"></p>
                <p class="text-xs text-muted" x-show="item.addons.length" x-text="item.addons.map(a => a.name).join(', ')"></p>
                <p class="text-xs text-muted" x-show="item.notes" x-text="'Obs.: ' + item.notes"></p>
                <p class="mt-1 text-sm font-bold">
                    <span x-text="money($store.cart.lineTotal(item))"></span>
                    <span class="ml-1 font-medium text-warning-ink" x-show="$store.cart.changes[item.sig] !== undefined" x-text="'antes ' + money(($store.cart.changes[item.sig] ?? 0) * item.quantity)"></span>
                </p>
                <p class="mt-1 text-sm font-medium text-warning-ink" x-show="$store.cart.problems[item.sig]" x-text="$store.cart.problems[item.sig]"></p>
                <button type="button" class="btn-secondary btn-sm mt-2" x-show="$store.cart.problems[item.sig]" @click="$store.cart.setQuantity(index, 0)">Tirar item</button>
            </div>
            <div class="flex h-9 items-center self-center rounded-full border-[1.5px] border-line text-ink">
                <button type="button" class="flex size-9 items-center justify-center" @click="$store.cart.setQuantity(index, item.quantity - 1)" :aria-label="item.quantity === 1 ? 'Remover' : 'Diminuir'">
                    <x-icon name="trash" class="size-4" x-show="item.quantity === 1" />
                    <x-icon name="minus" class="size-4" stroke="2.4" x-show="item.quantity > 1" />
                </button>
                <span class="w-6 text-center text-sm font-bold text-ink" x-text="item.quantity"></span>
                <button type="button" class="flex size-9 items-center justify-center" @click="$store.cart.setQuantity(index, item.quantity + 1)" aria-label="Aumentar">
                    <x-icon name="plus" class="size-4" stroke="2.4" />
                </button>
            </div>
        </li>
    </template>
</ul>
