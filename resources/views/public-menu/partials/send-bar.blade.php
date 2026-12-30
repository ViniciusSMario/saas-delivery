{{-- Barra fixa de envio do pedido (site e mesa). $label: texto; $total e $disabled: expressões Alpine. --}}
<div class="fixed inset-x-0 bottom-0 z-30 mx-auto max-w-xl border-t border-line bg-white px-4 pt-3 shadow-sheet" style="padding-bottom: max(env(safe-area-inset-bottom), 0.75rem)">
    {{-- data-busy="off": quem trava o envio é a tela que cobre tudo (send-splash). --}}
    <button type="submit" class="btn-primary btn-lg w-full justify-between" data-busy="off" :disabled="{{ $disabled }}">
        <span>{{ $label }}</span>
        <span x-text="money({{ $total }})"></span>
    </button>
</div>
