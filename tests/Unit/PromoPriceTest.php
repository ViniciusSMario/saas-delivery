<?php

use App\Modules\Menu\PromoPrice;
use App\Support\Money;
use Carbon\CarbonImmutable;

it('aplica preço fixo ou porcentagem e nunca passa do preço normal', function () {
    $regular = Money::parse('39,90');
    expect(PromoPrice::fromArray(['cents' => 2990])->apply($regular)->decimal())->toBe('29,90')
        ->and(PromoPrice::fromArray(['percent' => 20])->apply($regular)->decimal())->toBe('31,92')
        ->and(PromoPrice::fromArray(['cents' => 5000])->apply($regular)->decimal())->toBe('39,90')
        ->and(PromoPrice::fromArray(['percent' => 15])->apply(Money::parse('0,33'))->cents)->toBe(28);
});

it('sem valor não é promoção', function () {
    expect(PromoPrice::fromArray(null))->toBeNull()->and(PromoPrice::fromArray(['cents' => 0, 'percent' => null]))->toBeNull();
});

it('vale nos dias e no horário, até o fim do último dia', function () {
    $promo = PromoPrice::fromArray(['percent' => 50, 'hours' => ['days' => [1, 2, 3, 4, 5], 'from' => '17:00', 'until' => '19:00'], 'until' => '2026-10-09']);
    $at = fn (string $time) => CarbonImmutable::parse($time, 'America/Sao_Paulo');
    expect($promo->isOn($at('2026-10-09 18:59')))->toBeTrue()          // sexta, último dia
        ->and($promo->isOn($at('2026-10-09 19:00')))->toBeFalse()
        ->and($promo->isOn($at('2026-10-04 18:00')))->toBeFalse()      // domingo
        ->and($promo->isOn($at('2026-10-12 18:00')))->toBeFalse()->and($promo->hasEnded($at('2026-10-10 00:00')))->toBeTrue()
        ->and($promo->label())->toBe('50% de desconto, seg a sex, das 17:00 às 19:00, até 09/10')
        ->and(PromoPrice::fromArray($promo->toArray()))->toEqual($promo);
});
