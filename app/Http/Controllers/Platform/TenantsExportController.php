<?php

namespace App\Http\Controllers\Platform;

use App\Livewire\Platform\Tenants\Index;
use App\Platform\Billing\Portal;
use App\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lista de estabelecimentos em CSV (Excel brasileiro: ";" e BOM), com os mesmos filtros da tela. */
class TenantsExportController
{
    public function __invoke(Request $request): StreamedResponse
    {
        $query = Index::query(
            (string) $request->query('q', ''),
            (string) $request->query('status', ''),
            (string) $request->query('filtro', ''),
            (string) $request->query('ordem', 'recentes'),
        );

        $tz = 'America/Sao_Paulo';
        $labels = Portal::STATUS_LABELS + ['courtesy' => 'Cortesia'];
        $date = fn ($value) => $value?->timezone($tz)->format('d/m/Y H:i') ?? '';
        $header = ['Estabelecimento', 'Slug', 'Domínio', 'CNPJ', 'E-mail', 'E-mail confirmado', 'Status', 'Plano', 'Assinatura', 'Teste até',
            'Criado em', 'Primeiros passos', 'Produtos', 'Usuários ativos', 'Pedidos no mês', 'Pedidos (30 dias)', 'Vendido (30 dias)', 'Último pedido', 'Último acesso'];

        return response()->streamDownload(function () use ($query, $header, $labels, $date) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';');

            $query->chunk(200, function ($tenants) use ($out, $labels, $date) {
                foreach ($tenants as $tenant) {
                    /** @var Tenant $tenant */
                    $a = $tenant->activity;
                    fputcsv($out, [
                        $tenant->name,
                        $tenant->slug,
                        $tenant->domains->first()?->domain ?? '',
                        $tenant->document ?? '',
                        $tenant->billing_email ?? '',
                        $tenant->email_verified_at ? 'sim' : 'não',
                        $tenant->status->label(),
                        $tenant->plan?->name ?? '',
                        $labels[$tenant->subscription_status ?? 'courtesy'] ?? $tenant->subscription_status,
                        $tenant->trial_ends_at?->timezone('America/Sao_Paulo')->format('d/m/Y') ?? '',
                        $date($tenant->created_at),
                        $a ? "{$a->onboarding_done}/{$a->onboarding_total}" : '',
                        $a?->products ?? '',
                        $a?->active_users ?? '',
                        $a?->orders_month ?? '',
                        $a?->orders_30d ?? '',
                        $a ? number_format($a->revenue_30d_cents->cents / 100, 2, ',', '') : '',
                        $date($a?->last_order_at),
                        $date($a?->last_login_at),
                    ], ';');
                }
            });

            fclose($out);
        }, 'estabelecimentos-'.now()->timezone($tz)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
