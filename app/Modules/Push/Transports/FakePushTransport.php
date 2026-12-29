<?php

namespace App\Modules\Push\Transports;

use App\Modules\Push\PushTransport;
use Illuminate\Support\Collection;

/** Para testes: guarda o que seria enviado e simula celulares que não existem mais. */
class FakePushTransport implements PushTransport
{
    /** @var list<array{user_id: ?int, order_id: ?int, endpoint: string, payload: array, ttl: ?int}> user_id: equipe; order_id: cliente acompanhando o pedido */
    public static array $sent = [];

    /** @var list<string> endpoints que o "serviço de push" responde como expirados */
    public static array $expired = [];

    public function send(Collection $subscriptions, array $payload, ?int $ttl = null): array
    {
        foreach ($subscriptions as $subscription) {
            static::$sent[] = [
                'user_id' => $subscription->getAttribute('user_id'),
                'order_id' => $subscription->getAttribute('order_id'),
                'endpoint' => $subscription->endpoint,
                'payload' => $payload,
                'ttl' => $ttl,
            ];
        }

        return array_values(array_intersect(static::$expired, $subscriptions->pluck('endpoint')->all()));
    }

    public static function reset(): void
    {
        static::$sent = [];
        static::$expired = [];
    }
}
