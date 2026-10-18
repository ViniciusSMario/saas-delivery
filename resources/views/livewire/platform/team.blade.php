@php
    $tz = 'America/Sao_Paulo';
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Equipe" subtitle="Quem entra no admin da plataforma. Todo mundo usa senha e autenticador (2FA).">
        @unless ($inviting)
            <button type="button" wire:click="$set('inviting', true)" class="btn-primary"><x-icon name="plus" class="size-4" /> Convidar</button>
        @endunless
    </x-ui.page-header>

    @error('team') <div class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> {{ $message }}</div> @enderror

    @if ($inviting)
        <form wire:submit="invite" class="card card-body space-y-4">
            <h2 class="section-title">Convidar para a equipe</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="member-name" class="label">Nome</label>
                    <input wire:model="name" id="member-name" type="text" class="input" maxlength="100">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="member-email" class="label">E-mail</label>
                    <input wire:model="email" id="member-email" type="email" class="input" maxlength="255">
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <fieldset class="grid gap-2 sm:grid-cols-2">
                <legend class="label">Perfil</legend>
                @foreach (\App\Livewire\Platform\Team::ROLES as $key => [$label, $text])
                    <label @class(['flex cursor-pointer items-start gap-3 rounded-xl border px-3 py-2.5 text-sm', 'border-brand-500 bg-brand-50/50' => $role === $key, 'border-stone-200' => $role !== $key])>
                        <input wire:model.live="role" type="radio" value="{{ $key }}" class="mt-1 accent-brand-600">
                        <span><span class="font-semibold">{{ $label }}</span><span class="block text-xs text-stone-500">{{ $text }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            <p class="text-xs text-stone-500">A pessoa recebe um e-mail com um link para escolher a senha (vale por {{ \App\Platform\TeamInvites::HOURS }} horas).</p>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('inviting', false)" class="btn-secondary">Cancelar</button>
                <button type="submit" class="btn-primary"><x-icon name="mail" class="size-4" /> Enviar convite</button>
            </div>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead><tr><th>Pessoa</th><th>Perfil</th><th>Autenticador</th><th>Último acesso</th><th>Situação</th><th class="text-right">Ações</th></tr></thead>
            <tbody>
                @foreach ($members as $member)
                    @php
                        $pending = \App\Platform\TeamInvites::pending($member);
                    @endphp
                    <tr wire:key="m-{{ $member->id }}" @class(['opacity-60' => ! $member->is_active])>
                        <td>
                            <p class="font-semibold text-stone-900">{{ $member->name }} @if ($member->id === $me)<span class="badge-gray">você</span>@endif</p>
                            <p class="text-xs text-stone-500">{{ $member->email }}</p>
                        </td>
                        <td>
                            @if ($member->id === $me)
                                <span class="badge-brand">{{ \App\Livewire\Platform\Team::ROLES[$member->role][0] ?? $member->role }}</span>
                            @else
                                <select wire:change="setRole({{ $member->id }}, $event.target.value)" class="input w-auto py-1 text-sm" aria-label="Perfil de {{ $member->name }}">
                                    @foreach (\App\Livewire\Platform\Team::ROLES as $key => [$label])
                                        <option value="{{ $key }}" @selected($member->role === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </td>
                        <td>
                            @if ($member->hasTwoFactor())
                                <span class="badge-green"><x-icon name="shield" class="size-3.5" /> configurado</span>
                            @else
                                <span class="badge-amber">configura no próximo login</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-stone-600">
                            @if ($pending)
                                <span class="badge-blue">convite pendente</span>
                            @else
                                <span title="{{ $member->last_login_at->timezone($tz)->format('d/m/Y H:i') }}">{{ $member->last_login_at->diffForHumans() }}</span>
                            @endif
                        </td>
                        <td><span @class(['badge-green' => $member->is_active, 'badge-gray' => ! $member->is_active])>{{ $member->is_active ? 'Ativo' : 'Desativado' }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            @if ($pending && $member->is_active)
                                <button type="button" wire:click="resendInvite({{ $member->id }})" class="btn-link">Reenviar convite</button>
                            @endif
                            @if ($member->hasTwoFactor())
                                <button type="button" wire:click="resetTwoFactor({{ $member->id }})" wire:confirm="Zerar o autenticador de {{ $member->name }}? No próximo login, a pessoa configura o 2FA de novo (use se trocou ou perdeu o celular)." data-confirm-button="Zerar" class="btn-link ml-3">Zerar 2FA</button>
                            @endif
                            @if ($member->id !== $me)
                                <button type="button" wire:click="toggleActive({{ $member->id }})"
                                        @if ($member->is_active) wire:confirm="Desativar o acesso de {{ $member->name }}? A pessoa não entra mais no admin." @endif
                                        @class(['btn-link ml-3', 'text-red-700' => $member->is_active])>{{ $member->is_active ? 'Desativar' : 'Reativar' }}</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
