<?php

namespace App\Modules\Exports\Notifications;

use App\Modules\Exports\Models\DataExport;
use App\Tenancy\TenantUrl;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DataExportReady extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Sua exportação de dados está pronta')
            ->greeting('Sua exportação está pronta')
            ->success()
            ->line('A exportação dos dados de '.tenant()->name.' terminou. Entre no sistema para baixar o arquivo (.zip com as planilhas).')
            ->action('Baixar exportação', TenantUrl::to(tenant(), 'exportar-dados'));
        $message->viewData['details'] = [
            'Estabelecimento' => tenant()->name,
            'Disponível por' => DataExport::KEEP_DAYS.' dias',
        ];

        return $message;
    }
}
