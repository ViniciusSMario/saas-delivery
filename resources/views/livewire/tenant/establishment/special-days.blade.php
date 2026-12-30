<section class="card card-body" id="datas-especiais">
    <h2 class="section-title">Feriados e folgas</h2>
    <p class="hint">Dias em que você fecha ou abre em outro horário. O cardápio avisa o cliente e para de receber pedidos sozinho.</p>

    @if ($periods->isNotEmpty())
        <ul class="mt-4 divide-y divide-line rounded-xl border border-line text-sm">
            @foreach ($periods as $period)
                <li wire:key="period-{{ $period['from']->toDateString() }}" class="flex items-center gap-3 px-4 py-2.5">
                    <span class="min-w-0 flex-1">
                        <span class="font-semibold">{{ $period['label'] }}</span>
                        @if ($period['note'])<span class="block text-muted">{{ $period['note'] }}</span>@endif
                    </span>
                    <span @class(['shrink-0', 'badge-gray' => $period['hours'] === 'Fechado', 'badge-green' => $period['hours'] !== 'Fechado'])>{{ $period['hours'] }}</span>
                    <button type="button" wire:click="remove('{{ $period['from']->toDateString() }}', '{{ $period['to']->toDateString() }}')"
                            wire:confirm="Remover {{ $period['label'] }}? Volta a valer o horário da semana." class="shrink-0 text-xs text-accent-deep hover:underline">Remover</button>
                </li>
            @endforeach
        </ul>
    @endif

    <form wire:submit="add" class="mt-4 space-y-4" novalidate>
        <div class="grid gap-4 sm:grid-cols-4">
            <div>
                <label for="special-date" class="label">Dia</label>
                <input wire:model="date" id="special-date" type="date" min="{{ $min }}" class="input">
                @error('date') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="special-until" class="label">Até <span class="font-normal text-muted">(se for mais de um)</span></label>
                <input wire:model="until" id="special-until" type="date" min="{{ $min }}" class="input">
                @error('until') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="special-note" class="label">Motivo <span class="font-normal text-muted">(o cliente vê)</span></label>
                <input wire:model="note" id="special-note" type="text" maxlength="60" class="input" placeholder="Natal, férias, evento fechado">
                @error('note') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="flex flex-wrap items-start gap-3">
            <div class="segmented">
                @foreach (['closed' => 'Fechado', 'hours' => 'Outro horário'] as $value => $label)
                    <label @class(['segment cursor-pointer', 'segment-active' => $kind === $value])>
                        <input type="radio" wire:model.live="kind" value="{{ $value }}" class="sr-only"> {{ $label }}
                    </label>
                @endforeach
            </div>
            @if ($kind === 'hours')
                <div class="flex flex-wrap items-center gap-2">
                    <input wire:model="opensAt" type="time" class="input w-32" aria-label="Abre às">
                    <span class="text-sm text-muted">às</span>
                    <input wire:model="closesAt" type="time" class="input w-32" aria-label="Fecha às">
                    @error('opensAt') <p class="field-error w-full">{{ $message }}</p> @enderror
                    @error('closesAt') <p class="field-error w-full">{{ $message }}</p> @enderror
                </div>
            @endif
            <button type="submit" class="btn-secondary sm:ml-auto"><x-icon name="plus" class="size-4" /> Adicionar data</button>
        </div>
    </form>
</section>
