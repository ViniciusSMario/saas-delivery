{{-- Convite no topo do cardápio, conforme o aparelho (menu-app.js decide). Fechado, volta em 30 dias; fica sempre na aba Loja. --}}
<div x-cloak x-show="$store.device.mode" class="mt-3 flex items-start gap-3 rounded-2xl bg-white p-3 ring-1 ring-line" data-app-invite>
    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="bell" class="size-5" /></span>
    <div class="min-w-0 flex-1">
        <p class="text-sm leading-snug">
            <template x-if="$store.device.mode === 'ios'"><span><strong class="block">Quer que o iPhone avise do pedido?</strong> <span class="text-muted">Antes de pedir, coloque o cardápio na Tela de Início.</span></span></template>
            <template x-if="$store.device.mode === 'install'"><span><strong class="block">Cardápio na tela do celular</strong> <span class="text-muted">Abre direto, sem procurar o link.</span></span></template>
            <template x-if="$store.device.mode === 'browser'"><span><strong class="block">Abra no navegador</strong> <span class="text-muted">Dentro de outro aplicativo, o celular não avisa do pedido.</span></span></template>
            <template x-if="$store.device.mode === 'alerts'"><span><strong class="block">Ligue os avisos do pedido</strong> <span class="text-muted">O celular avisa quando for aceito e quando ficar pronto ou sair.</span></span></template>
            <span x-show="$store.device.error" x-text="$store.device.error" class="mt-1 block font-medium text-accent-deep" role="alert"></span>
        </p>
        <button type="button" x-show="$store.device.mode === 'alerts'" @click="$store.device.enableAlerts()" :disabled="$store.device.busy" class="btn-primary btn-sm mt-2.5">Ligar</button>
        <button type="button" x-show="$store.device.mode && $store.device.mode !== 'alerts'" @click="$store.device.install()" class="btn-primary btn-sm mt-2.5" x-text="$store.device.mode === 'install' ? 'Instalar' : 'Como fazer'">Como fazer</button>
    </div>
    <button type="button" @click="$store.device.dismiss()" class="btn-icon -mr-1 size-9 shrink-0" aria-label="Fechar convite"><x-icon name="x" class="size-5" /></button>
</div>
