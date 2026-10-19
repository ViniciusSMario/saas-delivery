<?php

namespace App\Platform\Http;

use App\Platform\Billing\Subscriptions;
use App\Tenancy\Middleware\IdentifyTenant;
use App\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Segunda trava da cobrança, no acesso: antes de conferir se o estabelecimento está ativo,
 * aplica a regra do billing:check só para ele (teste vencido vira "devendo"; carência
 * vencida suspende). Assim ninguém segue usando sem pagar porque a rotina deixou de rodar.
 * Em dia, não faz consulta nenhuma.
 */
class EnforceBilling
{
    public function __construct(private readonly Subscriptions $subscriptions)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->attributes->get(IdentifyTenant::ATTRIBUTE);

        if ($tenant instanceof Tenant) {
            $this->subscriptions->enforce($tenant);
        }

        return $next($request);
    }
}
