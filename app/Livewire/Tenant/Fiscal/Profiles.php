<?php

namespace App\Livewire\Tenant\Fiscal;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Fiscal\Actions\SaveFiscalProfile;
use App\Modules\Fiscal\FiscalCodes;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\FiscalTemplates;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Fiscal\Models\FiscalSettings;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Grupos fiscais: a tributação que o contador define uma vez para vários itens do cardápio. */
#[Title('Grupos fiscais')]
class Profiles extends Component
{
    use Toasts;

    private const FIELDS = ['name', 'ncm', 'cest', 'origin', 'cfop', 'icms_code', 'icms_rate', 'icms_reduction', 'pis_cofins_cst', 'ibs_cbs_class'];

    #[Locked]
    public ?int $editingId = null;

    /** Veio de um modelo: a tela lembra de conferir com o contador. */
    public bool $suggested = false;

    public string $name = '';

    public string $ncm = '';

    public string $cest = '';

    public int $origin = 0;

    public string $cfop = '';

    public string $icms_code = '';

    public string $icms_rate = '';

    public string $icms_reduction = '';

    public string $pis_cofins_cst = '';

    public string $ibs_cbs_class = '';

    public function boot(): void
    {
        abort_unless(FiscalFeature::enabled(), 404);
    }

    protected function rules(): array
    {
        $percent = ['nullable', 'regex:/^\d{1,2}([.,]\d{1,2})?$/'];

        return [
            'name' => ['required', 'string', 'max:80'],
            'ncm' => ['required', 'regex:/^\d{4}\.?\d{2}\.?\d{2}$/'],
            'cest' => ['nullable', 'regex:/^\d{2}\.?\d{3}\.?\d{2}$/'],
            'origin' => ['required', Rule::in(array_keys(FiscalCodes::ORIGIN))],
            'cfop' => ['required', Rule::in(array_keys(FiscalCodes::CFOP))],
            'icms_code' => ['required', Rule::in([...array_keys(FiscalCodes::CSOSN), ...array_keys(FiscalCodes::CST)])],
            'icms_rate' => $percent,
            'icms_reduction' => $percent,
            'pis_cofins_cst' => ['nullable', Rule::in(array_keys(FiscalCodes::PIS_COFINS))],
            'ibs_cbs_class' => ['nullable', 'digits:6'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nome', 'origin' => 'origem', 'cfop' => 'CFOP', 'icms_code' => 'situação do ICMS',
            'pis_cofins_cst' => 'PIS e COFINS', 'ibs_cbs_class' => 'cClassTrib',
        ];
    }

    protected function messages(): array
    {
        return [
            'ncm.required' => 'Informe o NCM.',
            'ncm.regex' => 'O NCM tem 8 números, ex.: 2106.90.90.',
            'cest.regex' => 'O CEST tem 7 números, ex.: 03.011.00.',
            'icms_rate.regex' => 'Informe a alíquota em %, ex.: 18 ou 3,2.',
            'icms_reduction.regex' => 'Informe a redução em %, ex.: 33,33.',
        ];
    }

    public function edit(int $id): void
    {
        $profile = FiscalProfile::findOrFail($id);
        $this->cancel();
        $this->editingId = $profile->id;

        foreach (self::FIELDS as $field) {
            $this->{$field} = $field === 'origin' ? $profile->origin : str_replace('.', ',', (string) $profile->{$field});
        }

        $this->name = $profile->name;
    }

    public function useTemplate(string $key): void
    {
        $template = FiscalTemplates::ALL[$key] ?? null;

        if (! $template) {
            return;
        }

        $this->cancel();
        $this->fill($template);
        // Feito na casa: no Simples e no MEI, o código comum é o 102. No regime normal depende do estado.
        $this->icms_code = $template['cfop'] === '5101' && FiscalSettings::current()->tax_regime?->usesCsosn() ? '102' : '';
        $this->suggested = true;
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'suggested', ...self::FIELDS);
        $this->resetValidation();
    }

    public function save(SaveFiscalProfile $save): void
    {
        $this->authorize('fiscal.manage');
        $regime = FiscalSettings::current()->tax_regime;

        if ($regime === null) {
            throw ValidationException::withMessages(['list' => 'Escolha antes o regime tributário da empresa.']);
        }

        $this->validate();

        $digits = fn (string $value) => preg_replace('/\D/', '', $value) ?: null;
        $percent = fn (string $value) => $value === '' ? null : str_replace(',', '.', $value);

        $profile = $save->handle($this->editingId ? FiscalProfile::findOrFail($this->editingId) : null, [
            'name' => $this->name,
            'ncm' => $digits($this->ncm),
            'cest' => $digits($this->cest),
            'origin' => $this->origin,
            'cfop' => $this->cfop,
            'icms_code' => $this->icms_code,
            'icms_rate' => $percent($this->icms_rate),
            'icms_reduction' => $percent($this->icms_reduction),
            'pis_cofins_cst' => $this->pis_cofins_cst ?: null,
            'ibs_cbs_class' => $this->ibs_cbs_class ?: null,
        ], $regime);

        $this->cancel();
        $this->toast("Grupo {$profile->name} salvo.");
    }

    public function delete(int $id, SaveFiscalProfile $save): void
    {
        $this->authorize('fiscal.manage');
        $this->resetErrorBag('list');
        $save->delete(FiscalProfile::findOrFail($id));

        if ($this->editingId === $id) {
            $this->cancel();
        }

        $this->toast('Grupo excluído.', 'info');
    }

    public function render()
    {
        $regime = FiscalSettings::current()->tax_regime;

        return view('livewire.tenant.fiscal.profiles', [
            'regime' => $regime,
            'icmsOptions' => $regime ? FiscalCodes::icms($regime) : [],
            'profiles' => FiscalProfile::withCount(['categories', 'products', 'addonGroups'])->orderBy('name')->get(),
            'templates' => FiscalTemplates::ALL,
        ]);
    }
}
