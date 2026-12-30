{{-- Preço promocional: campos do trait EditsPromoPrice. $bySize: produto com um preço por tamanho. --}}
<div class="space-y-3">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="promoOn" class="checkbox"> Preço promocional</label>
    @if ($promoOn)
        <div class="space-y-3 rounded-xl bg-surface p-4">
            @unless ($bySize)
                <div class="segmented max-w-md">
                    @foreach (['price' => 'Preço novo', 'percent' => 'Desconto em %'] as $value => $label)
                        <label @class(['segment cursor-pointer', 'segment-active' => $promoKind === $value])><input type="radio" wire:model.live="promoKind" value="{{ $value }}" class="sr-only"> {{ $label }}</label>
                    @endforeach
                </div>
            @endunless
            <div class="flex flex-wrap items-start gap-4">
                @if ($bySize || $promoKind === 'percent')
                    <div>
                        <label for="promoPercent" class="label">Desconto (%)</label>
                        <input wire:model="promoPercent" id="promoPercent" type="text" inputmode="numeric" class="input w-32 bg-white" placeholder="20">
                        @error('promoPercent') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @else
                    <div>
                        <label for="promoPrice" class="label">Por (R$)</label>
                        <input wire:model="promoPrice" id="promoPrice" type="text" inputmode="decimal" class="input w-32 bg-white" placeholder="29,90">
                        @error('promoPrice') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div>
                    <label for="promoUntil" class="label">Último dia <span class="font-normal text-muted">(em branco = sem prazo)</span></label>
                    <input wire:model="promoUntil" id="promoUntil" type="date" class="input w-44 bg-white">
                    @error('promoUntil') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            @include('livewire.tenant.menu.partials.days-and-times', ['days' => 'promoDays', 'from' => 'promoFrom', 'until' => 'promoTo', 'verb' => 'Promoção'])
            <p class="hint">{{ $bySize ? 'O desconto vale para todos os tamanhos. ' : '' }}O cliente vê o preço de antes riscado. Vale no cardápio, nas mesas e no PDV; terminou o prazo ou o horário, o preço normal volta sozinho.</p>
        </div>
    @endif
</div>
