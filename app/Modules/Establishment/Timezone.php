<?php

namespace App\Modules\Establishment;

use App\Modules\Establishment\Models\Setting;
use Carbon\CarbonImmutable;

/** Fuso horário do restaurante: decide quando o cardápio abre, fecha e o que é "hoje" nos relatórios. */
final class Timezone
{
    public const SETTING = 'timezone';

    public const DEFAULT = 'America/Sao_Paulo';

    public const OPTIONS = [
        self::DEFAULT => 'Brasília (Sudeste, Sul, Nordeste, GO, DF)',
        'America/Manaus' => 'Amazonas, Rondônia, Roraima, MT, MS',
        'America/Rio_Branco' => 'Acre',
        'America/Noronha' => 'Fernando de Noronha',
    ];

    private const STATES = [
        'AM' => 'America/Manaus', 'RO' => 'America/Manaus', 'RR' => 'America/Manaus', 'MT' => 'America/Manaus', 'MS' => 'America/Manaus',
        'AC' => 'America/Rio_Branco',
    ];

    public static function current(): string
    {
        return (string) Setting::read(self::SETTING, self::DEFAULT);
    }

    /** Agora, no relógio do restaurante. O "hoje" sai daqui: o de UTC vira às 21h de Brasília. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::current());
    }

    public static function forState(?string $state): string
    {
        return self::STATES[mb_strtoupper((string) $state)] ?? self::DEFAULT;
    }

    /**
     * O endereço mudou de estado: o fuso acompanha, se ainda era o do estado anterior. Quem
     * escolheu outro à mão (Fernando de Noronha, por exemplo) fica com o dele.
     */
    public static function follow(?string $from, ?string $to): bool
    {
        $zone = self::forState($to);

        if (self::current() !== self::forState($from) || $zone === self::current()) {
            return false;
        }

        Setting::write(self::SETTING, $zone);

        return true;
    }
}
