@php
    $style = [
        'ok' => ['check', 'green', 'Pronto'],
        'pending' => ['alert', 'amber', 'Falta'],
        'notice' => ['clock', 'blue', 'Em breve'],
    ];
    $fixes = [
        'establishment' => auth()->user()->can('establishment.manage') ? [route('establishment.edit'), 'Abrir o cadastro'] : null,
        'settings' => ['#dados-fiscais', 'Preencher abaixo'],
        'checkout' => ['#cpf-no-pedido', 'Escolher abaixo'],
        'profiles' => [route('fiscal.profiles'), 'Ver os grupos'],
        'menu' => [route('fiscal.menu', ['pendentes' => 1]), 'Escolher os grupos'],
        'products' => auth()->user()->can('menu.manage') ? [route('menu.products.index'), 'Ver os produtos'] : null,
    ];
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Dados fiscais" subtitle="O que a nota fiscal do consumidor (NFC-e) precisa saber da empresa e do cardápio." />
    @include('livewire.tenant.fiscal.tabs', ['current' => 'fiscal.index'])

    <div @class(['flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm', 'border-emerald-200 bg-emerald-50 text-emerald-900' => $pending === 0, 'border-amber-200 bg-amber-50 text-amber-900' => $pending > 0])>
        <x-icon :name="$pending ? 'alert' : 'check'" class="mt-0.5 size-5 shrink-0" />
        <p>
            <strong>{{ $pending === 0 ? 'Cadastro completo.' : ($pending === 1 ? 'Falta 1 item.' : "Faltam {$pending} itens.") }}</strong>
            O sistema ainda não emite nota: esta tela deixa o cadastro pronto para quando a emissão chegar. Confirme os códigos com o seu contador.
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (['establishment' => 'Empresa', 'menu' => 'Cardápio'] as $group => $title)
            <section class="card" wire:key="group-{{ $group }}">
                <div class="card-header"><h2 class="section-title">{{ $title }}</h2></div>
                <ul class="divide-y divide-stone-100">
                    @foreach ($items[$group] as $item)
                        @php
                            [$icon, $tone, $label] = $style[$item['status']];
                            $fix = $item['status'] === 'ok' ? null : $fixes[$item['fix']];
                        @endphp
                        <li class="flex items-start gap-3 px-5 py-4" wire:key="item-{{ $item['key'] }}">
                            <x-ui.icon-badge :icon="$icon" :tone="$tone" class="size-9" />
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="font-semibold text-stone-900">{{ $item['title'] }}</h3>
                                    <span class="badge-{{ $tone }}">{{ $label }}</span>
                                </div>
                                <p class="mt-0.5 text-stone-600">{{ $item['message'] }}</p>
                                @if ($item['details'])
                                    <p class="mt-1.5 flex flex-wrap gap-1">
                                        @foreach ($item['details'] as $name)
                                            <span class="badge-gray">{{ $name }}</span>
                                        @endforeach
                                    </p>
                                @endif
                                @if ($fix)
                                    <a href="{{ $fix[0] }}" class="btn-link mt-1.5 inline-block text-sm" @unless (str_starts_with($fix[0], '#')) wire:navigate @endunless>{{ $fix[1] }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>

    <form wire:submit="save" id="dados-fiscais" class="card card-body scroll-mt-24">
        <h2 class="section-title">Dados fiscais da empresa</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-6">
            <div class="sm:col-span-6 lg:col-span-2">
                <label for="tax_regime" class="label">Regime tributário</label>
                <select wire:model="tax_regime" id="tax_regime" class="input">
                    <option value="">Escolha</option>
                    @foreach ($regimes as $regime)
                        <option value="{{ $regime->value }}">{{ $regime->label() }}</option>
                    @endforeach
                </select>
                @error('tax_regime') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-3 lg:col-span-2">
                <label for="state_registration" class="label">Inscrição estadual</label>
                <input wire:model="state_registration" id="state_registration" type="text" inputmode="numeric" maxlength="20" class="input" autocomplete="off">
                @error('state_registration') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-3 lg:col-span-2">
                <label for="city_code" class="label">Código IBGE do município</label>
                <input wire:model="city_code" id="city_code" type="text" inputmode="numeric" maxlength="7" class="input" placeholder="0000000" autocomplete="off">
                @if ($establishment->zip_code)
                    <p class="hint">
                        <button type="button" class="btn-link text-xs" data-city-code="#city_code" data-cep="{{ $establishment->zip_code }}">Buscar pelo CEP do cadastro</button>
                        <span data-city-status wire:ignore></span>
                    </p>
                @endif
                @error('city_code') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="mt-5 flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" class="size-4" /> Salvar</button>
        </div>
    </form>

    <form wire:submit="saveCheckoutCpf" id="cpf-no-pedido" class="card card-body scroll-mt-24">
        <h2 class="section-title">CPF do cliente</h2>
        <p class="hint">Vale para o cardápio online, o PDV e a conta da mesa. A nota de um pedido com entrega precisa do CPF do cliente. Ligue se você já emite nota por outro sistema: o CPF aparece na página do pedido ou da comanda para o caixa e a gerência. Se ainda não emite, deixe em "Não pedir", para não coletar um dado sem uso.</p>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            <div class="w-full sm:w-96">
                <label for="checkout_cpf" class="label">Quando pedir</label>
                <select wire:model="checkoutCpf" id="checkout_cpf" class="input">
                    @foreach ($cpfModes as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                    @endforeach
                </select>
                @error('checkoutCpf') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="saveCheckoutCpf"><x-icon name="check" class="size-4" /> Salvar</button>
        </div>
    </form>

    {{-- Botão à esquerda: o aviso de pedido novo cobre o canto direito da tela. --}}
    <section class="card card-body">
        <h2 class="section-title">Não usa a parte fiscal?</h2>
        <p class="hint">Desligue para o sistema parar de pedir CPF e UF e esconder estas telas. O que você preencheu fica guardado.</p>
        <div class="mt-4">
            <button type="button" wire:click="setEnabled(false)" class="btn-secondary" wire:loading.attr="disabled" wire:target="setEnabled">Desligar</button>
        </div>
    </section>
</div>
