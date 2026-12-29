<?php

namespace App\Modules\Fiscal;

use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\Fulfillment;
use App\Support\TaxId;
use Illuminate\Validation\ValidationException;

/**
 * Se o cardápio online, o PDV e a conta da mesa pedem o CPF do cliente: a nota de uma venda com entrega precisa dele.
 * Só CPF: nota para CNPJ é outro modelo (NF-e), não a NFC-e.
 */
enum CheckoutCpf: string
{
    public const SETTING = 'checkout_cpf';

    case Off = 'off';
    case Optional = 'optional';
    case Delivery = 'delivery';

    public static function current(): self
    {
        if (! FiscalFeature::enabled()) {
            return self::Off;
        }

        return self::tryFrom((string) Setting::read(self::SETTING)) ?? self::Off;
    }

    public function label(): string
    {
        return match ($this) {
            self::Off => 'Não pedir',
            self::Optional => 'Pedir, sem obrigar',
            self::Delivery => 'Obrigatório na entrega, opcional nas outras vendas',
        };
    }

    public function requiredFor(Fulfillment $fulfillment): bool
    {
        return $this === self::Delivery && $fulfillment === Fulfillment::Delivery;
    }

    /** CPF digitado, conferido e só com números. Null quando não veio ou quando o restaurante não pede. */
    public static function read(?string $value, Fulfillment $fulfillment): ?string
    {
        $mode = self::current();

        // Não guarda um dado que o restaurante não pede.
        if ($mode === self::Off) {
            return null;
        }

        $cpf = TaxId::normalize($value);

        if ($cpf === '') {
            return $mode->requiredFor($fulfillment)
                ? throw ValidationException::withMessages(['customer.cpf' => 'Informe o CPF: a nota fiscal da entrega precisa dele.'])
                : null;
        }

        if (strlen($cpf) !== 11 || ! TaxId::isValid($cpf)) {
            throw ValidationException::withMessages(['customer.cpf' => 'CPF inválido. Confira os números.']);
        }

        return $cpf;
    }
}
