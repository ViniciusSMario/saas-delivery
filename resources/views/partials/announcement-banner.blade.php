{{-- Faixa de um aviso da plataforma. Espera: $announcement (ou objeto com title, body, tone, link_url, link_label) e $dismiss (ação Livewire ou null). --}}
@php
    $toneClass = [
        'info' => 'border-sky-200 bg-sky-50 text-sky-950',
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-950',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-950',
    ][$announcement->tone] ?? 'border-sky-200 bg-sky-50 text-sky-950';
    $toneIcon = ['info' => 'info', 'success' => 'star', 'warning' => 'alert'][$announcement->tone] ?? 'info';
@endphp
<div class="flex flex-wrap items-start gap-3 rounded-2xl border px-4 py-3 text-sm {{ $toneClass }}">
    <x-icon :name="$toneIcon" class="mt-0.5 size-5 shrink-0" />
    <div class="min-w-0 flex-1">
        <p class="font-semibold">{{ $announcement->title }}</p>
        @if (filled($announcement->body))
            <p class="mt-0.5 whitespace-pre-line opacity-90">{{ $announcement->body }}</p>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-2">
        @if (filled($announcement->link_url))
            <a href="{{ $announcement->link_url }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">{{ $announcement->link_label ?: 'Saiba mais' }}</a>
        @endif
        @if ($dismiss)
            <button type="button" wire:click="{{ $dismiss }}" class="btn-ghost btn-sm">Entendi</button>
        @endif
    </div>
</div>
