{{-- Faixa "sem internet": some sozinha quando a conexão volta. Slot: o que a pessoa precisa saber. --}}
<div x-data="{ off: false }" x-init="off = navigator.onLine === false" @offline.window="off = true" @online.window="off = false"
     x-show="off" x-cloak role="status" {{ $attributes->class('fixed inset-x-0 top-0 z-[90] flex items-center justify-center gap-2 bg-ink px-4 py-2 text-center text-xs font-bold text-white print:hidden') }}
     style="padding-top: max(env(safe-area-inset-top), 0.5rem)">
    <x-icon name="alert" class="size-4 shrink-0 text-primary" /> <span>{{ $slot }}</span>
</div>
