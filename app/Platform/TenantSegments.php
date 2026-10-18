<?php

namespace App\Platform;

use App\Tenancy\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recortes de estabelecimentos que pedem ação da equipe: os números do painel do admin e
 * os filtros prontos da lista usam a mesma regra.
 */
final class TenantSegments
{
    /** Dias sem pedido para "parou de vender"; dias de casa para "travado no começo". */
    public const IDLE_DAYS = 14;

    public const STUCK_DAYS = 2;

    /** chave => [título, explicação, ícone, tom] */
    public const LIST = [
        'novos' => ['Novos na semana', 'Cadastrados nos últimos 7 dias.', 'plus', 'brand'],
        'teste_vencendo' => ['Teste acabando', 'O teste grátis termina em até 7 dias.', 'clock', 'blue'],
        'inadimplentes' => ['Inadimplentes', 'Assinatura com pagamento atrasado.', 'alert', 'red'],
        'sem_email' => ['E-mail não confirmado', 'O cardápio online fica fora do ar até o dono confirmar.', 'mail', 'amber'],
        'travados' => ['Travados no começo', 'Há mais de '.self::STUCK_DAYS.' dias na plataforma e nenhum pedido.', 'pause', 'amber'],
        'parados' => ['Pararam de vender', 'Já venderam, mas estão sem pedido há mais de '.self::IDLE_DAYS.' dias.', 'activity', 'red'],
    ];

    public static function exists(string $key): bool
    {
        return isset(self::LIST[$key]);
    }

    public static function apply(Builder $query, string $key): Builder
    {
        $active = fn (Builder $q) => $q->where('status', TenantStatus::Active->value);

        return match ($key) {
            'novos' => $query->where('created_at', '>=', now()->subDays(7)),
            'teste_vencendo' => $query->where('subscription_status', 'trialing')->whereBetween('trial_ends_at', [now(), now()->addDays(7)]),
            'inadimplentes' => $query->where('subscription_status', 'past_due'),
            'sem_email' => $active($query)->whereNull('email_verified_at'),
            'travados' => $active($query)->where('created_at', '<', now()->subDays(self::STUCK_DAYS))
                ->whereDoesntHave('activity', fn (Builder $q) => $q->whereNotNull('last_order_at')),
            'parados' => $active($query)->whereHas('activity', fn (Builder $q) => $q->where('last_order_at', '<', now()->subDays(self::IDLE_DAYS))),
            default => $query,
        };
    }
}
