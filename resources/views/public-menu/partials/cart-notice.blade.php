{{-- O que o servidor achou diferente ao conferir a sacola ($store.cart.check). --}}
@php($told = $errors->has('lines')) {{-- o pedido voltou e o motivo já está no aviso de cima --}}
<div class="alert-warning" role="status" x-data x-show="{{ $told ? '' : '$store.cart.changed || ' }}$store.cart.blocked" x-cloak>
    <x-icon name="info" class="mt-0.5 size-4" />
    <div class="space-y-1">
        @unless ($told)
            <p x-show="$store.cart.changed">O preço mudou desde que você escolheu. Confira o novo total antes de enviar.</p>
        @endunless
        <p x-show="$store.cart.blocked">{{ ($scheduling ?? false) ? 'Tem item que não sai nesse horário. Marque outra hora ou tire o item.' : 'Tem item que não dá para pedir agora. Tire o item para enviar o pedido.' }}</p>
    </div>
</div>
