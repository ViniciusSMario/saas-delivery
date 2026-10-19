<?php

namespace App\Platform\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail da plataforma para o dono de um estabelecimento (exclusão, cobrança, boas-vindas) ou
 * para a equipe (convite). Modelo em resources/views/vendor/notifications/email.blade.php.
 *
 * - $title: o título grande do e-mail (padrão: o assunto);
 * - $level: "info" (padrão), "success" (faixa verde, "Tudo certo") ou "warning" (faixa
 *   âmbar, "Atenção");
 * - $details: caixa "campo · valor" antes do botão (plano, vencimento, prazo...).
 */
class TenantNotice extends Notification
{
    /**
     * @param  list<string>  $lines
     * @param  array<string, string>  $details
     */
    public function __construct(
        public readonly string $subject,
        public readonly array $lines,
        public readonly ?string $actionText = null,
        public readonly ?string $actionUrl = null,
        public readonly array $details = [],
        public readonly string $level = 'info',
        public readonly ?string $title = null,
        public readonly array $after = [],
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject)
            ->greeting($this->title ?? $this->subject)
            // "error" no Laravel = faixa e etiqueta de atenção no nosso modelo.
            ->level(match ($this->level) {
                'warning' => 'error',
                'success' => 'success',
                default => 'info',
            });

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        if ($this->actionText && $this->actionUrl) {
            $message->action($this->actionText, $this->actionUrl);
        }

        foreach ($this->after as $line) {
            $message->line($line);
        }

        $message->viewData['details'] = $this->details;

        return $message;
    }
}
