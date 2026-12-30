<?php

namespace App\Modules\Orders;

use App\Modules\Orders\Models\OrderEdit;
use App\Support\Money;

/** O que a equipe precisa saber depois de alterar um pedido. */
class OrderEditResult
{
    public function __construct(
        public readonly OrderEdit $edit,
        public readonly Money $total,
        /** Falta receber do cliente (zero em pedido de mesa, que é pago na conta). */
        public readonly Money $due,
        /** Devolver ao cliente. */
        public readonly Money $refunded,
        public readonly ?string $method,
        /** Código do cupom que deixou de valer. */
        public readonly ?string $lostCoupon,
        /** "Troco para" que não cobre mais o valor. */
        public readonly ?Money $lostChange,
    ) {
    }

    public function message(int $number): string
    {
        return collect([
            "Pedido #{$number} alterado. Novo total: {$this->total->format()}.",
            $this->refunded->isZero() ? null : "Devolva {$this->refunded->format()} ao cliente ({$this->method}).",
            // Só interessa quando sobrou uma parte: o valor cheio já é o total.
            $this->due->isZero() || $this->due->cents === $this->total->cents ? null : "Falta receber {$this->due->format()} ({$this->method}).",
            $this->lostCoupon ? "O cupom {$this->lostCoupon} deixou de valer." : null,
            $this->lostChange ? "O troco era para {$this->lostChange->format()} e não cobre mais o total: combine de novo com o cliente." : null,
        ])->filter()->implode(' ');
    }

    /** Tem algo a fazer além de saber que deu certo. */
    public function needsAttention(): bool
    {
        return ! $this->refunded->isZero() || $this->lostCoupon !== null || $this->lostChange !== null
            || (! $this->due->isZero() && $this->due->cents !== $this->total->cents);
    }
}
