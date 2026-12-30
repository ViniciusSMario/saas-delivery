<?php

namespace App\Http;

use App\Tenancy\Middleware\IdentifyTenant;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:6,1" com um contador para cada endereço do sistema e cada restaurante.
 *
 * O contador do Laravel é um só por IP (ou por número de usuário) para todas as rotas. Aqui não
 * serve: no Wi-Fi do restaurante todos os clientes têm o mesmo IP, e abrir a sacola gastava o
 * limite de chamar o garçom; e o usuário 1 de um restaurante dividia o limite com o usuário 1
 * dos outros.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request): string
    {
        /** @var Request $request */
        $route = $request->route();

        return sha1(implode('|', [
            $request->attributes->get(IdentifyTenant::ATTRIBUTE)?->getKey() ?? $request->getHost(),
            $request->method(),
            $route->uri(),
            // Cada mesa e cada pedido com o seu limite. Só no cardápio: nos links de acesso (suporte, convite)
            // trocar o código a cada tentativa não pode zerar a conta.
            $request->is('cardapio/*') ? $route->parameter('token') : '',
            $request->user() ? 'usuario:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip(),
        ]));
    }
}
