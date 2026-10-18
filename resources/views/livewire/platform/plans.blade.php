@php
    use App\Platform\Models\Plan;
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Planos" subtitle="O que aparece na vitrine do site e no cadastro, e os limites de cada assinatura.">
        @can('platform.manage-tenants')
            @unless ($showForm)
                <button type="button" wire:click="create" class="btn-primary"><x-icon name="plus" class="size-4" /> Novo plano</button>
            @endunless
        @endcan
    </x-ui.page-header>

    @if ($showForm)
        <form wire:submit="save" class="card card-body space-y-5">
            <h2 class="section-title">{{ $editingId ? 'Editar plano' : 'Novo plano' }}</h2>

            <div class="grid gap-4 sm:grid-cols-4">
                <div class="sm:col-span-2">
                    <label for="plan-name" class="label">Nome</label>
                    <input wire:model="name" id="plan-name" type="text" class="input" maxlength="60" placeholder="Profissional">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="plan-price" class="label">Preço por mês (R$)</label>
                    <input wire:model="price" id="plan-price" type="text" inputmode="decimal" class="input" placeholder="149,90">
                    @error('price') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="plan-trial" class="label">Dias de teste grátis</label>
                    <input wire:model="trialDays" id="plan-trial" type="number" min="0" max="90" class="input">
                    @error('trialDays') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="plan-description" class="label">Descrição na vitrine</label>
                    <input wire:model="description" id="plan-description" type="text" class="input" maxlength="300" placeholder="Para quem está crescendo e quer controlar estoque e financeiro.">
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="plan-slug" class="label">Identificador</label>
                    <input wire:model="slug" id="plan-slug" type="text" class="input font-mono" maxlength="40" placeholder="gerado do nome" @disabled($editingId)>
                    <p class="hint">Usado no link do cadastro (?plano=...). Não muda depois de criado.</p>
                    @error('slug') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <fieldset>
                <legend class="label">Limites <span class="font-normal text-stone-500">(vazio = ilimitado)</span></legend>
                <div class="grid gap-3 sm:grid-cols-4">
                    @foreach (Plan::LIMIT_LABELS as $key => [$label])
                        <div>
                            <label for="limit-{{ $key }}" class="text-xs font-medium text-stone-600 first-letter:uppercase">{{ $label }}</label>
                            <input wire:model="limits.{{ $key }}" id="limit-{{ $key }}" type="number" min="1" class="input mt-1" placeholder="Ilimitado">
                            @error('limits.'.$key) <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="label">Recursos</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (Plan::FEATURE_LABELS as $key => $label)
                        <label class="flex items-start gap-2 rounded-xl border border-stone-200 px-3 py-2.5 text-sm">
                            <input wire:model="features.{{ $key }}" type="checkbox" class="checkbox mt-0.5"> {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid gap-3 sm:grid-cols-3">
                <label class="flex items-start gap-2 text-sm">
                    <input wire:model="isActive" type="checkbox" class="checkbox mt-0.5">
                    <span><span class="font-medium">Ativo</span><span class="block text-xs text-stone-500">Aceita novas assinaturas e trocas de plano.</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input wire:model="isPublic" type="checkbox" class="checkbox mt-0.5">
                    <span><span class="font-medium">Na vitrine</span><span class="block text-xs text-stone-500">Aparece no site e no cadastro. Desmarcado: só a equipe atribui.</span></span>
                </label>
                <div>
                    <label for="plan-sort" class="label">Ordem na vitrine</label>
                    <input wire:model="sort" id="plan-sort" type="number" min="0" class="input w-28">
                </div>
            </div>

            @if ($editingId)
                <p class="alert-warning"><x-icon name="info" class="mt-0.5 size-4" /> Preço novo vale para novas assinaturas e trocas de plano. As assinaturas que já estão no gateway continuam com o valor de antes.</p>
            @endif

            <div class="flex justify-end gap-2">
                <button type="button" wire:click="cancel" class="btn-secondary">Cancelar</button>
                <button type="submit" class="btn-primary"><x-icon name="check" class="size-4" /> Salvar plano</button>
            </div>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead>
                <tr><th>Plano</th><th class="text-right">Preço</th><th>Teste</th><th>Limites</th><th>Recursos</th><th class="text-right">Assinantes</th><th>Situação</th><th class="text-right">Ações</th></tr>
            </thead>
            <tbody>
                @forelse ($plans as $plan)
                    <tr wire:key="plan-{{ $plan->id }}">
                        <td>
                            <p class="font-semibold text-stone-900">{{ $plan->name }}</p>
                            <p class="font-mono text-xs text-stone-500">{{ $plan->slug }}</p>
                        </td>
                        <td class="text-right font-medium whitespace-nowrap tabular-nums">{{ $plan->price()->format() }}</td>
                        <td class="whitespace-nowrap text-stone-600">{{ $plan->trial_days }} dias</td>
                        <td class="text-xs text-stone-600">
                            @foreach (Plan::LIMIT_LABELS as $key => [$label, $unlimited])
                                <span class="block">{{ $plan->limit($key) === null ? $unlimited : number_format($plan->limit($key), 0, ',', '.').' '.$label }}</span>
                            @endforeach
                        </td>
                        <td class="text-xs">
                            @foreach (Plan::FEATURE_LABELS as $key => $label)
                                <span @class(['block', 'text-stone-700' => $plan->hasFeature($key), 'text-stone-400 line-through' => ! $plan->hasFeature($key)])>{{ \Illuminate\Support\Str::before($label, ' (') }}</span>
                            @endforeach
                        </td>
                        <td class="text-right tabular-nums">{{ $plan->subscribers_count }}</td>
                        <td>
                            <span @class(['badge-green' => $plan->is_active, 'badge-gray' => ! $plan->is_active])>{{ $plan->is_active ? 'Ativo' : 'Desativado' }}</span>
                            @if ($plan->is_active && ! $plan->is_public)<span class="badge-amber">fora da vitrine</span>@endif
                        </td>
                        <td class="text-right">
                            @can('platform.manage-tenants')
                                <button type="button" wire:click="edit({{ $plan->id }})" class="btn-link">Editar</button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-ui.empty icon="card" title="Nenhum plano ainda" text="Sem plano, o estabelecimento fica em cortesia: sem limites e sem cobrança." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
