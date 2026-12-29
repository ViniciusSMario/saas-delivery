<?php

namespace App\Modules\Fiscal;

use App\Modules\Establishment\Models\Setting;

/**
 * A parte fiscal é opcional: vem desligada, e cada restaurante liga a sua em Dados fiscais.
 * Desligada, ninguém vê campo de nota nem exigência a mais; o que já foi preenchido fica guardado.
 */
class FiscalFeature
{
    public const SETTING = 'fiscal_enabled';

    /** O servidor oferece a parte fiscal aos restaurantes. */
    public static function available(): bool
    {
        return (bool) config('fiscal.enabled');
    }

    /** O restaurante usa a parte fiscal. */
    public static function enabled(): bool
    {
        return self::available() && Setting::read(self::SETTING, false) === true;
    }
}
