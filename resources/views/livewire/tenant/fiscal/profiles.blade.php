@php
    use App\Modules\Fiscal\FiscalCodes;
    $isSt = FiscalCodes::isSt($icms_code);
    $ncmMask = fn (string $v) => preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1.$2.$3', $v);
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Grupos fiscais" subtitle="Cada grupo guarda os códigos que vários produtos têm em comum. Preencha uma vez e aplique nas categorias." />
    @include('livewire.tenant.fiscal.tabs', ['current' => 'fiscal.profiles'])

    @if (! $regime)
        <div class="alert-warning"><x-icon name="alert" class="mt-0.5 size-5" /> <span>Escolha antes o regime tributário da empresa: ele define os códigos de ICMS. <a href="{{ route('fiscal.index') }}#dados-fiscais" class="btn-link" wire:navigate>Escolher o regime</a></span></div>
    @else
        <form wire:submit="save" class="card card-body">
            <h2 class="section-title">{{ $editingId ? 'Editar grupo' : 'Novo grupo' }}</h2>

            @unless ($editingId)
                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-stone-500">Começar por um modelo:</span>
                    @foreach ($templates as $key => $template)
                        <button type="button" wire:key="tpl-{{ $key }}" wire:click="useTemplate('{{ $key }}')" class="rounded-full border border-dashed border-stone-300 px-3 py-1 hover:border-brand-500 hover:text-brand-700">{{ $template['name'] }}</button>
                    @endforeach
                </div>
            @endunless

            @if ($suggested)
                <div class="alert-warning mt-4"><x-icon name="alert" class="mt-0.5 size-5" />
                    <span>Os códigos do modelo são uma sugestão: confirme com o seu contador antes de salvar.@if ($cfop === '') Bebida comprada pronta costuma ter ST (CFOP 5405), mas isso depende do estado, por isso o CFOP e o ICMS ficaram em branco.@endif</span>
                </div>
            @endif

            <div class="mt-4 grid gap-4 sm:grid-cols-6">
                <div class="sm:col-span-3">
                    <label for="name" class="label">Nome do grupo</label>
                    <input wire:model="name" id="name" type="text" class="input" maxlength="80" placeholder="Ex.: Refrigerantes">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="ncm" class="label">NCM</label>
                    <input wire:model="ncm" id="ncm" type="text" inputmode="numeric" class="input" maxlength="10" placeholder="0000.00.00">
                    @error('ncm') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="cfop" class="label">Feito aqui ou comprado pronto (CFOP)</label>
                    <select wire:model="cfop" id="cfop" class="input">
                        <option value="">Escolha</option>
                        @foreach (FiscalCodes::CFOP as $code => $label)
                            <option value="{{ $code }}">{{ $code }} · {{ $label }}</option>
                        @endforeach
                    </select>
                    @error('cfop') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="icms_code" class="label">Situação do ICMS ({{ $regime->usesCsosn() ? 'CSOSN' : 'CST' }})</label>
                    <select wire:model.live="icms_code" id="icms_code" class="input">
                        <option value="">Escolha</option>
                        @foreach ($icmsOptions as $code => $label)
                            <option value="{{ $code }}">{{ $code }} · {{ $label }}</option>
                        @endforeach
                    </select>
                    @error('icms_code') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                @if (in_array($icms_code, ['00', '20'], true))
                    <div class="sm:col-span-3" wire:key="icms-rate">
                        <label for="icms_rate" class="label">Alíquota do ICMS (%)</label>
                        <input wire:model="icms_rate" id="icms_rate" type="text" inputmode="decimal" class="input" maxlength="5" placeholder="18">
                        @error('icms_rate') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @endif
                @if ($icms_code === '20')
                    <div class="sm:col-span-3" wire:key="icms-reduction">
                        <label for="icms_reduction" class="label">Redução da base (%)</label>
                        <input wire:model="icms_reduction" id="icms_reduction" type="text" inputmode="decimal" class="input" maxlength="5" placeholder="33,33">
                        @error('icms_reduction') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="sm:col-span-3">
                    <label for="cest" class="label">CEST {{ $isSt ? '' : '(só para produto com ST)' }}</label>
                    <input wire:model="cest" id="cest" type="text" inputmode="numeric" class="input" maxlength="9" placeholder="00.000.00">
                    @error('cest') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="origin" class="label">Origem</label>
                    <select wire:model="origin" id="origin" class="input">
                        @foreach (FiscalCodes::ORIGIN as $code => $label)
                            <option value="{{ $code }}">{{ $code }} · {{ $label }}</option>
                        @endforeach
                    </select>
                    @error('origin') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="ibs_cbs_class" class="label">IBS e CBS (cClassTrib)</label>
                    <input wire:model="ibs_cbs_class" id="ibs_cbs_class" type="text" inputmode="numeric" class="input" maxlength="6" placeholder="000000" list="cclasstrib" autocomplete="off">
                    <datalist id="cclasstrib">
                        @foreach (FiscalCodes::IBS_CBS as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </datalist>
                    <p class="hint">200047 para o que é preparado aqui, sem álcool. 000001 para bebida alcoólica e produto comprado pronto.</p>
                    @error('ibs_cbs_class') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label for="pis_cofins_cst" class="label">PIS e COFINS (opcional)</label>
                    <select wire:model="pis_cofins_cst" id="pis_cofins_cst" class="input">
                        <option value="">Definir depois</option>
                        @foreach (FiscalCodes::PIS_COFINS as $code => $label)
                            <option value="{{ $code }}">{{ $code }} · {{ $label }}</option>
                        @endforeach
                    </select>
                    @error('pis_cofins_cst') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                @if ($editingId || $suggested)
                    <button type="button" wire:click="cancel" class="btn-secondary">Cancelar</button>
                @endif
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save"><x-icon name="check" class="size-4" /> {{ $editingId ? 'Salvar' : 'Criar grupo' }}</button>
            </div>
        </form>
    @endif

    @error('list') <div class="alert-error">{{ $message }}</div> @enderror

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead><tr><th data-card="title">Grupo</th><th>NCM</th><th>CFOP</th><th>ICMS</th><th>IBS/CBS</th><th>Usado em</th><th class="text-right">Ações</th></tr></thead>
            <tbody>
                @forelse ($profiles as $profile)
                    @php
                        $issues = $regime ? $profile->issues($regime) : [];
                        $usage = array_filter([
                            $profile->categories_count ? $profile->categories_count.' '.($profile->categories_count === 1 ? 'categoria' : 'categorias') : null,
                            $profile->products_count ? $profile->products_count.' '.($profile->products_count === 1 ? 'produto' : 'produtos') : null,
                            $profile->addon_groups_count ? $profile->addon_groups_count.' '.($profile->addon_groups_count === 1 ? 'grupo de adicionais' : 'grupos de adicionais') : null,
                        ]);
                    @endphp
                    <tr wire:key="profile-{{ $profile->id }}">
                        <td>
                            <p class="font-medium text-stone-900">{{ $profile->name }}</p>
                            @if ($issues)<p class="text-xs text-amber-700">Revise: {{ implode('; ', $issues) }}.</p>@endif
                        </td>
                        <td class="font-mono text-xs">{{ $ncmMask($profile->ncm) }}</td>
                        <td class="font-mono text-xs">{{ $profile->cfop }}</td>
                        <td class="font-mono text-xs">{{ $profile->icms_code }}</td>
                        <td class="font-mono text-xs">{{ $profile->ibs_cbs_class ?? '—' }}</td>
                        <td class="text-sm text-stone-600">{{ $usage ? implode(', ', $usage) : 'Ainda não usado' }}</td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" wire:click="edit({{ $profile->id }})" class="btn-link">Editar</button>
                            <button type="button" wire:click="delete({{ $profile->id }})" wire:confirm="Excluir o grupo {{ $profile->name }}?" class="btn-link ml-3 text-red-700">Excluir</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">
                        <x-ui.empty icon="shield" title="Nenhum grupo fiscal ainda" text="A maioria dos restaurantes resolve com poucos: o que é feito na casa, refrigerantes, água e cervejas." />
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
