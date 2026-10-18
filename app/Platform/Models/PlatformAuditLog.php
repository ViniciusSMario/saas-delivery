<?php

namespace App\Platform\Models;

use App\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * O que a equipe da plataforma fez. Ações num estabelecimento entram sozinhas (Tenant::recordEvent
 * com alguém logado no admin); planos, equipe e avisos chamam PlatformAuditLog::record().
 */
class PlatformAuditLog extends Model
{
    public const UPDATED_AT = null;

    /** Rótulos das ações (as de estabelecimento são as mesmas de tenant_events). */
    public const LABELS = [
        // Estabelecimento
        'created' => 'Estabelecimento criado',
        'onboarded' => 'Estabelecimento criado com dono',
        'suspended' => 'Suspendeu',
        'reactivated' => 'Reativou',
        'plan_changed' => 'Trocou o plano',
        'trial_extended' => 'Estendeu o teste',
        'courtesy_granted' => 'Deu cortesia',
        'email_verified' => 'Confirmou o e-mail do dono',
        'verification_resent' => 'Reenviou a confirmação de e-mail',
        'details_updated' => 'Editou os dados',
        'support_access' => 'Entrou como suporte',
        'backup_created' => 'Fez backup',
        'backup_downloaded' => 'Baixou backup',
        'restore_started' => 'Restaurou backup',
        'restored' => 'Backup restaurado',
        'deletion_scheduled' => 'Agendou a exclusão',
        'deletion_cancelled' => 'Cancelou a exclusão',
        // Plataforma
        'plan.created' => 'Criou plano',
        'plan.updated' => 'Editou plano',
        'team.invited' => 'Convidou para a equipe',
        'team.invite_resent' => 'Reenviou convite',
        'team.updated' => 'Mudou o perfil',
        'team.deactivated' => 'Desativou acesso',
        'team.reactivated' => 'Reativou acesso',
        'team.two_factor_reset' => 'Zerou o 2FA',
        'team.joined' => 'Aceitou o convite',
        'announcement.created' => 'Criou aviso',
        'announcement.updated' => 'Editou aviso',
        'announcement.ended' => 'Encerrou aviso',
        'announcement.deleted' => 'Excluiu aviso',
        'queue.retried' => 'Reprocessou tarefa da fila',
        'queue.forgotten' => 'Descartou tarefa da fila',
    ];

    protected $connection = 'central';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(string $action, ?string $subject = null, array $payload = [], ?Tenant $tenant = null, ?string $actor = null): self
    {
        return static::create([
            'actor' => $actor ?? Auth::guard('platform')->user()?->email,
            'action' => $action,
            'tenant_id' => $tenant?->id,
            'subject' => $subject ?? $tenant?->name,
            'payload' => $payload,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class)->withTrashed();
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? $this->action;
    }
}
