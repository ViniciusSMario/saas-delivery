<?php

use App\Modules\Menu\MenuHours;
use Carbon\CarbonImmutable;

it('escreve os dias do jeito que se fala', function (array $hours, ?string $label) {
    expect(MenuHours::fromArray($hours)?->label())->toBe($label);
})->with([
    'semana' => [['days' => [5, 1, 2, 3, 4], 'from' => '11:00', 'until' => '15:00'], 'seg a sex, das 11:00 às 15:00'],
    'fim de semana' => [['days' => ['0', '6']], 'sáb e dom'],
    'sexta a domingo' => [['days' => [0, 5, 6]], 'sex a dom'],
    'um dia' => [['days' => [6]], 'sábado'],
    'salteado' => [['days' => [1, 3, 5]], 'seg, qua e sex'],
    'só o horário' => [['days' => [], 'from' => '18:00', 'until' => '23:00'], 'das 18:00 às 23:00'],
    'todos os dias, com horário' => [['days' => range(0, 6), 'from' => '18:00', 'until' => '23:00'], 'das 18:00 às 23:00'],
    'nada' => [['days' => [], 'from' => null, 'until' => null], null],
    'todos os dias' => [['days' => range(0, 6)], null],
    'horário pela metade' => [['days' => [], 'from' => '18:00', 'until' => ''], null],
]);

// 2026-10-09 é sexta-feira.
it('sabe se está no horário', function (array $hours, string $moment, bool $in) {
    expect(MenuHours::fromArray($hours)->includes(CarbonImmutable::parse($moment)))->toBe($in);
})->with([
    [['days' => [5], 'from' => '11:00', 'until' => '15:00'], '2026-10-09 11:00', true],
    [['days' => [5], 'from' => '11:00', 'until' => '15:00'], '2026-10-09 15:00', false],
    [['days' => [5], 'from' => '11:00', 'until' => '15:00'], '2026-10-10 12:00', false],
    [['days' => [6]], '2026-10-10 23:59', true],
    [['days' => [6]], '2026-10-11 00:00', false],
    // Vira a madrugada: conta o dia em que começou.
    [['days' => [5], 'from' => '22:00', 'until' => '02:00'], '2026-10-10 01:59', true],
    [['days' => [5], 'from' => '22:00', 'until' => '02:00'], '2026-10-10 22:30', false],
    [['days' => [], 'from' => '22:00', 'until' => '02:00'], '2026-10-10 12:00', false],
]);
