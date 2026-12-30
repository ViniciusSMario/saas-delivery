{{-- Campos da chave Pix (App\Livewire\Tenant\Concerns\EditsPixKey). Espera: $pixTypes e $pixType. --}}
<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label for="pix_key_type" class="label">Tipo da chave</label>
        <select wire:model.live="pix_key_type" id="pix_key_type" class="input">
            @foreach ($pixTypes as $type)
                <option value="{{ $type->value }}">{{ $type->label() }}</option>
            @endforeach
        </select>
        @error('pix_key_type') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="pix_key" class="label">Chave Pix</label>
        <input wire:model="pix_key" id="pix_key" type="text" maxlength="100" class="input" placeholder="{{ $pixType->example() }}" autocomplete="off" autocapitalize="none" spellcheck="false">
        @error('pix_key') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="pix_holder" class="label">Nome do titular</label>
        <input wire:model="pix_holder" id="pix_holder" type="text" maxlength="60" class="input" placeholder="Como aparece no app do banco" autocomplete="off">
        @error('pix_holder') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="pix_whatsapp" class="label">WhatsApp que recebe os comprovantes</label>
        <input wire:model="pix_whatsapp" id="pix_whatsapp" type="tel" maxlength="20" class="input" placeholder="(11) 98888-7777" autocomplete="off">
        @error('pix_whatsapp') <p class="field-error">{{ $message }}</p> @enderror
    </div>
</div>
@if (in_array($pixType->value, ['cpf', 'phone', 'email'], true))
    <p class="hint -mt-2">O cliente vê esta chave. Se não quiser mostrar {{ ['cpf' => 'seu CPF', 'phone' => 'seu celular', 'email' => 'seu e-mail'][$pixType->value] }}, crie uma chave aleatória no app do banco e use aqui.</p>
@endif
