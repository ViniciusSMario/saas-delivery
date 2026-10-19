<?php

namespace App\Modules\Orders\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso ao dono: o estabelecimento chegou a 80% (ou passou) dos pedidos do mês do plano. */
class MonthlyLimitNotice extends Notification
{
    public function __construct(
        public readonly int $percent,
        public readonly int $count,
        public readonly int $limit,
        public readonly string $establishment,
        public readonly string $subscriptionUrl,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $passed = $this->percent >= 100;

        $message = (new MailMessage)
            ->subject($passed ? "Você passou do limite de pedidos do mês ({$this->establishment})" : "Você já usou {$this->percent}% dos pedidos do mês ({$this->establishment})")
            ->greeting($passed ? 'Você passou do limite de pedidos do mês' : 'O movimento está crescendo')
            ->level($passed ? 'error' : 'info')
            ->line($passed
                ? "{$this->establishment} já recebeu mais pedidos este mês do que o plano inclui. Os pedidos continuam entrando normalmente; para não ficar acima do plano, considere um plano maior."
                : "{$this->establishment} já usou boa parte dos pedidos do mês. Os pedidos continuam entrando normalmente; se o movimento seguir assim, vale olhar os planos.")
            ->action('Ver planos', $this->subscriptionUrl);
        $message->viewData['details'] = [
            'Pedidos neste mês' => (string) $this->count,
            'Incluídos no plano' => (string) $this->limit,
            'Uso' => "{$this->percent}%",
        ];

        return $message;
    }
}
