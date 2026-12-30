<?php

namespace App\Modules\Printing;

use App\Modules\Establishment\Models\Setting;
use App\Modules\Printing\Models\PrintStation;

/**
 * Papel de bobina, guardado pelo número de colunas da letra comum: 48 (80 mm), 42 (80 mm com
 * letra maior) ou 32 (58 mm, o das maquininhas e impressoras portáteis).
 */
final class Paper
{
    public const DEFAULT = 48;

    public const OPTIONS = [48 => '80 mm', 42 => '80 mm, letra maior', 32 => '58 mm'];

    private const SETTING = 'receipt_columns';

    /** Largura do papel em milímetros. */
    public static function width(int $columns): int
    {
        return $columns === 32 ? 58 : 80;
    }

    /**
     * Papel dos botões "Imprimir" (pedido, conta e caixa). Enquanto ninguém escolhe, vale o do
     * setor que imprime o pedido completo ou, sem ele, o do setor padrão.
     */
    public static function receipts(): int
    {
        $chosen = Setting::read(self::SETTING)
            ?? PrintStation::active()->orderByDesc('prints_full_order')->orderByDesc('is_default')->orderBy('id')->value('columns');

        return isset(self::OPTIONS[(int) $chosen]) ? (int) $chosen : self::DEFAULT;
    }

    public static function chooseForReceipts(int $columns): void
    {
        Setting::write(self::SETTING, $columns);
    }
}
