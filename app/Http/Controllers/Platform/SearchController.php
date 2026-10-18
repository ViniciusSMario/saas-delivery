<?php

namespace App\Http\Controllers\Platform;

use App\Livewire\Platform\Tenants\Index;
use App\Tenancy\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Busca rápida do admin (Ctrl+K): estabelecimentos por nome, slug, e-mail ou CNPJ. */
class SearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = trim(mb_substr((string) $request->query('q', ''), 0, 80));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $results = Index::query($term, '', '', 'recentes')->withTrashed()->limit(8)->get()
            ->map(fn (Tenant $tenant) => [
                'group' => 'Estabelecimentos',
                'icon' => 'store',
                'title' => $tenant->name,
                'subtitle' => implode(' · ', array_filter([$tenant->slug, $tenant->status->label(), $tenant->plan?->name, $tenant->billing_email])),
                'url' => route('platform.tenants.show', $tenant),
            ]);

        return response()->json(['results' => $results]);
    }
}
