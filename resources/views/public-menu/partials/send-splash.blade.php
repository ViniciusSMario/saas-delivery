{{--
    Tela de envio do pedido (site e mesa): abre no toque, trava tudo atrás e mostra se deu certo ou qual foi
    o problema. O estado fica em $store.cart.send. $sending, $done, $doneText, $follow, $back e $kept: textos.
--}}
<div x-data>
    <template x-if="$store.cart.send.state">
        <div class="send-splash" :data-state="$store.cart.send.state" role="alertdialog" aria-modal="true" aria-labelledby="splash-title" aria-describedby="splash-text">
            <svg class="splash-mark" viewBox="0 0 120 120" aria-hidden="true">
                <circle class="splash-wave" cx="60" cy="60" r="50" />
                <circle class="splash-ring" cx="60" cy="60" r="50" pathLength="100" />
                <path class="splash-check" d="M39 62l14 14 28-31" pathLength="100" />
                <path class="splash-cross" d="M45 45l30 30M75 45l-30 30" pathLength="100" />
            </svg>
            <div aria-live="assertive" class="max-w-sm">
                <p id="splash-title" class="text-2xl font-extrabold text-balance"
                   x-text="{ sending: @js($sending), done: $store.cart.send.repeated ? 'Este pedido já tinha chegado' : @js($done), failed: $store.cart.send.title }[$store.cart.send.state]"></p>
                <div id="splash-text" class="mt-2 space-y-2 text-base text-pretty">
                    <template x-if="$store.cart.send.state === 'done'">
                        <p><strong x-text="'Pedido #' + $store.cart.send.number"></strong> · <span x-text="$store.cart.send.repeated ? 'não criamos outro.' : ($store.cart.send.pix ? 'agora é só pagar o Pix.' : @js($doneText))"></span></p>
                    </template>
                    <template x-for="message in $store.cart.send.messages" :key="message"><p x-text="message"></p></template>
                    <template x-if="$store.cart.send.state === 'failed'"><p class="text-sm">{{ $kept }}</p></template>
                </div>
            </div>
            <template x-if="$store.cart.send.state === 'done'">
                <a :href="$store.cart.send.url" class="btn-secondary" data-focus x-text="$store.cart.send.pix ? 'Pagar com Pix' : @js($follow)"></a>
            </template>
            <template x-if="$store.cart.send.state === 'failed'">
                <div class="flex w-full max-w-sm flex-col gap-2">
                    <button type="button" class="btn-primary btn-lg w-full" data-focus x-show="$store.cart.send.retry" :hidden="! $store.cart.send.retry" @click="$store.cart.retry()">Tentar de novo</button>
                    <button type="button" class="btn-lg w-full" data-focus :class="$store.cart.send.retry ? 'btn-secondary' : 'btn-primary'" @click="$store.cart.dismiss()"
                            x-text="$store.cart.send.reload ? 'Atualizar a página' : @js($back)"></button>
                </div>
            </template>
        </div>
    </template>
</div>
