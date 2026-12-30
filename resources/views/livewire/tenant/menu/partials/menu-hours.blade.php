{{-- "Vender só em alguns dias ou horários": campos do trait EditsMenuHours. --}}
<div class="space-y-3">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="limitHours" class="checkbox"> Vender só em alguns dias ou horários</label>
    @if ($limitHours)
        <div class="space-y-3 rounded-xl bg-surface p-4">
            @include('livewire.tenant.menu.partials.days-and-times', ['days' => 'hoursDays', 'from' => 'hoursFrom', 'until' => 'hoursUntil', 'verb' => 'Vender'])
            <p class="hint">Fora desse horário o cliente vê no cardápio quando pode pedir. No PDV e nas mesas, a equipe continua vendendo a qualquer hora.</p>
        </div>
    @endif
</div>
