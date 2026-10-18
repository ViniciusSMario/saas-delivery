<?php

namespace App\Platform;

use App\Platform\Models\PlatformUser;

/** Menu do admin da plataforma e o que a busca rápida (Ctrl+K) mostra sem digitar nada. */
final class PlatformMenu
{
    /** rota => [rótulo, rotas que deixam o item marcado, ícone, só para admin] */
    public const ITEMS = [
        'platform.dashboard' => ['Início', ['platform.dashboard'], 'home', false],
        'platform.tenants.index' => ['Estabelecimentos', ['platform.tenants.*'], 'store', false],
        'platform.billing.index' => ['Assinaturas', ['platform.billing.*'], 'trending', false],
        'platform.plans' => ['Planos', ['platform.plans'], 'card', false],
        'platform.announcements' => ['Avisos', ['platform.announcements'], 'bell', true],
        'platform.team' => ['Equipe', ['platform.team'], 'users', true],
        'platform.audit' => ['Registro', ['platform.audit'], 'list', false],
        'platform.health' => ['Saúde', ['platform.health'], 'activity', false],
    ];

    /** @return array<string, array{0: string, 1: list<string>, 2: string, 3: bool}> */
    public static function itemsFor(PlatformUser $user): array
    {
        $admin = $user->can('platform.manage-tenants');

        return array_filter(self::ITEMS, fn ($item) => ! $item[3] || $admin);
    }

    /** @return array{pages: list<array>, actions: list<array>, url: string, placeholder: string} */
    public static function palette(PlatformUser $user): array
    {
        $pages = [];

        foreach (self::itemsFor($user) as $route => [$label, , $icon]) {
            $pages[] = ['label' => $label, 'section' => 'Telas', 'url' => route($route), 'icon' => $icon, 'keywords' => ''];
        }

        foreach (TenantSegments::LIST as $key => [$label, $text, $icon]) {
            $pages[] = ['label' => $label, 'section' => 'Recortes', 'url' => route('platform.tenants.index', ['filtro' => $key]), 'icon' => $icon, 'keywords' => $text];
        }

        $actions = $user->can('platform.manage-tenants')
            ? [
                ['label' => 'Novo estabelecimento', 'section' => 'Ações', 'url' => route('platform.tenants.create'), 'icon' => 'plus', 'keywords' => 'criar cadastrar tenant'],
                ['label' => 'Novo aviso para os estabelecimentos', 'section' => 'Ações', 'url' => route('platform.announcements'), 'icon' => 'bell', 'keywords' => 'manutenção comunicado novidade'],
                ['label' => 'Convidar para a equipe', 'section' => 'Ações', 'url' => route('platform.team'), 'icon' => 'users', 'keywords' => 'usuário suporte admin'],
            ]
            : [];

        return [
            'pages' => $pages,
            'actions' => $actions,
            'url' => route('platform.search'),
            'placeholder' => 'Buscar estabelecimento (nome, slug, e-mail ou CNPJ) ou tela',
        ];
    }
}
