<?php

namespace App\Modules\Printing;

use Illuminate\Support\Str;

/**
 * Converte as linhas de um cupom em comandos ESC/POS (padrão das impressoras térmicas
 * Epson, Elgin, Bematech, Daruma...). Os acentos saem sem acento: várias impressoras
 * baratas não têm a página de código certa.
 */
final class EscPos
{
    private const ESC = "\x1B";

    private const GS = "\x1D";

    /** Tamanho da letra: dupla na largura e na altura, só na altura, ou comum. */
    private const SIZES = ['big' => "\x11", 'tall' => "\x01"];

    /** @param  list<array{text: string, style: string, align: string, right?: string}>  $lines */
    public static function encode(array $lines, int $copies = 1, int $columns = Paper::DEFAULT): string
    {
        $one = self::ESC.'@'; // reinicia

        foreach ($lines as $line) {
            $one .= self::ESC.'a'.($line['align'] === 'center' ? "\x01" : "\x00");
            $one .= self::ESC.'E'.(in_array($line['style'], ['bold', 'big', 'tall'], true) ? "\x01" : "\x00");
            $one .= self::GS.'!'.(self::SIZES[$line['style']] ?? "\x00");
            $one .= implode("\n", self::fit($line, $columns))."\n";
        }

        // Volta ao normal, avança o papel e corta (parcial).
        $one .= self::GS."!\x00".self::ESC."E\x00".self::ESC."a\x00"."\n\n\n".self::GS."V\x42\x00";

        return str_repeat($one, max(1, $copies));
    }

    /**
     * Quebra a linha na largura do papel. O valor da direita fica na primeira linha.
     *
     * @param  array{text: string, style: string, align: string, right?: string}  $line
     * @return list<string>
     */
    private static function fit(array $line, int $columns): array
    {
        // Sem acento antes de contar: "½" vira "1/2" e ocupa mais espaço.
        $text = rtrim(Str::ascii($line['text']));

        if ($line['style'] === 'rule' || preg_match('/^[-=]{10,}$/', $text)) {
            return [str_repeat($text[0] ?? '-', $columns)];
        }

        $width = $line['style'] === 'big' ? intdiv($columns, 2) : $columns;
        $right = Str::ascii($line['right'] ?? '');

        $indent = str_repeat(' ', min(strspn($text, ' '), 8));
        $room = max(8, $width - strlen($indent) - ($right === '' ? 0 : strlen($right) + 1));
        $rows = explode("\n", wordwrap(preg_replace('/\s+/', ' ', trim($text)), $room, "\n", true));
        $rows = array_map(fn (string $row) => $indent.$row, $rows);

        if ($right !== '') {
            $rows[0] = str_pad($rows[0], $width - strlen($right)).$right;
        }

        return $rows;
    }
}
