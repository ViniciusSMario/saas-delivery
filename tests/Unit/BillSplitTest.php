<?php

use App\Modules\Tables\BillSplit;
use App\Support\Money;

function bill(array $items): Illuminate\Support\Collection
{
    return collect($items)->map(fn (string $total) => ['total' => Money::parse($total)]);
}

function reais(array $shares): array
{
    return array_map(fn (Money $share) => $share->decimal(), $shares);
}

it('divide por igual sem perder centavo', function () {
    expect(reais(BillSplit::between(3)->shares(bill(['pizza' => '100']), Money::parse('100'))))->toBe([1 => '33,34', 2 => '33,33', 3 => '33,33'])
        ->and(BillSplit::between(1)->people)->toBe(2)->and(BillSplit::between(99)->people)->toBe(20);
});

it('cada um paga o que consumiu, com a taxa na proporção', function () {
    $items = bill(['picanha' => '80', 'salada' => '20']);
    $split = BillSplit::between(2)->toggle('picanha', 1, 1)->toggle('salada', 2, 1);
    expect(reais($split->shares($items, Money::parse('110'))))->toBe([1 => '88,00', 2 => '22,00']);
});

it('reparte o item dividido e as unidades de cada um; sem ninguém marcado, é de todos', function () {
    // Pizza de 60 entre 1 e 2; de 3 chopes (30), a pessoa 3 tomou dois e a 1 tomou um; couvert de todos.
    $items = bill(['pizza' => '60', 'chope' => '30', 'couvert' => '9']);
    $split = BillSplit::between(3)->toggle('pizza', 1, 1)->toggle('pizza', 2, 1)->toggle('chope', 1, 3)->toggle('chope', 3, 3)->toggle('chope', 3, 3);
    expect($split->marks('chope', 3))->toBe(2)
        ->and(reais($split->shares($items, Money::parse('99'))))->toBe([1 => '43,00', 2 => '33,00', 3 => '23,00']);
});

it('o toque depois da última unidade desmarca', function () {
    $split = BillSplit::between(2)->toggle('chope', 1, 2)->toggle('chope', 1, 2);
    expect($split->marks('chope', 1))->toBe(2)->and($split->toggle('chope', 1, 2)->picks)->toBe([])->and($split->toggle('chope', 9, 2)->picks)->toBe($split->picks);
});

it('tirar uma pessoa tira o que estava marcado para ela', function () {
    $split = BillSplit::between(3)->withName(1, ' Ana ')->withName(3, 'Rui')->toggle('pizza', 3, 1)->toggle('suco', 1, 1)->withPeople(2);
    expect($split->toArray())->toBe(['people' => 2, 'names' => [1 => 'Ana'], 'picks' => ['suco' => [1 => 1]], 'paid' => []])
        ->and(BillSplit::fromArray(json_decode(json_encode($split->toArray()), true)))->toEqual($split)
        ->and($split->label(1))->toBe('Ana')->and($split->label(2))->toBe('Pessoa 2')->and($split->withName(1, '')->names)->toBe([]);
});

it('muitos itens pequenos não pesam sempre para a mesma pessoa', function () {
    $items = bill(array_fill_keys(array_map(fn ($i) => "i{$i}", range(1, 30)), '0,10'));
    expect(reais(BillSplit::between(3)->shares($items, Money::parse('3'))))->toBe([1 => '1,00', 2 => '1,00', 3 => '1,00']);
});

it('quem já pagou sai da conta e o que falta divide entre os outros', function () {
    $items = bill(['pizza' => '90']);
    $split = BillSplit::between(3)->withPaid(1, 77);
    expect(reais($split->shares($items, Money::parse('60'))))->toBe([2 => '30,00', 3 => '30,00'])
        ->and($split->withPeople(2)->withPaid(2, 78)->shares($items, Money::parse('0')))->toBe([])
        // Não dá para tirar da conta quem já pagou; estornar devolve a pessoa.
        ->and(BillSplit::between(4)->withPaid(4, 80)->withPeople(2)->people)->toBe(4)
        ->and($split->withoutPaid(77)->hasPaid(1))->toBeFalse()->and($split->withoutPicks()->hasPaid(1))->toBeTrue();
});
