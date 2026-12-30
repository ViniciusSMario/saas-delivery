<?php

namespace App\Modules\Orders\Enums;

use App\Modules\Customers\Models\Customer;
use App\Support\TaxId;

enum PixKeyType: string
{
    case Phone = 'phone';
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';
    case Email = 'email';
    case Random = 'random';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Celular',
            self::Cpf => 'CPF',
            self::Cnpj => 'CNPJ',
            self::Email => 'E-mail',
            self::Random => 'Chave aleatória',
        };
    }

    public function example(): string
    {
        return match ($this) {
            self::Phone => '(11) 98888-7777',
            self::Cpf => '000.000.000-00',
            self::Cnpj => '00.000.000/0000-00',
            self::Email => 'pix@seurestaurante.com.br',
            self::Random => '123e4567-e89b-12d3-a456-426655440000',
        };
    }

    /** A chave como o Pix espera; null quando não é uma chave válida deste tipo. */
    public function normalize(string $key): ?string
    {
        $key = trim($key);
        $digits = Customer::normalizePhone($key);
        $id = TaxId::normalize($key);
        $hex = strtolower(str_replace('-', '', $key));

        return match ($this) {
            self::Phone => preg_match('/^[1-9]{2}9\d{8}$/', $digits) ? '+55'.$digits : null,
            self::Cpf => strlen($id) === 11 && TaxId::isValid($id) ? $id : null,
            self::Cnpj => strlen($id) === 14 && TaxId::isValid($id) ? $id : null,
            self::Email => strlen($key) <= 77 && filter_var($key, FILTER_VALIDATE_EMAIL) ? strtolower($key) : null,
            self::Random => preg_match('/^[0-9a-f]{32}$/', $hex) ? preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', $hex) : null,
        };
    }

    /** A chave para uma pessoa ler. */
    public function format(string $key): string
    {
        return match ($this) {
            self::Phone => Customer::formatPhone($key),
            self::Cpf, self::Cnpj => TaxId::format($key),
            default => $key,
        };
    }
}
