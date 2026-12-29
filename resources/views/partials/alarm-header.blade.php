{{-- Topo do cartão de aviso (painel, garçom e entregador), dentro de x-data="orderAlarm". Espera: $title. --}}
<header class="flex items-center gap-3 bg-primary px-4 py-3 text-on-primary">
    <span class="relative flex size-9 shrink-0 items-center justify-center rounded-full bg-white text-ink">
        <span x-show="! silenced" class="absolute inset-0 animate-ping rounded-full bg-white/60"></span>
        <x-icon name="bell" class="size-5" stroke="2.2" />
    </span>
    <p class="min-w-0 flex-1 leading-tight font-bold">{{ $title }}</p>
    <button type="button" @click="toggleSound()" class="shrink-0 rounded-full p-1.5 hover:bg-primary-press"
            :aria-label="sound ? 'Desligar o som neste aparelho' : 'Ligar o som neste aparelho'" :title="sound ? 'Som ligado' : 'Som desligado'">
        <span x-show="sound"><x-icon name="volume" class="size-5" /></span>
        <span x-show="! sound" x-cloak><x-icon name="volume-off" class="size-5" /></span>
    </button>
</header>

<button type="button" x-show="sound && blocked" x-cloak @click="unlockSound()"
        class="flex w-full items-center gap-2 bg-primary-tint px-4 py-2 text-left text-xs font-semibold text-ink">
    <x-icon name="alert" class="size-4 shrink-0" /> O navegador bloqueou o som. Toque aqui para ligar.
</button>
