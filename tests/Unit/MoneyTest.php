<?php

use App\Support\Money;

it('converte o que se digita num campo de preço', function (string|int $input, int $cents) {
    expect(Money::parse($input)->cents)->toBe($cents);
})->with([
    ['39,90', 3990],
    ['39,9', 3990],
    ['39', 3900],
    ['1.234,56', 123456],
    ['1.234', 123400],
    ['12.5', 1250],
    ['R$ 9,90', 990],
    ['0,05', 5],
    [7, 700],
    ['', 0],
]);

it('recusa valores inválidos', function (string $input) {
    expect(Money::isValid($input))->toBeFalse();
})->with(['abc', '1,234,56', '12,345', '1.23.4', '--1']);

it('formata em reais', function () {
    expect(Money::cents(123456)->format())->toBe('R$ 1.234,56')
        ->and(Money::cents(5)->decimal())->toBe('0,05')
        ->and(Money::cents(-990)->format())->toBe('-R$ 9,90');
});

it('soma, subtrai e multiplica sem ponto flutuante', function () {
    $a = Money::parse('0,10');
    $total = $a->add(Money::parse('0,20'));

    expect($total->cents)->toBe(30)
        ->and(Money::parse('19,99')->multiply(3)->cents)->toBe(5997)
        ->and(Money::parse('10')->subtract(Money::parse('2,50'))->format())->toBe('R$ 7,50');
});

it('divide na proporção sem perder nem criar centavo', function () {
    $cents = fn (array $parts) => array_map(fn (Money $part) => $part->cents, $parts);

    expect($cents(Money::cents(100)->split([1, 1, 1])))->toBe([34, 33, 33])
        ->and($cents(Money::cents(4500)->split(['pizza' => 4000, 'refri' => 1000])))->toBe(['pizza' => 3600, 'refri' => 900])
        ->and($cents(Money::cents(5)->split([0, 0])))->toBe([3, 2])
        ->and($cents(Money::zero()->split([3, 7])))->toBe([0, 0]);

    mt_srand(7);
    foreach (range(1, 500) as $round) {
        $weights = array_map(fn () => mt_rand(0, 9999), range(1, mt_rand(1, 12)));
        $total = mt_rand(0, array_sum($weights));
        $parts = $cents(Money::cents($total)->split($weights));

        // Soma exata, e um desconto que cabe no todo cabe em cada parte.
        expect(array_sum($parts))->toBe($total);
        foreach ($parts as $i => $part) {
            expect($part)->toBeLessThanOrEqual($weights[$i])->toBeGreaterThanOrEqual(0);
        }
    }
});

it('não divide sem pesos nem com valor negativo', function (int $value, array $weights) {
    Money::cents($value)->split($weights);
})->with([[100, []], [-1, [1]], [100, [1, -1]]])->throws(InvalidArgumentException::class);
