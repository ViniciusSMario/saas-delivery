{{-- Botão "+" do cartão de produto; mostra a quantidade quando o item já está no carrinho. Espera: $qty. --}}
@if ($qty)
    <span class="flex h-8 min-w-8 items-center justify-center rounded-full bg-primary px-2 text-sm font-extrabold text-on-primary">{{ $qty }}</span>
@else
    <span class="flex size-8 items-center justify-center rounded-full bg-surface text-ink transition duration-150 group-hover:bg-primary"><x-icon name="plus" class="size-4" stroke="2.4" /></span>
@endif
