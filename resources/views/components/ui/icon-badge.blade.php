@props(['icon', 'tone' => 'brand'])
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
@endphp
{{-- Ícone num círculo (mesmos tons do <x-ui.stat>). --}}
<span {{ $attributes->merge(['class' => 'flex size-11 shrink-0 items-center justify-center rounded-full '.($tones[$tone] ?? $tones['brand'])]) }}>
    <x-icon :name="$icon" class="size-5" />
</span>
