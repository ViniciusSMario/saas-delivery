<?php

namespace App\Livewire\Tenant\Concerns;

use App\Modules\Menu\MenuHours;

/** Campos "Vender só em alguns dias ou horários" (produto, categoria e combo). */
trait EditsMenuHours
{
    public bool $limitHours = false;

    /** @var list<int|string> 0 = domingo ... 6 = sábado; vazio = todos os dias */
    public array $hoursDays = [];

    public string $hoursFrom = '';

    public string $hoursUntil = '';

    protected function fillMenuHours(?MenuHours $hours): void
    {
        $this->limitHours = $hours !== null;
        $this->hoursDays = array_map('strval', $hours?->days ?? []);
        $this->hoursFrom = $hours?->from ?? '';
        $this->hoursUntil = $hours?->until ?? '';
    }

    protected function menuHoursRules(): array
    {
        if (! $this->limitHours) {
            return [];
        }

        return [
            'hoursDays' => ['array', fn ($attr, $value, $fail) => $value === [] && $this->hoursFrom === '' && $this->hoursUntil === ''
                ? $fail('Marque os dias ou informe o horário.')
                : null],
            'hoursDays.*' => ['integer', 'between:0,6'],
            'hoursFrom' => ['nullable', 'required_with:hoursUntil', 'date_format:H:i'],
            'hoursUntil' => ['nullable', 'required_with:hoursFrom', 'date_format:H:i', 'different:hoursFrom'],
        ];
    }

    protected function menuHoursMessages(): array
    {
        return [
            'hoursFrom.required_with' => 'Informe a partir de que horas.',
            'hoursUntil.required_with' => 'Informe até que horas.',
            'hoursUntil.different' => 'O fim precisa ser diferente do começo.',
        ];
    }

    /** @return array{days: list<int>, from: ?string, until: ?string}|null para a coluna menu_hours */
    protected function menuHoursData(): ?array
    {
        return $this->limitHours
            ? MenuHours::fromArray(['days' => $this->hoursDays, 'from' => $this->hoursFrom, 'until' => $this->hoursUntil])?->toArray()
            : null;
    }
}
