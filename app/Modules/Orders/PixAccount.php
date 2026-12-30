<?php

namespace App\Modules\Orders;

use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\PixKeyType;
use App\Modules\Orders\Models\Order;
use App\Support\Money;
use App\Support\PixCode;
use App\Support\QrCode;

/**
 * Chave Pix do restaurante (Configurações → Pix no pedido online). Com ela, o cliente paga pela página do
 * pedido e manda o comprovante no WhatsApp; a equipe confere no banco e confirma no painel. O dinheiro vai
 * direto para a conta do restaurante: o sistema não recebe aviso do banco.
 */
final class PixAccount
{
    public const TYPE = 'pix_key_type';

    public const KEY = 'pix_key';

    public const HOLDER = 'pix_holder';

    public const WHATSAPP = 'pix_whatsapp';

    private function __construct(
        public readonly PixKeyType $type,
        public readonly string $key,
        public readonly string $holder,
        public readonly string $whatsapp,
    ) {}

    /** null = sem chave cadastrada: o Pix é pago na entrega, na retirada ou no balcão. */
    public static function current(): ?self
    {
        $settings = Setting::whereIn('key', [self::TYPE, self::KEY, self::HOLDER, self::WHATSAPP])->get()->pluck('value', 'key');
        $type = PixKeyType::tryFrom((string) $settings->get(self::TYPE));
        $key = (string) $settings->get(self::KEY);

        return $type && $key !== ''
            ? new self($type, $key, (string) $settings->get(self::HOLDER), (string) $settings->get(self::WHATSAPP))
            : null;
    }

    public function code(?Money $amount = null, string $reference = ''): string
    {
        return PixCode::make($this->key, $this->holder, (string) Establishment::current()->city, $amount, $reference);
    }

    /**
     * O que o cliente precisa para pagar este pedido; null se não há Pix a pagar.
     *
     * @return array{amount: string, code: string, qr: string, type: string, key: string, plain_key: string, holder: string, whatsapp: string, proof_url: string}|null
     */
    public function charge(Order $order): ?array
    {
        if (! $payment = $order->pendingPix()) {
            return null;
        }

        $amount = $payment->amount_cents;
        $code = $this->code($amount, "PEDIDO{$order->number}");
        $message = "Olá! Segue o comprovante do Pix do pedido #{$order->number}, de {$amount->format()}".($order->customer_name ? ", em nome de {$order->customer_name}." : '.');

        return [
            'amount' => $amount->format(),
            'code' => $code,
            'qr' => QrCode::svg($code, 200),
            'type' => $this->type->label(),
            'key' => $this->type->format($this->key),
            'plain_key' => $this->key,
            'holder' => $this->holder,
            'whatsapp' => Customer::formatPhone($this->whatsapp),
            'proof_url' => 'https://wa.me/55'.$this->whatsapp.'?text='.rawurlencode($message),
        ];
    }
}
