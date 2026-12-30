<?php

namespace App\Livewire\Tenant\Concerns;

use App\Modules\Menu\MenuHours;
use App\Modules\Menu\PromoPrice;
use App\Support\Money;

/** Campos do preço promocional no formulário do produto. */
trait EditsPromoPrice
{
    public bool $promoOn = false;

    /** price | percent. Produto com tamanhos só aceita porcentagem. */
    public string $promoKind = 'price';

    public string $promoPrice = '';

    public string $promoPercent = '';

    /** @var list<int|string> 0 = domingo ... 6 = sábado; vazio = todos os dias */
    public array $promoDays = [];

    public string $promoFrom = '';

    public string $promoTo = '';

    public string $promoUntil = '';

    protected function fillPromoPrice(?PromoPrice $promo): void
    {
        $this->promoOn = $promo !== null;
        $this->promoKind = $promo?->percent ? 'percent' : 'price';
        $this->promoPrice = $promo?->cents ? Money::cents($promo->cents)->decimal() : '';
        $this->promoPercent = (string) ($promo?->percent ?? '');
        $this->promoDays = array_map('strval', $promo?->hours->days ?? []);
        $this->promoFrom = $promo?->hours?->from ?? '';
        $this->promoTo = $promo?->hours?->until ?? '';
        $this->promoUntil = $promo?->until ?? '';
    }

    protected function promoByPercent(): bool
    {
        return $this->promoKind === 'percent' || $this->soldBySize();
    }

    /** O produto tem um preço por tamanho? */
    abstract protected function soldBySize(): bool;

    protected function promoPriceRules(): array
    {
        if (! $this->promoOn) {
            return [];
        }

        return [
            'promoPercent' => $this->promoByPercent() ? ['required', 'integer', 'between:1,95'] : ['nullable'],
            'promoPrice' => $this->promoByPercent() ? ['nullable'] : ['required', function ($attr, $value, $fail) {
                if (! Money::isValid($value) || Money::parse($value)->cents <= 0) {
                    $fail('Informe um preço válido, ex.: 29,90.');
                } elseif (Money::isValid($this->price) && ! Money::parse($this->price)->greaterThan(Money::parse($value))) {
                    $fail('O preço promocional precisa ser menor que o normal.');
                }
            }],
            'promoDays' => ['array'],
            'promoDays.*' => ['integer', 'between:0,6'],
            'promoFrom' => ['nullable', 'required_with:promoTo', 'date_format:H:i'],
            'promoTo' => ['nullable', 'required_with:promoFrom', 'date_format:H:i', 'different:promoFrom'],
            'promoUntil' => ['nullable', 'date_format:Y-m-d', fn ($attr, $value, $fail) => $value < MenuHours::now()->toDateString()
                ? $fail('Esta data já passou. Escolha outra ou desligue a promoção.') : null],
        ];
    }

    protected function promoPriceMessages(): array
    {
        return [
            'promoPrice.required' => 'Informe o preço promocional.',
            'promoPercent.required' => 'Informe o desconto.',
            'promoPercent.integer' => 'Informe um número inteiro, ex.: 20.',
            'promoPercent.between' => 'O desconto vai de 1% a 95%.',
            'promoFrom.required_with' => 'Informe a partir de que horas.',
            'promoTo.required_with' => 'Informe até que horas.',
            'promoTo.different' => 'O fim precisa ser diferente do começo.',
        ];
    }

    /** Para a coluna promo. */
    protected function promoPriceData(): ?array
    {
        return $this->promoOn ? PromoPrice::fromArray([
            'cents' => $this->promoByPercent() ? null : Money::parse($this->promoPrice)->cents,
            'percent' => $this->promoByPercent() ? (int) $this->promoPercent : null,
            'hours' => ['days' => $this->promoDays, 'from' => $this->promoFrom, 'until' => $this->promoTo],
            'until' => $this->promoUntil,
        ])?->toArray() : null;
    }
}
