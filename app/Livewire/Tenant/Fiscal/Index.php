<?php

namespace App\Livewire\Tenant\Fiscal;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Audit;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Fiscal\FiscalChecklist;
use App\Modules\Fiscal\FiscalCodes;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Fiscal\TaxRegime;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Liga e desliga a parte fiscal; ligada, mostra o que falta para emitir nota e os dados da empresa. */
#[Title('Dados fiscais')]
class Index extends Component
{
    use Toasts;

    public string $tax_regime = '';

    public string $state_registration = '';

    public string $city_code = '';

    public string $checkoutCpf = '';

    public function boot(): void
    {
        abort_unless(FiscalFeature::available(), 404);
    }

    public function mount(): void
    {
        $settings = FiscalSettings::current();
        $this->tax_regime = (string) $settings->tax_regime?->value;
        $this->state_registration = (string) $settings->state_registration;
        $this->city_code = (string) $settings->city_code;
        $this->checkoutCpf = CheckoutCpf::current()->value;
    }

    protected function rules(): array
    {
        $state = Establishment::current()->state;

        return [
            'tax_regime' => ['required', Rule::enum(TaxRegime::class)],
            'state_registration' => ['nullable', 'string', 'regex:/^(?:\D*\d){2,14}\D*$/', 'regex:/^[\d.\-\/ ]+$/'],
            'city_code' => ['nullable', 'digits:7', function ($attribute, $value, $fail) use ($state) {
                if ($state && ! FiscalCodes::cityInState((string) $value, $state)) {
                    $fail("Este código não é de uma cidade de {$state}, o estado que está no endereço.");
                }
            }],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['tax_regime' => 'regime tributário', 'state_registration' => 'inscrição estadual', 'city_code' => 'código do município'];
    }

    protected function messages(): array
    {
        return [
            'state_registration.regex' => 'Informe só os números da inscrição estadual. "Isento" não serve: a SEFAZ exige a inscrição para autorizar a nota.',
        ];
    }

    public function setEnabled(bool $on): void
    {
        $this->authorize('fiscal.manage');

        if ($on !== FiscalFeature::enabled()) {
            Setting::write(FiscalFeature::SETTING, $on);
            Audit::record('settings.updated', null, ['Parte fiscal' => ['de' => $on ? 'desligada' : 'ligada', 'para' => $on ? 'ligada' : 'desligada']]);
        }

        $this->checkoutCpf = CheckoutCpf::current()->value;
        $this->toast($on ? 'Parte fiscal ligada.' : 'Parte fiscal desligada. O que você preencheu ficou guardado.');
    }

    public function save(): void
    {
        $this->authorize('fiscal.manage');
        $this->validate();

        $settings = FiscalSettings::current();
        $isNew = ! $settings->exists;
        $settings->fill([
            'tax_regime' => (int) $this->tax_regime,
            'state_registration' => preg_replace('/\D/', '', $this->state_registration) ?: null,
            'city_code' => $this->city_code ?: null,
        ])->save();

        if ($isNew || $settings->wasChanged()) {
            Audit::record('fiscal_settings.updated', $settings, $isNew ? ['regime' => $settings->tax_regime->label()] : Audit::diff($settings));
        }

        $this->state_registration = (string) $settings->state_registration;
        $this->toast('Dados fiscais salvos.');
    }

    public function saveCheckoutCpf(): void
    {
        $this->authorize('fiscal.manage');
        $this->validate(['checkoutCpf' => ['required', Rule::enum(CheckoutCpf::class)]], attributes: ['checkoutCpf' => 'CPF do cliente']);

        $old = CheckoutCpf::current();
        $mode = CheckoutCpf::from($this->checkoutCpf);

        if ($mode !== $old) {
            Setting::write(CheckoutCpf::SETTING, $mode->value);
            Audit::record('settings.updated', null, ['CPF do cliente' => ['de' => $old->label(), 'para' => $mode->label()]]);
        }

        $this->toast('CPF do cliente: '.mb_strtolower($mode->label()).'.');
    }

    public function render(FiscalChecklist $checklist)
    {
        if (! FiscalFeature::enabled()) {
            return view('livewire.tenant.fiscal.off');
        }

        $items = $checklist->items();

        return view('livewire.tenant.fiscal.index', [
            'items' => $items,
            'pending' => collect($items)->flatten(1)->where('status', FiscalChecklist::PENDING)->count(),
            'regimes' => TaxRegime::cases(),
            'cpfModes' => CheckoutCpf::cases(),
            'establishment' => Establishment::current(),
        ]);
    }
}
