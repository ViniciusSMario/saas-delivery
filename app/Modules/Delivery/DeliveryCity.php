<?php

namespace App\Modules\Delivery;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Fiscal\FiscalCodes;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\Models\FiscalSettings;

/**
 * Cidade, UF e código IBGE do município no endereço de entrega: a nota precisa dos três.
 * Quase toda entrega é na cidade do restaurante, então ela é o padrão. O código vem dos dados
 * fiscais do restaurante ou, em outra cidade, do CEP; sem CEP, fica em branco.
 */
class DeliveryCity
{
    /**
     * Cidade e UF do restaurante; null no que falta no cadastro.
     *
     * @return array{city: ?string, state: ?string}
     */
    public static function home(): array
    {
        $establishment = Establishment::current();

        return ['city' => trim((string) $establishment->city) ?: null, 'state' => self::validState($establishment->state)];
    }

    /** Só quem usa a parte fiscal precisa da UF e do código do município. */
    public static function asksState(): bool
    {
        return FiscalFeature::enabled();
    }

    /** Para a nota, cidade e UF são obrigatórias, a não ser que nem o restaurante tenha as dele no cadastro. */
    public static function isRequired(): bool
    {
        return self::asksState() && ! in_array(null, self::home(), true);
    }

    /**
     * Completa o que veio em branco e confere o código do município.
     *
     * @return array{city: ?string, state: ?string, city_code: ?string} UF que não existe volta como veio
     */
    public static function complete(?string $city, ?string $state, ?string $cityCode): array
    {
        $home = self::home();
        $city = trim((string) $city) ?: null;
        $state = mb_strtoupper(trim((string) $state)) ?: null;

        if ($city === null && in_array($state, [null, $home['state']], true)) {
            $city = $home['city'];
        }

        $sameName = $city !== null && DeliveryFees::normalize($city) === DeliveryFees::normalize($home['city']);

        if ($state === null && $sameName) {
            $state = $home['state'];
        }

        // Há cidades de mesmo nome em estados diferentes.
        $atHome = $sameName && $state !== null && $state === $home['state'];

        return [
            'city' => $atHome ? $home['city'] : $city,
            'state' => $state,
            'city_code' => ($atHome ? self::validCode(FiscalSettings::current()->city_code, $state) : null) ?? self::validCode($cityCode, $state),
        ];
    }

    public static function validState(?string $state): ?string
    {
        $state = mb_strtoupper(trim((string) $state));

        return array_key_exists($state, FiscalCodes::STATES) ? $state : null;
    }

    /** @return list<string> siglas em ordem alfabética, para as telas */
    public static function states(): array
    {
        $states = array_keys(FiscalCodes::STATES);
        sort($states);

        return $states;
    }

    /** O código vem do navegador (CEP): só vale com 7 números e do mesmo estado. */
    private static function validCode(?string $code, ?string $state): ?string
    {
        return preg_match('/^\d{7}$/', (string) $code) && FiscalCodes::cityInState($code, $state) ? $code : null;
    }
}
