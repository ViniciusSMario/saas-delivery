<?php

namespace App\Modules\Orders;

use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\OpeningSchedule;
use App\Modules\Orders\Enums\Fulfillment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Pedido agendado: o cliente escolhe o dia e a hora em que quer receber ou retirar, mesmo com o
 * restaurante fechado ou com os pedidos pausados. Os horários saem do funcionamento (com feriados),
 * de meia em meia hora, já descontado o tempo de preparo.
 */
class OrderSchedule
{
    public const SETTING = 'accepts_scheduled_orders';

    public const DAYS_SETTING = 'schedule_days';

    public const DAYS_DEFAULT = 3;

    /** Com quantos dias de antecedência dá para agendar. */
    public const DAYS = [0 => 'Só para o mesmo dia', 1 => 'Até o dia seguinte', 3 => 'Até 3 dias antes', 7 => 'Até 7 dias antes', 15 => 'Até 15 dias antes', 30 => 'Até 30 dias antes'];

    private const STEP_MINUTES = 30;

    public static function switchedOn(): bool
    {
        return (bool) Setting::read(self::SETTING, false);
    }

    public static function enabled(): bool
    {
        return self::switchedOn() && Setting::read('accepts_online_orders', true);
    }

    public static function maxDays(): int
    {
        return max(0, (int) Setting::read(self::DAYS_SETTING, self::DAYS_DEFAULT));
    }

    /**
     * Horários livres, por dia; vazio quando não dá para agendar.
     *
     * @return list<array{date: string, label: string, times: list<string>}>
     */
    public static function days(Fulfillment $fulfillment): array
    {
        $now = self::now();

        return collect(self::enabled() ? self::moments($fulfillment, $now) : [])
            ->groupBy(fn (CarbonImmutable $moment) => $moment->toDateString())
            ->map(fn ($moments, string $date) => [
                'date' => $date,
                'label' => Str::ucfirst(self::dayLabel($moments[0], $now)).(self::daysAhead($moments[0], $now) < 2 ? $moments[0]->format(', d/m') : ''),
                'times' => $moments->map(fn (CarbonImmutable $moment) => $moment->format('H:i'))->values()->all(),
            ])
            ->values()
            ->all();
    }

    /** O horário escolhido na sacola, se ainda estiver livre. */
    public static function pick(string $choice, Fulfillment $fulfillment): ?CarbonImmutable
    {
        $moment = self::moment($choice);

        return $moment && self::enabled()
            ? collect(self::moments($fulfillment, self::now()))->first(fn (CarbonImmutable $free) => $free->equalTo($moment))
            : null;
    }

    /** "2026-10-10T19:00", no fuso do restaurante. Vem do navegador: qualquer coisa pode chegar. */
    public static function moment(mixed $choice): ?CarbonImmutable
    {
        return is_string($choice) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])T([01]\d|2[0-3]):[0-5]\d$/', $choice)
            ? CarbonImmutable::parse($choice, self::timezone())
            : null;
    }

    /** "hoje às 19:00", "amanhã às 12:00", "sexta, 02/01 às 19:00". */
    public static function label(CarbonInterface $moment): string
    {
        $at = CarbonImmutable::parse($moment)->timezone(self::timezone());

        return self::dayLabel($at, self::now()).$at->format(' \à\s H:i');
    }

    /** O mesmo com a data por extenso: para papel e mensagem, que são lidos em outro dia. */
    public static function dateLabel(CarbonInterface $moment): string
    {
        $at = CarbonImmutable::parse($moment)->timezone(self::timezone());

        return self::weekday($at).$at->format(', d/m \à\s H:i');
    }

    /** @return list<CarbonImmutable> */
    private static function moments(Fulfillment $fulfillment, CarbonImmutable $now): array
    {
        $schedule = OpeningSchedule::load();
        $lead = OrderEta::lead($fulfillment);
        // Pausado: só depois da pausa. Na hora do sufoco, o tempo extra conta para hoje.
        $earliest = $now->max(RushMode::pausedUntil()?->timezone($now->timezone) ?? $now)->addMinutes($lead + RushMode::extraMinutes());
        $moments = [];

        // Desde ontem: o turno que virou a madrugada ainda está valendo.
        for ($i = -1; $i <= self::maxDays(); $i++) {
            $day = $now->startOfDay()->addDays($i);

            if (! $shift = $schedule->shiftOn($day)) {
                continue;
            }

            $opens = $day->setTimeFromTimeString($shift[0]);
            $closes = $day->setTimeFromTimeString($shift[1]);
            $closes = $closes->lessThanOrEqualTo($opens) ? $closes->addDay() : $closes;

            for ($moment = self::roundUp($opens->addMinutes($lead)->max($earliest)); $moment->lessThanOrEqualTo($closes); $moment = $moment->addMinutes(self::STEP_MINUTES)) {
                $moments[$moment->getTimestamp()] = $moment;
            }
        }

        ksort($moments);

        return array_values($moments);
    }

    private static function roundUp(CarbonImmutable $moment): CarbonImmutable
    {
        $step = self::STEP_MINUTES * 60;

        return $moment->setTimestamp((int) (ceil($moment->getTimestamp() / $step) * $step));
    }

    private static function dayLabel(CarbonImmutable $moment, CarbonImmutable $now): string
    {
        return match (self::daysAhead($moment, $now)) {
            0 => 'hoje',
            1 => 'amanhã',
            default => self::weekday($moment).$moment->format(', d/m'),
        };
    }

    private static function daysAhead(CarbonImmutable $moment, CarbonImmutable $now): int
    {
        return (int) round($now->startOfDay()->diffInDays($moment->startOfDay()));
    }

    private static function weekday(CarbonImmutable $moment): string
    {
        return mb_strtolower(OpeningHour::WEEKDAYS[$moment->dayOfWeek]);
    }

    private static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    private static function timezone(): string
    {
        return Setting::read('timezone', 'America/Sao_Paulo');
    }
}
