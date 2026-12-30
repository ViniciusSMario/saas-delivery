<?php

namespace App\Modules\Establishment\Models;

use App\Tenancy\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Dia que foge do horário da semana: feriado, folga, férias ou horário reduzido. */
class SpecialHour extends TenantModel
{
    protected $fillable = ['date', 'is_closed', 'opens_at', 'closes_at', 'note'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date:Y-m-d', 'is_closed' => 'boolean'];
    }

    public function hours(): string
    {
        return $this->is_closed || ! $this->opens_at
            ? 'Fechado'
            : substr($this->opens_at, 0, 5).' às '.substr($this->closes_at, 0, 5);
    }

    /**
     * Datas a partir de $from, com os dias seguidos e iguais juntos (férias viram uma linha só).
     *
     * @return Collection<int, array{from: CarbonImmutable, to: CarbonImmutable, label: string, hours: string, note: ?string}>
     */
    public static function periods(CarbonImmutable $from, ?CarbonImmutable $until = null): Collection
    {
        $days = self::query()
            ->where('date', '>=', $from->toDateString())
            ->when($until, fn ($query) => $query->where('date', '<=', $until->toDateString()))
            ->orderBy('date')
            ->get();
        $periods = [];

        foreach ($days as $day) {
            $last = array_key_last($periods);

            if ($last !== null
                && $periods[$last]['to']->addDay()->isSameDay($day->date)
                && $periods[$last]['hours'] === $day->hours()
                && $periods[$last]['note'] === $day->note) {
                $periods[$last]['to'] = $day->date;

                continue;
            }

            $periods[] = ['from' => $day->date, 'to' => $day->date, 'hours' => $day->hours(), 'note' => $day->note];
        }

        return collect($periods)->map(fn (array $period) => [
            ...$period,
            'label' => $period['from']->equalTo($period['to'])
                ? $period['from']->format('d/m').' ('.mb_strtolower(OpeningHour::WEEKDAYS[$period['from']->dayOfWeek]).')'
                : $period['from']->format('d/m').' a '.$period['to']->format('d/m'),
        ]);
    }
}
