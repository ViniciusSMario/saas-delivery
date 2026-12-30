<?php

it('o menu do painel marca o item da tela atual, para a lista não voltar ao topo', function () {
    $tenant = provisionTenant();
    $owner = createTenantUser($tenant);

    $screens = [
        'produtos' => 'Produtos', 'produtos/importar' => 'Produtos', 'configuracoes' => 'Configurações',
        'entregas' => 'Entregas', 'entregas/bairros' => 'Bairros e taxas', 'mesas/cadastro' => 'Mesas',
    ];

    foreach ($screens as $path => $label) {
        $html = $this->actingAs($owner)->get(tenantUrl($tenant, "/{$path}"))->assertOk()->getContent();

        expect($html)->toContain('data-keep-scroll="painel"')
            ->and(preg_match_all('/<a [^>]*aria-current="page"[^>]*>(.*?)<\/a>/s', $html, $current))->toBe(1)
            ->and(trim(strip_tags($current[1][0])))->toBe($label);
    }
});

it('o menu recolhido volta recolhido ao atualizar a página', function () {
    $tenant = provisionTenant();
    $this->actingAs(createTenantUser($tenant));
    $url = tenantUrl($tenant, '/produtos');

    $menu = function (?string $cookie) use ($url) {
        $html = ($cookie === null ? $this : $this->withUnencryptedCookie('menu_recolhido', $cookie))->get($url)->assertOk()->getContent();
        preg_match('/<aside [^>]*id="menu-painel"([^>]*?)class=.*?aria-label="([^"]+)" aria-expanded="([^"]+)"/s', $html, $m);

        return [trim($m[1]), $m[2], $m[3]];
    };

    expect($menu(null))->toBe(['', 'Recolher menu', 'true'])
        ->and($menu('1'))->toBe(['data-collapsed', 'Abrir menu', 'false'])
        ->and($menu('x'))->toBe(['', 'Recolher menu', 'true']); // valor estranho é ignorado
});
