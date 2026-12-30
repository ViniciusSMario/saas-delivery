<?php

namespace App\Http\Controllers\Tenant;

use App\Platform\Actions\SelfSignup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** Reenvia o e-mail de confirmação (aviso no painel do dono). */
class ResendVerificationController
{
    public function __invoke(): RedirectResponse
    {
        Gate::authorize('billing.manage');
        $tenant = tenant();

        if (! $tenant->email_verified_at && $tenant->billing_email) {
            try {
                SelfSignup::sendVerification($tenant);
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Não deu para enviar o e-mail agora. Tente de novo em alguns minutos.');
            }
        }

        return back()->with('status', 'Enviamos de novo o link de confirmação para '.$tenant->billing_email.'.');
    }
}
