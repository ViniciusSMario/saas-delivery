<?php

namespace App\Modules\Fiscal;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Menu\Models\Product;
use App\Support\TaxId;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * O que falta no cadastro para emitir NFC-e. Só lê; a tela /fiscal mostra e aponta onde corrigir.
 *
 * Cada item: key, title, status (ok|pending|notice), message, details (nomes) e fix (a tela).
 */
class FiscalChecklist
{
    public const OK = 'ok';

    public const PENDING = 'pending';

    /** Ainda não impede, mas vai impedir. */
    public const NOTICE = 'notice';

    /** Quantos produtos pendentes a lista mostra pelo nome. */
    private const NAMES = 5;

    private const ADDRESS = [
        'zip_code' => 'CEP', 'street' => 'rua', 'number' => 'número', 'district' => 'bairro', 'city' => 'cidade', 'state' => 'UF',
    ];

    /** @return array{establishment: list<array>, menu: list<array>} */
    public function items(): array
    {
        $regime = FiscalSettings::current()->tax_regime;
        $profiles = FiscalProfile::orderBy('name')->get();

        return [
            'establishment' => $this->establishment(),
            'menu' => array_values(array_filter([
                $this->profiles($profiles, $regime),
                $this->products(),
                $this->ibsCbs($profiles, $regime),
            ])),
        ];
    }

    /** @return list<array> só o que é da empresa e vale para toda nota */
    public function establishment(): array
    {
        $establishment = Establishment::current();
        $settings = FiscalSettings::current();

        return array_values(array_filter([
            $this->company($establishment),
            $this->address($establishment),
            $this->taxRegime($settings),
            $this->stateRegistration($settings),
            $this->cityCode($settings, $establishment),
            $this->checkoutCpf(),
        ]));
    }

    private function company(Establishment $establishment): array
    {
        $document = TaxId::normalize($establishment->document);
        $missing = array_keys(array_filter([
            'razão social' => blank($establishment->legal_name),
            'CNPJ' => $document === '',
            'um CNPJ válido (confira os números)' => $document !== '' && ! (strlen($document) === 14 && TaxId::isValid($document)),
        ]));

        return $this->item('company', 'Razão social e CNPJ', $missing === [], 'Preenchidos.', 'Falta '.implode(' e ', $missing).'.', 'establishment');
    }

    private function address(Establishment $establishment): array
    {
        $missing = array_values(array_filter(self::ADDRESS, fn (string $label, string $field) => blank($establishment->{$field}), ARRAY_FILTER_USE_BOTH));

        return $this->item('address', 'Endereço', $missing === [], 'Endereço completo.', 'Falta: '.implode(', ', $missing).'.', 'establishment');
    }

    private function taxRegime(FiscalSettings $settings): array
    {
        return $this->item('tax_regime', 'Regime tributário', $settings->tax_regime !== null, (string) $settings->tax_regime?->label(),
            'Escolha o regime da empresa. Ele define os códigos de cada produto.', 'settings');
    }

    private function stateRegistration(FiscalSettings $settings): array
    {
        return $this->item('state_registration', 'Inscrição estadual', filled($settings->state_registration), 'Preenchida.',
            'A SEFAZ só autoriza nota de quem tem inscrição estadual.', 'settings');
    }

    private function cityCode(FiscalSettings $settings, Establishment $establishment): array
    {
        $filled = filled($settings->city_code);

        return $this->item('city_code', 'Código do município', $filled && FiscalCodes::cityInState($settings->city_code, $establishment->state),
            'Preenchido.', $filled ? 'O código não é do estado que está no endereço. Confira os dois.' : 'Falta o código IBGE da cidade.', 'settings');
    }

    /** Aviso, não pendência: pedir o CPF antes de emitir nota é coletar um dado sem uso. */
    private function checkoutCpf(): ?array
    {
        if (! Setting::read('accepts_delivery', true)) {
            return null;
        }

        $item = $this->item('checkout_cpf', 'CPF no pedido com entrega', CheckoutCpf::current() === CheckoutCpf::Delivery,
            'O cardápio online e o PDV já pedem.', 'A nota de entrega precisa do CPF do cliente. Ligue quando começar a emitir.', 'checkout');

        return $item['status'] === self::PENDING ? ['status' => self::NOTICE] + $item : $item;
    }

    /** @param  Collection<int, FiscalProfile>  $profiles */
    private function profiles(Collection $profiles, ?TaxRegime $regime): array
    {
        if ($profiles->isEmpty()) {
            return $this->item('profiles', 'Grupos fiscais', false, '', 'Nenhum grupo criado. Comece pelos modelos e confirme os códigos com o contador.', 'profiles');
        }

        $wrong = $regime ? $profiles->reject(fn (FiscalProfile $p) => FiscalCodes::acceptsIcms($regime, $p->icms_code)) : collect();

        return $this->item('profiles', 'Grupos fiscais', $wrong->isEmpty(), $profiles->count() === 1 ? '1 grupo criado.' : $profiles->count().' grupos criados.',
            'O código de ICMS não combina com o regime atual. Revise os grupos:', 'profiles', $wrong->pluck('name')->all());
    }

    private function products(): array
    {
        $active = Product::active()->count();

        if ($active === 0) {
            return $this->item('products', 'Produtos', false, '', 'O cardápio ainda não tem produto ativo.', 'products');
        }

        $missing = Product::active()->withoutFiscalProfile();
        $count = (clone $missing)->count();
        $names = $count ? $missing->orderBy('name')->limit(self::NAMES)->pluck('name')->all() : [];

        if ($count > self::NAMES) {
            $names[] = 'e mais '.($count - self::NAMES);
        }

        return $this->item('products', 'Produtos', $count === 0, $active === 1 ? '1 produto ativo com grupo fiscal.' : "{$active} produtos ativos com grupo fiscal.",
            "{$count} de {$active} produtos ativos sem grupo fiscal:", 'menu', $names);
    }

    /** @param  Collection<int, FiscalProfile>  $profiles */
    private function ibsCbs(Collection $profiles, ?TaxRegime $regime): ?array
    {
        if ($profiles->isEmpty() || $regime === null || $regime === TaxRegime::Mei) {
            return null;
        }

        $missing = $profiles->filter(fn (FiscalProfile $p) => blank($p->ibs_cbs_class));
        $required = $regime->requiresIbsCbs();

        $item = $this->item('ibs_cbs', 'IBS e CBS', $missing->isEmpty(), 'Todos os grupos têm o código cClassTrib.',
            $required ? 'Já é obrigatório na nota. Grupos sem o código cClassTrib:'
                : 'Passa a ser obrigatório em '.Carbon::parse(config('fiscal.ibs_cbs_simples_from'))->format('d/m/Y').'. Grupos sem o código cClassTrib:',
            'profiles', $missing->pluck('name')->all());

        return $item['status'] === self::PENDING && ! $required ? ['status' => self::NOTICE] + $item : $item;
    }

    private function item(string $key, string $title, bool $ok, string $done, string $todo, string $fix, array $details = []): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'status' => $ok ? self::OK : self::PENDING,
            'message' => $ok ? $done : $todo,
            'details' => $ok ? [] : array_values($details),
            'fix' => $fix,
        ];
    }
}
