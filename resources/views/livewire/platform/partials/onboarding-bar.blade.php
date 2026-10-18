{{-- Progresso dos primeiros passos de um estabelecimento (tenant_activity). Espera: $activity (ou null). --}}
@if ($activity && $activity->onboarding_total)
    @php
        $percent = (int) round($activity->onboarding_done * 100 / $activity->onboarding_total);
    @endphp
    <span class="flex min-w-28 items-center gap-2" title="{{ $activity->onboarding_done }} de {{ $activity->onboarding_total }} etapas">
        <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-stone-200">
            <span @class(['block h-full rounded-full', 'bg-emerald-500' => $percent === 100, 'bg-brand-500' => $percent < 100]) style="width: {{ $percent }}%"></span>
        </span>
        <span class="text-xs font-medium whitespace-nowrap text-stone-600 tabular-nums">{{ $activity->onboarding_done }}/{{ $activity->onboarding_total }}</span>
    </span>
@else
    <span class="text-xs text-stone-400">—</span>
@endif
