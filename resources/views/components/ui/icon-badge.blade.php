@props(['icon', 'tone' => 'brand'])
@php
    $tones = [
        'brand' => 'bg-brand-50 text-brand-600',
        'green' => 'bg-emerald-50 text-emerald-600',
        'blue' => 'bg-sky-50 text-sky-600',
        'amber' => 'bg-amber-50 text-amber-600',
        'violet' => 'bg-violet-50 text-violet-600',
        'red' => 'bg-red-50 text-red-600',
        'gray' => 'bg-stone-100 text-stone-500',
    ];
@endphp
{{-- Ícone num quadrado colorido (mesmos tons do <x-ui.stat>). --}}
<span {{ $attributes->merge(['class' => 'flex size-11 shrink-0 items-center justify-center rounded-xl '.($tones[$tone] ?? $tones['brand'])]) }}>
    <x-icon :name="$icon" class="size-5" />
</span>
