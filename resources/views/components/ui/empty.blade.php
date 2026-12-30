@props(['icon' => 'info', 'title', 'text' => null])
{{-- Estado vazio: ícone, título, explicação e ações (o que fazer para sair do vazio). --}}
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <span class="flex size-14 items-center justify-center rounded-full bg-surface text-ink">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <p class="mt-4 text-lg font-extrabold tracking-[-0.015em] text-ink">{{ $title }}</p>
    @if ($text)<p class="mt-1 max-w-sm text-sm text-muted">{{ $text }}</p>@endif
    @if (trim($slot) !== '')<div class="mt-5 flex flex-wrap items-center justify-center gap-2">{{ $slot }}</div>@endif
</div>
