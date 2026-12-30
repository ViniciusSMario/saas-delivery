<?php

namespace App\Modules\Menu;

use App\Modules\Establishment\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Dias e horário em que o cliente pode pedir um item (prato do almoço, feijoada de sábado).
 * Vale para o cardápio online e o pedido pela mesa; a equipe vende a qualquer hora.
 * Fim antes do começo (ex.: 22:00 às 02:00) vira a madrugada do dia seguinte.
 */
final readonly class MenuHours
{
    private const SHORT = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 0 => 'dom'];

    private const LONG = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 0 => 'domingo'];

    /** @param  list<int>  $days  0 = domingo ... 6 = sábado, na ordem da semana (segunda primeiro); vazio = todos */
    private function __construct(public array $days, public ?string $from, public ?string $until)
    {
    }

    /** Como está no banco; null quando não há limite nenhum. */
    public static function fromArray(?array $hours): ?self
    {
        $chosen = array_map('intval', $hours['days'] ?? []);
        $days = array_values(array_filter(array_keys(self::SHORT), fn (int $day) => in_array($day, $chosen, true)));
        $days = count($days) === 7 ? [] : $days;
        [$from, $until] = ! empty($hours['from']) && ! empty($hours['until']) ? [$hours['from'], $hours['until']] : [null, null];

        return $days === [] && ! $from ? null : new self($days, $from, $until);
    }

    /** @return array{days: list<int>, from: ?string, until: ?string} */
    public function toArray(): array
    {
        return ['days' => $this->days, 'from' => $this->from, 'until' => $this->until];
    }

    /** Agora, no fuso do restaurante. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(Setting::read('timezone', 'America/Sao_Paulo'));
    }

    public function includes(CarbonImmutable $moment): bool
    {
        if (! $this->from) {
            return $this->onDay($moment);
        }

        $time = $moment->format('H:i');

        if ($this->until > $this->from) {
            return $this->onDay($moment) && $time >= $this->from && $time < $this->until;
        }

        return ($this->onDay($moment) && $time >= $this->from) || ($this->onDay($moment->subDay()) && $time < $this->until);
    }

    /** "seg a sex, das 11:00 às 15:00", "sáb e dom", "sábado", "das 18:00 às 23:00". */
    public function label(): string
    {
        return implode(', ', array_filter([
            $this->daysLabel(),
            $this->from ? "das {$this->from} às {$this->until}" : null,
        ]));
    }

    private function onDay(CarbonImmutable $moment): bool
    {
        return $this->days === [] || in_array($moment->dayOfWeek, $this->days, true);
    }

    private function daysLabel(): ?string
    {
        if ($this->days === []) {
            return null;
        }

        if (count($this->days) === 1) {
            return self::LONG[$this->days[0]];
        }

        $order = array_keys(self::SHORT);
        $first = array_search($this->days[0], $order, true);

        // Três dias ou mais seguidos: "ter a sex".
        if (count($this->days) > 2 && $this->days === array_slice($order, $first, count($this->days))) {
            return self::SHORT[$this->days[0]].' a '.self::SHORT[$this->days[array_key_last($this->days)]];
        }

        $names = array_map(fn (int $day) => self::SHORT[$day], $this->days);
        $last = array_pop($names);

        return implode(', ', $names).' e '.$last;
    }
}
