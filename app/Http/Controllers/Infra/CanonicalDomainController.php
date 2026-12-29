<?php

namespace App\Http\Controllers\Infra;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Domínios centrais além do principal (ex.: www): levam para o mesmo endereço no principal.
 * Assim o site, a sessão e os links têm um domínio só, e as rotas são registradas uma vez.
 */
class CanonicalDomainController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $port = $request->getPort();
        $standard = $port === null || (int) $port === ($request->isSecure() ? 443 : 80);
        $url = $request->getScheme().'://'.config('tenancy.central_domains')[0].($standard ? '' : ':'.$port).$request->getRequestUri();

        // 308 mantém o método e o corpo (ex.: webhook cadastrado com www).
        return redirect()->away($url, $request->isMethodSafe() ? 301 : 308);
    }
}
