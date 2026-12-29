<?php

namespace App\Modules\Fiscal;

use App\Modules\Fiscal\Models\FiscalProfile;
use App\Support\Money;

/** Um item da nota. Os valores são da linha inteira, já com a quantidade. */
final class InvoiceLine
{
    public Money $discount;

    public Money $freight;

    /** @param  list<string>  $extras  adicionais que entram no preço do produto */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public int $quantity,
        public Money $gross,
        public readonly ?FiscalProfile $profile,
        public readonly array $extras = [],
        public readonly ?string $combo = null,
        public readonly bool $isServiceFee = false,
    ) {
        $this->discount = Money::zero();
        $this->freight = Money::zero();
    }

    public function total(): Money
    {
        return $this->gross->subtract($this->discount)->add($this->freight);
    }

    /** Parte de um combo pode não ter preço exato em centavos (ex.: R$ 10,00 ÷ 3): a nota aceita mais casas. */
    public function unitPrice(): string
    {
        return $this->gross->cents % $this->quantity === 0
            ? Money::cents(intdiv($this->gross->cents, $this->quantity))->format()
            : 'R$ '.number_format($this->gross->cents / 100 / $this->quantity, 4, ',', '.');
    }

    /** Linhas com a mesma chave são o mesmo item pelo mesmo preço e viram uma só. */
    public function key(): string
    {
        return json_encode([$this->code, $this->name, $this->extras, $this->combo, $this->profile?->id, $this->unitPrice()]);
    }

    public function merge(self $other): void
    {
        $this->quantity += $other->quantity;
        $this->gross = $this->gross->add($other->gross);
    }
}
