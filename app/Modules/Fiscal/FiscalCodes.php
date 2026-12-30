<?php

namespace App\Modules\Fiscal;

/**
 * Códigos que a NFC-e aceita e que um restaurante usa, com a explicação mostrada na tela.
 * Ficam de fora os que dependem do estado (CSOSN 900, CST 90) e os de outros ramos.
 */
final class FiscalCodes
{
    public const CSOSN = [
        '102' => 'Tributado pelo Simples, sem crédito (o mais comum)',
        '103' => 'Isento no Simples, pela faixa de receita',
        '300' => 'Imune',
        '400' => 'Não tributado pelo Simples',
        '500' => 'Com ST: o ICMS já foi pago pelo fornecedor',
    ];

    public const CST = [
        '00' => 'Tributado integralmente',
        '20' => 'Com redução da base de cálculo',
        '40' => 'Isento',
        '41' => 'Não tributado',
        '60' => 'Com ST: o ICMS já foi pago pelo fornecedor',
    ];

    public const CFOP = [
        '5101' => 'Feito aqui (produção própria)',
        '5102' => 'Comprado pronto para revender',
        '5405' => 'Comprado pronto para revender, com ST',
    ];

    public const ORIGIN = [
        0 => 'Nacional',
        1 => 'Estrangeira, importada por você',
        2 => 'Estrangeira, comprada no Brasil',
        3 => 'Nacional, com 40% a 70% de conteúdo importado',
        4 => 'Nacional, por processo produtivo básico',
        5 => 'Nacional, com até 40% de conteúdo importado',
        6 => 'Estrangeira, importada por você, sem similar nacional',
        7 => 'Estrangeira, comprada no Brasil, sem similar nacional',
        8 => 'Nacional, com mais de 70% de conteúdo importado',
    ];

    public const PIS_COFINS = [
        '01' => 'Tributado, alíquota básica',
        '02' => 'Tributado, alíquota diferenciada',
        '04' => 'Monofásico: já pago pela indústria',
        '05' => 'Com ST',
        '06' => 'Alíquota zero',
        '07' => 'Isento',
        '08' => 'Sem incidência',
        '49' => 'Outras saídas',
        '99' => 'Outras operações',
    ];

    /** cClassTrib mais usados no ramo (a tela aceita outros). */
    public const IBS_CBS = [
        '200047' => 'Bares e restaurantes: comida e bebida sem álcool preparadas aqui',
        '000001' => 'Regra geral: bebida alcoólica e produto comprado pronto',
    ];

    /** Forma de pagamento do sistema => código (tPag) e nome na nota. */
    public const PAYMENTS = [
        'cash' => ['01', 'Dinheiro'],
        'credit' => ['03', 'Cartão de crédito'],
        'debit' => ['04', 'Cartão de débito'],
        'meal_voucher' => ['11', 'Vale-refeição'],
        'pix' => ['20', 'Pix (chave ou QR Code fixo)'],
    ];

    /** Dois primeiros dígitos do código IBGE do município, por estado. */
    public const STATES = [
        'RO' => '11', 'AC' => '12', 'AM' => '13', 'RR' => '14', 'PA' => '15', 'AP' => '16', 'TO' => '17',
        'MA' => '21', 'PI' => '22', 'CE' => '23', 'RN' => '24', 'PB' => '25', 'PE' => '26', 'AL' => '27', 'SE' => '28', 'BA' => '29',
        'MG' => '31', 'ES' => '32', 'RJ' => '33', 'SP' => '35',
        'PR' => '41', 'SC' => '42', 'RS' => '43',
        'MS' => '50', 'MT' => '51', 'GO' => '52', 'DF' => '53',
    ];

    /** @return array<string, string> situação do ICMS no regime (CSOSN ou CST) */
    public static function icms(TaxRegime $regime): array
    {
        return $regime->usesCsosn() ? self::CSOSN : self::CST;
    }

    public static function acceptsIcms(TaxRegime $regime, string $code): bool
    {
        return array_key_exists($code, self::icms($regime));
    }

    /** ICMS pago antes, por substituição tributária. */
    public static function isSt(string $icmsCode): bool
    {
        return in_array($icmsCode, ['500', '60'], true);
    }

    /** O código do município é do estado informado. */
    public static function cityInState(string $cityCode, ?string $state): bool
    {
        return str_starts_with($cityCode, self::STATES[mb_strtoupper((string) $state)] ?? '-');
    }
}
