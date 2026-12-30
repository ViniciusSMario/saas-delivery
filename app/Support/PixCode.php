<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Código "Pix Copia e Cola" (BR Code estático, do manual do Banco Central). O mesmo texto vira o QR code.
 * Cada campo é: código de 2 dígitos + tamanho de 2 dígitos + valor; o último confere os anteriores (CRC16).
 */
final class PixCode
{
    /**
     * @param  string  $key  chave já no formato do Pix (telefone com +55, CPF/CNPJ sem pontuação)
     * @param  ?Money  $amount  null = quem paga digita o valor
     * @param  string  $reference  identifica a cobrança no extrato de quem recebe (letras e números)
     */
    public static function make(string $key, string $name, string $city, ?Money $amount = null, string $reference = ''): string
    {
        $code = self::field('00', '01')
            .self::field('26', self::field('00', 'br.gov.bcb.pix').self::field('01', $key))
            .self::field('52', '0000')
            .self::field('53', '986')
            .($amount ? self::field('54', number_format($amount->cents / 100, 2, '.', '')) : '')
            .self::field('58', 'BR')
            .self::field('59', self::text($name, 25) ?: 'RECEBEDOR')
            .self::field('60', self::text($city, 15) ?: 'BRASIL')
            .self::field('62', self::field('05', substr((string) preg_replace('/[^A-Za-z0-9]/', '', $reference), 0, 25) ?: '***'))
            .'6304';

        return $code.self::checksum($code);
    }

    private static function field(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** Sem acento nem símbolo, no tamanho máximo do campo. */
    private static function text(string $value, int $max): string
    {
        $plain = preg_replace('/[^A-Za-z0-9 ]+/', ' ', Str::ascii($value));

        return trim(substr(trim((string) preg_replace('/\s+/', ' ', (string) $plain)), 0, $max));
    }

    /** CRC16-CCITT (início FFFF, polinômio 1021). */
    private static function checksum(string $code): string
    {
        $crc = 0xFFFF;

        foreach (str_split($code) as $char) {
            $crc ^= ord($char) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000 ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
