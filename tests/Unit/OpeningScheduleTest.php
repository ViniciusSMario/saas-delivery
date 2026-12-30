<?php

use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\SpecialHour;
use App\Modules\Establishment\OpeningSchedule;
use Carbon\CarbonImmutable;

function schedule(array $days): OpeningSchedule
{
    return new OpeningSchedule(collect($days)->map(fn ($hours, $weekday) => new OpeningHour([
        'weekday' => $weekday,
        'is_closed' => $hours === null,
        'opens_at' => $hours[0] ?? null,
        'closes_at' => $hours[1] ?? null,
    ])));
}

// 2026-10-09 é sexta-feira (5).
it('abre e fecha no mesmo dia', function (string $moment, bool $open) {
    $s = schedule([5 => ['11:00', '15:00']]);

    expect($s->isOpenAt(CarbonImmutable::parse($moment)))->toBe($open);
})->with([
    ['2026-10-09 10:59', false],
    ['2026-10-09 11:00', true],
    ['2026-10-09 14:59', true],
    ['2026-10-09 15:00', false],
]);

it('atravessa a meia-noite (sexta 18h às 2h de sábado)', function (string $moment, bool $open) {
    $s = schedule([5 => ['18:00', '02:00'], 6 => null]);

    expect($s->isOpenAt(CarbonImmutable::parse($moment)))->toBe($open);
})->with([
    ['2026-10-09 17:59', false],
    ['2026-10-09 23:30', true],
    ['2026-10-10 01:59', true], // sábado de madrugada, ainda o turno de sexta
    ['2026-10-10 02:00', false],
    ['2026-10-10 20:00', false], // sábado fechado
]);

it('dia fechado ou sem cadastro fica fechado', function () {
    $s = schedule([5 => null]);

    expect($s->isOpenAt(CarbonImmutable::parse('2026-10-09 12:00')))->toBeFalse()
        ->and($s->isOpenAt(CarbonImmutable::parse('2026-10-11 12:00')))->toBeFalse()
        ->and($s->todayLabel(CarbonImmutable::parse('2026-10-09 12:00')))->toBe('Fechado hoje');
});

it('diz a próxima abertura do jeito que se fala', function (string $moment, ?string $label) {
    // Sexta e sábado à noite; segunda no almoço.
    $s = schedule([5 => ['18:00', '02:00'], 6 => ['18:00', '02:00'], 0 => null, 1 => ['11:00', '15:00']]);

    expect($s->opensLabel(CarbonImmutable::parse($moment)))->toBe($label);
})->with([
    ['2026-10-09 10:00', 'hoje às 18:00'],
    ['2026-10-10 03:00', 'hoje às 18:00'],
    ['2026-10-11 03:00', 'amanhã às 11:00'],
    ['2026-10-12 15:00', 'sexta às 18:00'],
    ['2026-10-12 10:59', 'hoje às 11:00'],
]);

it('sem horário cadastrado não promete quando abre', function () {
    $s = schedule([5 => null]);

    expect($s->opensLabel(CarbonImmutable::parse('2026-10-09 12:00')))->toBeNull()
        ->and($s->closedDetail(CarbonImmutable::parse('2026-10-09 12:00')))->toBe('')
        ->and($s->statusLabel(CarbonImmutable::parse('2026-10-09 12:00')))->toBe('Fechado hoje');
});

it('data especial vale no lugar do horário da semana, sem cortar a madrugada de ontem', function (string $moment, bool $open) {
    $special = collect(['2026-10-10' => new SpecialHour(['date' => '2026-10-10', 'is_closed' => true, 'note' => 'Folga']),
        '2026-10-11' => new SpecialHour(['date' => '2026-10-11', 'is_closed' => false, 'opens_at' => '12:00', 'closes_at' => '16:00'])]);
    $s = new OpeningSchedule(collect([5 => ['18:00', '02:00'], 6 => ['18:00', '02:00']])->map(fn ($h) => new OpeningHour(['is_closed' => false, 'opens_at' => $h[0], 'closes_at' => $h[1]])), $special);

    expect($s->isOpenAt(CarbonImmutable::parse($moment)))->toBe($open);
})->with([
    ['2026-10-10 01:00', true],  // turno de sexta, já na folga de sábado
    ['2026-10-10 20:00', false], // folga
    ['2026-10-11 01:00', false], // sábado não abriu, não há madrugada
    ['2026-10-11 13:00', true],  // domingo abre só nesse dia
    ['2026-10-17 20:00', true],  // sábado seguinte volta ao normal
]);

it('férias longas mostram a data da volta', function () {
    $special = collect(range(9, 25))->mapWithKeys(fn ($d) => [sprintf('2026-10-%02d', $d) => new SpecialHour(['date' => sprintf('2026-10-%02d', $d), 'is_closed' => true, 'note' => 'Férias'])]);
    $s = new OpeningSchedule(collect(range(0, 6))->map(fn () => new OpeningHour(['is_closed' => false, 'opens_at' => '18:00', 'closes_at' => '23:00'])), $special);

    expect($s->closedDetail(CarbonImmutable::parse('2026-10-09 19:00')))->toBe('Hoje: Férias. Abrimos dia 26/10 às 18:00.');
});
