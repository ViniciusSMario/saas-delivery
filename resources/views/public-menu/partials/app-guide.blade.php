{{-- Folha com o passo a passo para pôr o cardápio na tela do celular ($store.device.guide). --}}
<div x-data @keydown.escape.window="$store.device.guide = false">
    <div x-cloak x-show="$store.device.guide" x-transition.opacity class="fixed inset-0 z-40 bg-ink/50" @click="$store.device.guide = false"></div>
    <section x-cloak x-show="$store.device.guide" role="dialog" aria-modal="true" aria-label="Como fazer"
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             class="fixed inset-x-0 bottom-0 z-50 mx-auto max-h-[92vh] max-w-xl overflow-y-auto rounded-t-3xl bg-white px-5 pt-5 pb-safe shadow-sheet">
        <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-black tracking-[-0.018em]" x-text="$store.device.needsBrowser ? 'Abra no navegador' : 'Cardápio na tela do celular'">Cardápio na tela do celular</h2>
                <p class="mt-1 text-sm text-muted" x-text="$store.device.needsBrowser ? 'Você abriu o cardápio dentro de outro aplicativo. Por ali, o celular não avisa do pedido.' : 'Abre direto pelo ícone, e o celular avisa quando o pedido andar.'"></p>
            </div>
            <button type="button" @click="$store.device.guide = false" class="btn-icon -mt-1 -mr-1 size-11 shrink-0" aria-label="Fechar"><x-icon name="x" class="size-5" /></button>
        </div>
        <div class="mt-5">
            @include('partials.install-steps', ['platform' => '$store.device.platform', 'after' => 'Abra pelo ícone novo, ligue os avisos e faça o pedido por lá.'])
        </div>
        <button type="button" @click="$store.device.guide = false" class="btn-primary mt-6 mb-2 w-full">Entendi</button>
    </section>
</div>
