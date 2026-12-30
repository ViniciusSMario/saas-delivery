<?php

namespace App\Livewire\Tenant\Establishment;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Audit;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\Models\SpecialHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** Feriados e folgas: dias em que o restaurante fecha ou abre em outro horário. Salva na hora. */
class SpecialDays extends Component
{
    use Toasts;

    /** Período mais longo de uma vez (férias coletivas). */
    public const MAX_DAYS = 60;

    public string $date = '';

    public string $until = '';

    /** @var 'closed'|'hours' */
    public string $kind = 'closed';

    public string $opensAt = '';

    public string $closesAt = '';

    public string $note = '';

    public function add(): void
    {
        $this->authorize('establishment.manage');
        $today = $this->today();

        $this->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->addYears(2)->toDateString()],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'kind' => ['required', 'in:closed,hours'],
            'opensAt' => ['nullable', 'required_if:kind,hours', 'date_format:H:i'],
            'closesAt' => ['nullable', 'required_if:kind,hours', 'date_format:H:i', 'different:opensAt'],
            'note' => ['nullable', 'string', 'max:60'],
        ], [
            'date.required' => 'Escolha a data.',
            'date.after_or_equal' => 'Escolha uma data de hoje em diante.',
            'date.before' => 'Escolha uma data mais próxima.',
            'until.after_or_equal' => 'O último dia não pode ser antes do primeiro.',
            'opensAt.required_if' => 'Informe a que horas abre.',
            'closesAt.required_if' => 'Informe a que horas fecha.',
            'closesAt.different' => 'A hora de fechar precisa ser diferente da de abrir.',
        ]);

        $from = CarbonImmutable::parse($this->date);
        $to = $this->until !== '' ? CarbonImmutable::parse($this->until) : $from;

        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $this->addError('until', 'Cadastre até '.self::MAX_DAYS.' dias por vez.');

            return;
        }

        $closed = $this->kind === 'closed';
        $values = [
            'is_closed' => $closed,
            'opens_at' => $closed ? null : $this->opensAt,
            'closes_at' => $closed ? null : $this->closesAt,
            'note' => trim($this->note) ?: null,
        ];

        DB::connection('tenant')->transaction(function () use ($from, $to, $values) {
            for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
                // Mesma data de novo: vale o que foi dito por último.
                SpecialHour::updateOrCreate(['date' => $day->toDateString()], $values);
            }

            $this->audit($from, $to, ($values['is_closed'] ? 'fechado' : "{$values['opens_at']} às {$values['closes_at']}").($values['note'] ? " ({$values['note']})" : ''));
        });

        $this->reset('date', 'until', 'kind', 'opensAt', 'closesAt', 'note');
        $this->toast('Data salva. O cardápio já mostra.');
    }

    public function remove(string $from, string $to): void
    {
        $this->authorize('establishment.manage');

        [$first, $last] = [CarbonImmutable::createFromFormat('!Y-m-d', $from), CarbonImmutable::createFromFormat('!Y-m-d', $to)];

        if (SpecialHour::whereBetween('date', [$first->toDateString(), $last->toDateString()])->delete()) {
            $this->audit($first, $last, 'volta ao horário da semana');
            $this->toast('Data removida. Volta a valer o horário da semana.');
        }
    }

    private function audit(CarbonImmutable $from, CarbonImmutable $to, string $what): void
    {
        $days = $from->equalTo($to) ? $from->format('d/m/Y') : $from->format('d/m/Y').' a '.$to->format('d/m/Y');
        Audit::record('opening_hours.updated', null, [$days => $what]);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(Setting::read('timezone', 'America/Sao_Paulo'))->startOfDay();
    }

    public function render()
    {
        return view('livewire.tenant.establishment.special-days', [
            'periods' => SpecialHour::periods($this->today()),
            'min' => $this->today()->toDateString(),
        ]);
    }
}
