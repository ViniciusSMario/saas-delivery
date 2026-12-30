@props(['label', 'value', 'icon' => null, 'tone' => 'brand', 'hint' => null, 'trend' => null, 'href' => null, 'hero' => false])
@php
    $tones = [
        'brand' => 'bg-primary text-on-primary',
        'green' => 'bg-success-tint text-success-ink',
        'blue' => 'bg-info-tint text-info',
        'amber' => 'bg-primary-tint text-ink',
        'violet' => 'bg-surface text-ink',
        'red' => 'bg-accent-tint text-accent',
        'gray' => 'bg-surface text-muted',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
{{-- Cartão de indicador: rótulo, valor grande, ícone e variação opcional. "hero" é o número principal da tela: fundo escuro e valor amarelo. --}}
<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif {{ $attributes->class(['card-body flex items-start gap-4 rounded-2xl', 'card' => ! $hero, 'bg-night-1 text-white' => $hero, 'transition duration-150 hover:bg-surface' => $href]) }}>
    @if ($icon && ! $hero)
        <span class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $tones[$tone] ?? $tones['brand'] }}">
            <x-icon :name="$icon" class="size-5" />
        </span>
    @endif
    <div class="stat-body min-w-0 flex-1">
        <p @class(['stat-label', 'text-night-muted' => $hero])>{{ $label }}</p>
        <p @class(['stat-value', 'stat-hero' => $hero])>{{ $value }}</p>
        @if ($trend !== null)
            <p @class(['mt-0.5 text-xs font-bold', 'text-success-ink' => ! $hero && $trend >= 0, 'text-accent' => ! $hero && $trend < 0])>
                {{ $trend >= 0 ? '▲' : '▼' }} {{ abs($trend) }}% <span @class(['font-normal', $hero ? 'text-night-muted' : 'text-muted'])>{{ $hint }}</span>
            </p>
        @elseif ($hint)
            <p @class(['mt-0.5 text-xs', $hero ? 'text-night-muted' : 'text-muted'])>{{ $hint }}</p>
        @endif
        {{ $slot }}
    </div>
</{{ $tag }}>
