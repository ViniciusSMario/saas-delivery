<?php

namespace App\Modules\Establishment;

use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\Models\SpecialHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Responde "está aberto agora?" e "quando abre?" a partir dos horários por dia da semana e das
 * datas especiais (feriado, folga), que valem no lugar do horário da semana.
 * Fechamento antes da abertura (ex.: 18:00 às 02:00) vira a madrugada do dia seguinte.
 */
class OpeningSchedule
{
    /** Até onde procurar a próxima abertura (férias longas incluídas). */
    private const LOOK_AHEAD_DAYS = 90;

    /**
     * @param  Collection<int, OpeningHour>  $hours  indexado por weekday
     * @param  ?Collection<string, SpecialHour>  $special  indexado por data (Y-m-d)
     */
    public function __construct(private readonly Collection $hours, private readonly ?Collection $special = null)
    {
    }

    public static function load(): self
    {
        return new self(
            OpeningHour::all()->keyBy('weekday'),
            // Desde anteontem, em UTC: cobre o turno de ontem que virou a madrugada, em qualquer fuso.
            SpecialHour::where('date', '>=', now()->subDays(2)->toDateString())->get()->keyBy(fn (SpecialHour $day) => $day->date->toDateString()),
        );
    }

    public static function isOpenNow(): bool
    {
        return self::load()->isOpenAt(CarbonImmutable::now(Setting::read('timezone', 'America/Sao_Paulo')));
    }

    public function specialOn(CarbonImmutable $day): ?SpecialHour
    {
        return $this->special?->get($day->toDateString());
    }

    /** @return array{0: string, 1: string}|null abertura e fechamento ("18:00", "02:00"); null = não abre nesse dia */
    public function shiftOn(CarbonImmutable $day): ?array
    {
        $hour = $this->specialOn($day) ?? $this->hours->get($day->dayOfWeek);

        return $hour && ! $hour->is_closed && $hour->opens_at && $hour->closes_at
            ? [substr($hour->opens_at, 0, 5), substr($hour->closes_at, 0, 5)]
            : null;
    }

    public function isOpenAt(CarbonImmutable $moment): bool
    {
        $time = $moment->format('H:i');

        // Turno de hoje.
        if ($today = $this->shiftOn($moment)) {
            [$opens, $closes] = $today;

            if ($closes > $opens ? ($time >= $opens && $time < $closes) : $time >= $opens) {
                return true;
            }
        }

        // Turno de ontem que atravessou a meia-noite.
        if ($yesterday = $this->shiftOn($moment->subDay())) {
            [$opens, $closes] = $yesterday;

            return $closes <= $opens && $time < $closes;
        }

        return false;
    }

    /** Próxima vez que abre depois deste momento; null se não há horário cadastrado. */
    public function nextOpening(CarbonImmutable $moment): ?CarbonImmutable
    {
        for ($i = 0; $i <= self::LOOK_AHEAD_DAYS; $i++) {
            $day = $moment->startOfDay()->addDays($i);
            $opens = ($shift = $this->shiftOn($day)) ? $day->setTimeFromTimeString($shift[0]) : null;

            if ($opens?->greaterThan($moment)) {
                return $opens;
            }
        }

        return null;
    }

    /** "hoje às 18:00", "amanhã às 11:00", "quinta às 18:00" ou "dia 05/01 às 11:00". */
    public function opensLabel(CarbonImmutable $moment): ?string
    {
        if (! $opens = $this->nextOpening($moment)) {
            return null;
        }

        $days = (int) $moment->startOfDay()->diffInDays($opens->startOfDay());

        return match (true) {
            $days === 0 => 'hoje',
            $days === 1 => 'amanhã',
            $days < 7 => mb_strtolower(OpeningHour::WEEKDAYS[$opens->dayOfWeek]),
            default => 'dia '.$opens->format('d/m'),
        }.' às '.$opens->format('H:i');
    }

    /** Para completar "Estamos fechados agora.": o motivo de hoje, se houver, e quando abre. */
    public function closedDetail(CarbonImmutable $moment): string
    {
        $special = $this->specialOn($moment);

        return implode(' ', array_filter([
            $special?->is_closed && $special->note ? "Hoje: {$special->note}." : null,
            ($opens = $this->opensLabel($moment)) ? "Abrimos {$opens}." : null,
        ]));
    }

    /** Texto curto ao lado de "Aberto agora" ou "Fechado agora". */
    public function statusLabel(CarbonImmutable $moment): string
    {
        $opens = $this->isOpenAt($moment) ? null : $this->opensLabel($moment);

        return $opens ? 'Abre '.$opens : $this->todayLabel($moment);
    }

    /** Texto curto para hoje: "Hoje: 18:00 às 02:00" ou "Fechado hoje". */
    public function todayLabel(CarbonImmutable $moment): string
    {
        $shift = $this->shiftOn($moment);

        return $shift ? "Hoje: {$shift[0]} às {$shift[1]}" : 'Fechado hoje';
    }

    /**
     * Semana começando na segunda. Com $moment, o dia de hoje mostra o que vale hoje mesmo
     * (feriado ou horário especial).
     *
     * @return list<array{weekday: int, label: string, hours: string, note: ?string}>
     */
    public function week(?CarbonImmutable $moment = null): array
    {
        $rows = [];

        foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday) {
            $special = $moment?->dayOfWeek === $weekday ? $this->specialOn($moment) : null;
            $hour = $this->hours->get($weekday);
            $rows[] = [
                'weekday' => $weekday,
                'label' => OpeningHour::WEEKDAYS[$weekday],
                'hours' => $special?->hours() ?? ((! $hour || $hour->is_closed || ! $hour->opens_at)
                    ? 'Fechado'
                    : substr($hour->opens_at, 0, 5).' às '.substr($hour->closes_at, 0, 5)),
                'note' => $special?->note,
            ];
        }

        return $rows;
    }
}
