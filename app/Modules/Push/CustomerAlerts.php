<?php

namespace App\Modules\Push;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderEdit;
use App\Modules\Orders\OrderEta;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Orders\PixAccount;
use App\Modules\Promotions\Models\LoyaltyReward;
use App\Modules\Push\Jobs\SendOrderPush;
use App\Modules\Push\Models\OrderPushSubscription;
use Illuminate\Support\Str;

/**
 * Avisos no celular do cliente que pediu para acompanhar o pedido (página do pedido no cardápio):
 * aceito, pronto para retirada, saiu para entrega, entregue e cancelado.
 */
class CustomerAlerts
{
    public function statusChanged(Order $order): void
    {
        if (! OrderPushSubscription::where('order_id', $order->id)->exists()) {
            return;
        }

        $message = $this->message($order);

        if ($message) {
            [$title, $body] = $message;
            SendOrderPush::dispatch($order->id, [
                'title' => $title,
                'body' => $body,
                'tag' => "acompanhar-{$order->id}",
            ], $order->status->isFinal());
        }
    }

    /** Ninguém aceitou depois de alguns minutos: melhor o cliente saber e poder falar com o restaurante. */
    public function orderWaiting(Order $order): void
    {
        if (! StaffAlerts::isLate($order) || ! OrderPushSubscription::where('order_id', $order->id)->exists()) {
            return;
        }

        SendOrderPush::dispatch($order->id, [
            'title' => "Pedido #{$order->number}: esperando o restaurante",
            'body' => (Establishment::current()->trade_name ?: tenant()->name).' ainda não aceitou. Toque para falar com ele ou cancelar.',
            'tag' => "acompanhar-{$order->id}",
        ]);
    }

    /** O restaurante garantiu o horário marcado. */
    public function scheduleConfirmed(Order $order): void
    {
        if (! OrderPushSubscription::where('order_id', $order->id)->exists()) {
            return;
        }

        SendOrderPush::dispatch($order->id, [
            'title' => "Pedido #{$order->number} confirmado",
            'body' => (Establishment::current()->trade_name ?: tenant()->name).' vai preparar para '.OrderSchedule::dateLabel($order->scheduled_for).'.',
            'tag' => "acompanhar-{$order->id}",
        ]);
    }

    /** O restaurante conferiu o Pix no banco. O cliente costuma estar no app do banco ou no WhatsApp nessa hora. */
    public function pixConfirmed(Order $order): void
    {
        $payment = $order->load('payments.method')->confirmedPix();

        if (! $payment || ! PixAccount::current() || ! OrderPushSubscription::where('order_id', $order->id)->exists()) {
            return;
        }

        SendOrderPush::dispatch($order->id, [
            'title' => "Pix do pedido #{$order->number} confirmado",
            'body' => (Establishment::current()->trade_name ?: tenant()->name)." recebeu {$payment->amount_cents->format()}.",
            'tag' => "acompanhar-{$order->id}",
        ]);
    }

    /** A equipe incluiu ou tirou itens (o cliente ligou, ou faltou um produto): o que mudou e o total novo. */
    public function orderEdited(Order $order, OrderEdit $edit): void
    {
        if (! OrderPushSubscription::where('order_id', $order->id)->exists()) {
            return;
        }

        SendOrderPush::dispatch($order->id, [
            'title' => "Pedido #{$order->number} alterado",
            'body' => Str::limit($edit->summary(), 140).". Novo total: {$order->total_cents->format()}.",
            'tag' => "acompanhar-{$order->id}",
        ]);
    }

    /** @return array{0: string, 1: string}|null título e texto, ou null quando a etapa não interessa ao cliente */
    private function message(Order $order): ?array
    {
        $name = Establishment::current()->trade_name ?: tenant()->name;
        $number = $order->number;
        $eta = OrderEta::for($order);
        $at = $eta?->timezone(Setting::read('timezone', 'America/Sao_Paulo'))->format('H:i');
        $pickup = $order->fulfillment === Fulfillment::Pickup;

        return match ($order->status) {
            OrderStatus::Preparing => ["Pedido #{$number} aceito", "{$name} já está preparando".($at ? ". Previsão: {$at}" : '.')],
            OrderStatus::Ready => match ($order->fulfillment) {
                Fulfillment::Pickup => ["Pedido #{$number} pronto para retirada", "Pode vir buscar em {$name}."],
                Fulfillment::Delivery => ["Pedido #{$number} pronto", 'Já vai sair para entrega.'],
                default => null,
            },
            OrderStatus::Dispatched => ["Pedido #{$number} saiu para entrega", collect([
                ($courier = $order->courier()->value('name')) ? 'Com '.Str::before($courier, ' ') : null,
                $at ? "previsão {$at}" : null,
            ])->filter()->implode(' · ') ?: 'Está a caminho.'],
            OrderStatus::Completed => $this->rewardMessage($order) ?? ($pickup
                ? ["Pedido #{$number} retirado", "Obrigado por pedir em {$name}!"]
                : ["Pedido #{$number} entregue", "Bom apetite! Obrigado por pedir em {$name}."]),
            // Quem cancelou foi ele mesmo, na página: não precisa de aviso.
            OrderStatus::Cancelled => $order->cancelledByCustomer() ? null : ["Pedido #{$number} cancelado", $order->cancel_reason ? "Motivo: {$order->cancel_reason}" : "Dúvidas? Fale com {$name}."],
            default => null,
        };
    }

    /** Este pedido completou o cartão fidelidade: o aviso de entregue já conta do prêmio. */
    private function rewardMessage(Order $order): ?array
    {
        $reward = LoyaltyReward::with('coupon')->where('order_id', $order->id)->first();

        if (! $reward?->coupon) {
            return null;
        }

        $benefit = $reward->coupon->benefitInline();

        return [
            "Você ganhou {$benefit}!",
            "Pedido #{$order->number} concluído e cartão fidelidade completo. Seu cupom é {$reward->coupon->code}.",
        ];
    }
}
