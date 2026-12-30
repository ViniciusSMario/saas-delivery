{{-- Pix do pedido, até o restaurante confirmar. Espera: $order, $pix (PixAccount::charge) e $establishment. --}}
<section class="card border-primary" aria-labelledby="pix-title"
         x-data="{
             copied: '',
             async copy(what, text) {
                 this.copied = await copyText(text) ? what : 'failed';
                 clearTimeout(this.timer);
                 if (this.copied !== 'failed') this.timer = setTimeout(() => { this.copied = '' }, 4000);
             },
         }">
    <div class="space-y-4 p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
            <h2 id="pix-title" class="text-xl font-black tracking-[-0.018em]">Pague com Pix</h2>
            <p class="text-2xl font-black tabular-nums">{{ $pix['amount'] }}</p>
        </div>
        @if ($order->isPartlyPaid())
            <p class="text-sm text-muted">É só a diferença do pedido alterado: {{ $order->amountPaid()->format() }} já foram pagos.</p>
        @endif

        <div>
            <button type="button" class="btn-primary btn-lg w-full" @click="copy('code', @js($pix['code']))">
                <x-icon name="copy" class="size-5" x-show="copied !== 'code'" /><x-icon name="check" class="size-5" x-show="copied === 'code'" x-cloak />
                <span aria-live="polite" x-text="copied === 'code' ? 'Código copiado' : 'Copiar código Pix'">Copiar código Pix</span>
            </button>
            <p class="mt-2 text-sm text-muted">No app do seu banco, escolha <strong class="text-ink">Pix Copia e Cola</strong> e cole. O valor já vai preenchido.</p>
            <label x-show="copied === 'failed'" x-cloak class="mt-2 block text-sm font-medium text-warning-ink">Não deu para copiar sozinho. Toque no código, selecione tudo e copie:
                <textarea readonly rows="4" class="input mt-1 text-xs break-all" @focus="$el.select()">{{ $pix['code'] }}</textarea>
            </label>
        </div>

        <div class="flex items-center gap-4 border-t border-line pt-4">
            <div class="size-32 shrink-0 bg-white [&_svg]:size-full" role="img" aria-label="QR code do Pix deste pedido">{!! $pix['qr'] !!}</div>
            <div class="min-w-0 flex-1 space-y-2 text-sm">
                <p class="text-muted">Ou leia o QR code com outro celular.</p>
                <p><span class="block text-xs text-muted">Quem recebe</span><strong class="break-words">{{ $pix['holder'] }}</strong></p>
                <p><span class="block text-xs text-muted">Chave ({{ $pix['type'] }})</span><span class="font-semibold break-all">{{ $pix['key'] }}</span>
                    <button type="button" class="btn-link block" @click="copy('key', @js($pix['plain_key']))" x-text="copied === 'key' ? 'Chave copiada' : 'Copiar chave'">Copiar chave</button></p>
            </div>
        </div>

        <div class="border-t border-line pt-4">
            <a href="{{ $pix['proof_url'] }}" target="_blank" rel="noopener" class="btn-secondary btn-lg w-full"><x-icon name="message" class="size-5" /> Já paguei, enviar comprovante</a>
            <p class="mt-2 text-sm text-muted">Abre o WhatsApp de {{ $establishment->trade_name }}, <span class="whitespace-nowrap">{{ $pix['whatsapp'] }}</span>, com a mensagem pronta. Anexe o comprovante antes de enviar. Quando o restaurante confirmar, esta página avisa.</p>
        </div>
    </div>
</section>
