<?php

namespace App\Support;

/** Quantidade com a palavra certa: "1 pedido", "3 pedidos". */
final class Plural
{
    public static function of(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }
}
