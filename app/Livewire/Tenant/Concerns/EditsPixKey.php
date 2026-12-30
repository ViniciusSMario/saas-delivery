<?php

namespace App\Livewire\Tenant\Concerns;

use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\PixKeyType;
use App\Modules\Orders\PixAccount;
use Illuminate\Validation\Rule;

/**
 * Chave Pix do restaurante, em Configurações e nos primeiros passos (campos em
 * livewire/tenant/partials/pix-fields). Sem chave, o Pix continua sendo pago na entrega ou na retirada.
 */
trait EditsPixKey
{
    public string $pix_key_type = PixKeyType::Phone->value;

    public string $pix_key = '';

    public string $pix_holder = '';

    public string $pix_whatsapp = '';

    protected function loadPixKey(): void
    {
        $pix = PixAccount::current();
        $this->pix_key_type = ($pix?->type ?? PixKeyType::Phone)->value;
        $this->pix_key = $pix ? $pix->type->format($pix->key) : '';
        $this->pix_holder = (string) Setting::read(PixAccount::HOLDER, '');
        $this->suggestPixWhatsapp();
    }

    /** O telefone do restaurante, se der para usar no WhatsApp. */
    protected function suggestPixWhatsapp(): void
    {
        $phone = Setting::read(PixAccount::WHATSAPP) ?: Establishment::current()->phone;
        $this->pix_whatsapp = Customer::isValidPhone($phone) ? Customer::formatPhone($phone) : '';
    }

    protected function pixRules(): array
    {
        return [
            'pix_key_type' => ['required', Rule::enum(PixKeyType::class)],
            'pix_key' => ['nullable', 'string', 'max:100', function ($a, $v, $fail) {
                $type = PixKeyType::tryFrom($this->pix_key_type);
                $type && $type->normalize($v) === null && $fail("Isto não parece uma chave do tipo {$type->label()}. Exemplo: {$type->example()}.");
            }],
            'pix_holder' => ['nullable', 'required_with:pix_key', 'string', 'max:60'],
            'pix_whatsapp' => ['nullable', 'required_with:pix_key', 'string', 'max:20', fn ($a, $v, $fail) => trim($this->pix_key) === '' || Customer::isValidPhone($v) ? null : $fail('Telefone inválido. Use DDD + número.')],
        ];
    }

    protected function pixMessages(): array
    {
        return [
            'pix_holder.required_with' => 'Informe o nome do titular: o cliente confere antes de pagar.',
            'pix_whatsapp.required_with' => 'Informe o WhatsApp que recebe os comprovantes.',
        ];
    }

    protected function pixAttributes(): array
    {
        return [
            'pix_key_type' => 'tipo da chave',
            'pix_key' => 'chave Pix',
            'pix_holder' => 'nome do titular',
            'pix_whatsapp' => 'WhatsApp dos comprovantes',
        ];
    }

    /** @return array<string, string> configurações a gravar; vazio para quem nunca cadastrou uma chave */
    protected function pixValues(): array
    {
        if (trim($this->pix_key) === '' && ! Setting::read(PixAccount::KEY)) {
            return [];
        }

        $type = PixKeyType::from($this->pix_key_type);

        return [
            PixAccount::TYPE => $type->value,
            PixAccount::KEY => (string) $type->normalize($this->pix_key),
            PixAccount::HOLDER => trim($this->pix_holder),
            PixAccount::WHATSAPP => Customer::normalizePhone($this->pix_whatsapp),
        ];
    }

    protected function pixType(): PixKeyType
    {
        return PixKeyType::tryFrom($this->pix_key_type) ?? PixKeyType::Phone;
    }
}
