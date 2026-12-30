@props(['value', 'selected' => false, 'label', 'hint' => null])
{{-- Opção em cartão (radio). O wire:model vem nos atributos e vale para o campo. --}}
<label @class(['flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4', 'border-primary bg-primary-tint ring-1 ring-primary' => $selected, 'border-line' => ! $selected])>
    <input type="radio" value="{{ $value }}" {{ $attributes->merge(['class' => 'mt-1 size-4 shrink-0 accent-ink']) }}>
    <span>
        <span class="block text-sm font-semibold">{{ $label }}</span>
        @if ($hint)<span class="text-xs text-muted">{{ $hint }}</span>@endif
    </span>
</label>
