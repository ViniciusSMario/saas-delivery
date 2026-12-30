<?php

namespace App\Modules\Menu;

/**
 * Como cobrar um item dividido entre sabores de preços diferentes. A média é o padrão: Procons de
 * várias cidades tratam a cobrança pelo sabor mais caro como abusiva (CDC, art. 39, V e X).
 */
enum FlavorPriceRule: string
{
    case Average = 'average';
    case Highest = 'highest';

    public function label(): string
    {
        return match ($this) {
            self::Average => 'A média dos sabores',
            self::Highest => 'O sabor mais caro',
        };
    }

    /** Para o cliente, na escolha dos sabores. */
    public function customerText(): string
    {
        return match ($this) {
            self::Average => 'Vale a média dos preços',
            self::Highest => 'Vale o preço do sabor mais caro',
        };
    }

    /** @param  non-empty-list<int>  $cents  preço do item inteiro em cada sabor */
    public function price(array $cents): int
    {
        return match ($this) {
            self::Highest => max($cents),
            // Meio centavo arredonda para cima, igual ao cálculo do cardápio no navegador.
            self::Average => intdiv(2 * array_sum($cents) + count($cents), 2 * count($cents)),
        };
    }
}
