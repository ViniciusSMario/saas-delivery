<?php

namespace App\Modules\Menu;

use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Preço promocional de um produto: um valor fixo ou uma porcentagem de desconto, o tempo todo ou só
 * em alguns dias e horários, até uma data ou sem prazo. Vale no cardápio, nas mesas e no PDV.
 * Porcentagem serve também para produto com tamanhos: o desconto cai sobre cada um.
 */
final readonly class PromoPrice
{
    /** @param  ?string  $until  último dia (AAAA-MM-DD), inclusive */
    private function __construct(public ?int $cents, public ?int $percent, public ?MenuHours $hours, public ?string $until)
    {
    }

    /** Como está no banco; null quando não há promoção. */
    public static function fromArray(?array $promo): ?self
    {
        $cents = (int) ($promo['cents'] ?? 0) ?: null;
        $percent = (int) ($promo['percent'] ?? 0) ?: null;

        return $cents || $percent
            ? new self($cents, $cents ? null : $percent, MenuHours::fromArray($promo['hours'] ?? null), ($promo['until'] ?? null) ?: null)
            : null;
    }

    /** @return array{cents: ?int, percent: ?int, hours: ?array, until: ?string} */
    public function toArray(): array
    {
        return ['cents' => $this->cents, 'percent' => $this->percent, 'hours' => $this->hours?->toArray(), 'until' => $this->until];
    }

    /** @param  ?CarbonImmutable  $moment  no fuso do restaurante; null = agora */
    public function isOn(?CarbonImmutable $moment = null): bool
    {
        if (! $this->hours && ! $this->until) {
            return true;
        }

        $moment ??= MenuHours::now();

        return ! $this->hasEnded($moment) && (! $this->hours || $this->hours->includes($moment));
    }

    public function hasEnded(?CarbonImmutable $moment = null): bool
    {
        return $this->until !== null && ($moment ?? MenuHours::now())->toDateString() > $this->until;
    }

    /** Preço com a promoção, sem olhar o horário. Nunca passa do preço normal. */
    public function apply(Money $regular): Money
    {
        $price = $this->cents ? Money::cents($this->cents) : Money::cents((int) round($regular->cents * (100 - $this->percent) / 100));

        return $price->greaterThan($regular) ? $regular : $price;
    }

    /** "seg a sex, das 17:00 às 19:00, até 10/01"; null quando vale sempre. */
    public function when(): ?string
    {
        return implode(', ', array_filter([
            $this->hours?->label(),
            $this->until ? 'até '.CarbonImmutable::parse($this->until)->format('d/m') : null,
        ])) ?: null;
    }

    /** "20% de desconto, até 10/01" ou "por R$ 29,90". */
    public function label(): string
    {
        return ($this->cents ? 'por '.Money::cents($this->cents)->format() : "{$this->percent}% de desconto").($this->when() ? ', '.$this->when() : '');
    }
}
