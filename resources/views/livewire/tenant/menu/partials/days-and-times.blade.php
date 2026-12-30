{{-- Dias da semana e horário. $days, $from e $until são os nomes das propriedades do componente. --}}
<fieldset>
    <legend class="label">Dias <span class="font-normal text-muted">(nenhum marcado = todos)</span></legend>
    <div class="flex flex-wrap gap-2">
        @foreach ([1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 0 => 'Dom'] as $day => $label)
            <label class="flex h-10 cursor-pointer items-center rounded-xl border-[1.5px] border-line bg-white px-3.5 text-sm font-semibold has-checked:border-primary has-checked:bg-primary has-checked:text-on-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink">
                <input type="checkbox" wire:model="{{ $days }}" value="{{ $day }}" class="sr-only"> {{ $label }}
            </label>
        @endforeach
    </div>
    @error($days) <p class="field-error">{{ $message }}</p> @enderror
</fieldset>
<div>
    <p class="label">Horário <span class="font-normal text-muted">(em branco = o dia todo)</span></p>
    <div class="flex flex-wrap items-center gap-2">
        <input wire:model="{{ $from }}" type="time" class="input w-32 bg-white" aria-label="{{ $verb }} a partir das">
        <span class="text-sm text-muted">às</span>
        <input wire:model="{{ $until }}" type="time" class="input w-32 bg-white" aria-label="{{ $verb }} até as">
    </div>
    @error($from) <p class="field-error">{{ $message }}</p> @enderror
    @error($until) <p class="field-error">{{ $message }}</p> @enderror
</div>
