<?php

namespace App\Modules\Push\Transports;

use App\Modules\Push\PushTransport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

/** Envio de verdade, criptografado e assinado com as chaves VAPID da plataforma. */
class WebPushTransport implements PushTransport
{
    /** Usado quando o contato configurado não serve. */
    private const FALLBACK_SUBJECT = 'mailto:suporte@example.com';

    /** Tentativas quando o serviço de push falha por um instante (429 ou 5xx, ou sem resposta). */
    private const ATTEMPTS = 2;

    /** @param  array<string, mixed>  $clientOptions  opções do cliente HTTP (testes) */
    public function __construct(private readonly array $clientOptions = []) {}

    /**
     * Contato que vai assinado em cada envio. A Apple recusa tudo (403 BadJwtToken) se o
     * domínio não puder existir, como os do ambiente local (saas.test, localhost); o Google
     * aceita, e o defeito só aparece no iPhone.
     */
    public static function subject(string $configured): string
    {
        $host = Str::startsWith($configured, 'mailto:')
            ? Str::afterLast($configured, '@')
            : (string) parse_url($configured, PHP_URL_HOST);

        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.(?!test$|local$|localhost$|invalid$|example$)[a-z][a-z0-9-]+$/i', $host)
            ? $configured
            : self::FALLBACK_SUBJECT;
    }

    /**
     * Código do assunto: um aviso ainda não entregue é trocado pelo mais novo do mesmo assunto.
     * A Apple só aceita o que for base64 válido (400 BadWebPushTopic com "acompanhar-29"), por
     * isso vai sempre um resumo de 32 letras, e não a "tag" que o celular recebe.
     */
    public static function topic(string $tag): string
    {
        return substr(hash('sha256', $tag), 0, 32);
    }

    public function send(Collection $subscriptions, array $payload, ?int $ttl = null): array
    {
        $vapid = config('push.vapid');

        if (! $vapid['public_key'] || ! $vapid['private_key']) {
            throw new RuntimeException('Notificações sem chaves VAPID: rode `php artisan push:vapid` e coloque as chaves no .env.');
        }

        $webPush = new WebPush(
            ['VAPID' => ['subject' => self::subject((string) $vapid['subject']), 'publicKey' => $vapid['public_key'], 'privateKey' => $vapid['private_key']]],
            ['TTL' => $ttl ?? config('push.ttl'), 'urgency' => 'high', 'topic' => self::topic($payload['tag'])],
            timeout: 10,
            clientOptions: $this->clientOptions,
        );
        $webPush->setReuseVAPIDHeaders(true);

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $expired = [];
        $pending = $subscriptions->toBase()->keyBy('endpoint');

        for ($attempt = 1; $pending->isNotEmpty(); $attempt++) {
            foreach ($pending as $subscription) {
                $webPush->queueNotification(new Subscription(
                    $subscription->endpoint,
                    $subscription->public_key,
                    $subscription->auth_token,
                    $subscription->content_encoding,
                ), $json);
            }

            $retry = [];

            foreach ($webPush->flush() as $report) {
                if ($report->isSubscriptionExpired()) {
                    $expired[] = $report->getEndpoint();
                } elseif (! $report->isSuccess()) {
                    $status = $report->getResponse()?->getStatusCode();

                    if ($attempt < self::ATTEMPTS && ($status === null || $status === 429 || $status >= 500)) {
                        $retry[] = $report->getEndpoint();

                        continue;
                    }

                    Log::warning('Notificação não entregue ao serviço de push.', ['host' => parse_url($report->getEndpoint(), PHP_URL_HOST), 'motivo' => $report->getReason()]);
                }
            }

            $pending = $pending->only($retry);

            if ($pending->isNotEmpty()) {
                Sleep::for(1)->second();
            }
        }

        return $expired;
    }
}
