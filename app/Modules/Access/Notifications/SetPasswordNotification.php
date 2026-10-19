<?php

namespace App\Modules\Access\Notifications;

use App\Modules\Access\Models\User;
use App\Tenancy\TenantUrl;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Link para definir a senha: convite de usuário novo ou "esqueci minha senha".
 * Enviado de dentro do tenant; o link usa o domínio primário dele.
 */
class SetPasswordNotification extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly bool $invitation = false,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(User $user): string
    {
        return TenantUrl::to(tenant(), 'reset-password/'.$this->token.'?email='.urlencode($user->email));
    }

    public function toMail(User $notifiable): MailMessage
    {
        $establishment = tenant()->name;
        $minutes = config('auth.passwords.users.expire');

        $message = (new MailMessage)->salutation("Equipe {$establishment}");
        // Cabeçalho com o nome do restaurante (quem convida é ele, não a plataforma).
        $message->viewData['brand'] = $establishment;
        $message->viewData['details'] = [
            'Estabelecimento' => $establishment,
            'Entrar com' => $notifiable->email,
            'O link vale por' => $minutes % 60 === 0 ? ($minutes / 60).' horas' : "{$minutes} minutos",
        ];

        if ($this->invitation) {
            return $message
                ->subject("Seu acesso a {$establishment}")
                ->greeting("Olá, {$notifiable->name}! Você foi convidado")
                ->line("Você foi convidado para usar o sistema de {$establishment}: pedidos, mesas, caixa e o que mais o seu perfil permitir.")
                ->line('Para começar, escolha a sua senha pelo botão abaixo.')
                ->action('Definir minha senha', $this->url($notifiable))
                ->line('Se o link expirar, use "Esqueci minha senha" na tela de login.');
        }

        return $message
            ->subject("Redefinição de senha · {$establishment}")
            ->greeting('Redefinir a sua senha')
            ->line("Olá, {$notifiable->name}! Recebemos um pedido para redefinir a sua senha em {$establishment}.")
            ->action('Redefinir senha', $this->url($notifiable))
            ->line('Se você não pediu, pode ignorar este e-mail: a senha atual continua valendo.');
    }
}
