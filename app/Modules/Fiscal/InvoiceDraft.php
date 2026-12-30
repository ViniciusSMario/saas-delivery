<?php

namespace App\Modules\Fiscal;

use App\Support\Money;

/** A nota de uma venda como ela iria para a SEFAZ, com o que falta para isso. Não é gravada. */
final class InvoiceDraft
{
    /** @var list<InvoiceLine> */
    public array $lines = [];

    /** @var list<array{code: string, label: string, amount: Money}> */
    public array $payments = [];

    /** @var array<string, ?string> endereço de entrega: street, number, complement, district, zip_code, city, state, city_code */
    public array $address = [];

    /** @var list<array{message: string, details: list<string>, fix: ?string}> o que impede a nota; fix é a tela que resolve */
    public array $problems = [];

    /** @var list<array{message: string, details: list<string>}> o que o contador precisa confirmar */
    public array $notices = [];

    public function __construct(
        public readonly ?string $cpf,
        public readonly ?string $customerName,
        public readonly bool $isDelivery,
    ) {}

    /** @param  iterable<string>  $details */
    public function problem(string $message, ?string $fix = null, iterable $details = []): void
    {
        $this->problems[] = ['message' => $message, 'details' => [...$details], 'fix' => $fix];
    }

    /** @param  iterable<string>  $details */
    public function notice(string $message, iterable $details = []): void
    {
        $this->notices[] = ['message' => $message, 'details' => [...$details]];
    }

    public function gross(): Money
    {
        return $this->sum(fn (InvoiceLine $line) => $line->gross);
    }

    public function discount(): Money
    {
        return $this->sum(fn (InvoiceLine $line) => $line->discount);
    }

    public function freight(): Money
    {
        return $this->sum(fn (InvoiceLine $line) => $line->freight);
    }

    public function total(): Money
    {
        return $this->sum(fn (InvoiceLine $line) => $line->total());
    }

    private function sum(callable $value): Money
    {
        return array_reduce($this->lines, fn (Money $sum, InvoiceLine $line) => $sum->add($value($line)), Money::zero());
    }
}
