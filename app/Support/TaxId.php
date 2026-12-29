<?php

namespace App\Support;

/**
 * CPF ou CNPJ. O CNPJ pode ter letras nas 12 primeiras posições (formato emitido desde
 * julho de 2026); os dois dígitos verificadores continuam sendo números.
 */
final class TaxId
{
    /** Sem pontuação e em maiúsculas. */
    public static function normalize(?string $value): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $value));
    }

    /** Tem o tamanho e os caracteres de um CPF ou CNPJ (não confere os dígitos verificadores). */
    public static function hasFormat(?string $value): bool
    {
        return preg_match('/^(\d{11}|[0-9A-Z]{12}\d{2})$/', self::normalize($value)) === 1;
    }

    public static function isValid(?string $value): bool
    {
        $id = self::normalize($value);

        // Tudo igual (000..., 111...) passa na conta, mas não existe.
        if (! self::hasFormat($id) || preg_match('/^(.)\1*$/', $id)) {
            return false;
        }

        $base = substr($id, 0, -2);
        $weights = strlen($id) === 11 ? range(11, 2) : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        for ($i = 0; $i < 2; $i++) {
            $base .= self::checkDigit($base, array_slice($weights, -strlen($base)));
        }

        return $base === $id;
    }

    /** Com pontuação; o que não é CPF nem CNPJ volta como veio. */
    public static function format(?string $value): string
    {
        $id = self::normalize($value);

        return match (true) {
            ! self::hasFormat($id) => (string) $value,
            strlen($id) === 11 => vsprintf('%s.%s.%s-%s', [...str_split(substr($id, 0, 9), 3), substr($id, 9)]),
            default => sprintf('%s.%s.%s/%s-%s', substr($id, 0, 2), substr($id, 2, 3), substr($id, 5, 3), substr($id, 8, 4), substr($id, 12)),
        };
    }

    /** Módulo 11. Letra vale o código ASCII menos 48 (A = 17), como define a Receita. */
    private static function checkDigit(string $base, array $weights): int
    {
        $sum = 0;

        foreach (str_split($base) as $i => $char) {
            $sum += (ord($char) - 48) * $weights[$i];
        }

        return $sum % 11 < 2 ? 0 : 11 - $sum % 11;
    }
}
