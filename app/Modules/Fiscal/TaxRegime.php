<?php

namespace App\Modules\Fiscal;

/** Regime tributário do emitente: o valor é o CRT da nota. */
enum TaxRegime: int
{
    case Simples = 1;
    case SimplesExcess = 2;
    case Normal = 3;
    case Mei = 4;

    public function label(): string
    {
        return match ($this) {
            self::Simples => 'Simples Nacional',
            self::SimplesExcess => 'Simples Nacional, acima do sublimite de receita',
            self::Normal => 'Regime normal (lucro presumido ou real)',
            self::Mei => 'MEI',
        };
    }

    /** CSOSN (Simples e MEI) ou CST (os outros): trocar um pelo outro faz a SEFAZ recusar a nota. */
    public function usesCsosn(): bool
    {
        return $this === self::Simples || $this === self::Mei;
    }

    /** Já precisa informar IBS e CBS nos itens da nota. */
    public function requiresIbsCbs(): bool
    {
        return match ($this) {
            self::Normal => true,
            self::Mei => false,
            default => now('America/Sao_Paulo')->toDateString() >= config('fiscal.ibs_cbs_simples_from'),
        };
    }
}
