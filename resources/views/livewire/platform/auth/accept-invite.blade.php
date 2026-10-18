<div>
    <h2 class="section-title text-lg">Bem-vindo, {{ $member->name }}</h2>
    <p class="mt-1 text-sm text-stone-500">Escolha a senha do admin ({{ $member->email }}). No primeiro acesso, vamos pedir para configurar o autenticador.</p>

    <form wire:submit="save" class="mt-6 space-y-4">
        <div>
            <label for="password" class="label">Senha nova</label>
            <input wire:model="password" id="password" type="password" class="input" autocomplete="new-password" required>
            <p class="hint">Pelo menos 12 caracteres.</p>
            @error('password') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password_confirmation" class="label">Repita a senha</label>
            <input wire:model="password_confirmation" id="password_confirmation" type="password" class="input" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn-primary w-full">Salvar senha</button>
    </form>
</div>
