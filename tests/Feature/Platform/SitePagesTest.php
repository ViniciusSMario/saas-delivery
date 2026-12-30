<?php

use App\Platform\Models\Plan;

it('monta o índice dos textos legais a partir das cláusulas', function (string $path, string $view) {
    $html = $this->get("http://localhost{$path}")->assertOk()->assertSee('Neste texto')->getContent();

    preg_match_all('/<h2>(\d+)\. (.*?)<\/h2>/', file_get_contents(resource_path("views/central/legal/{$view}.blade.php")), $clauses);
    expect($clauses[1])->not->toBeEmpty()
        ->and(substr_count($html, 'href="#clausula-'))->toBe(count($clauses[1]));

    foreach ($clauses[1] as $i => $number) {
        expect($html)->toContain("href=\"#clausula-{$number}\"")
            ->toContain("<h2 id=\"clausula-{$number}\">{$number}. {$clauses[2][$i]}</h2>");
    }
})->with([
    'termos' => ['/termos', 'terms'],
    'privacidade' => ['/privacidade', 'privacy'],
]);

it('usa o visual do site no cadastro, no acesso e nos textos legais, sem fonte de terceiros', function () {
    foreach (['http://localhost/cadastro', 'http://localhost/termos', tenantUrl(tenantBySlug('teste1'), '/login'), 'http://'.config('tenancy.platform_domain').'/login'] as $url) {
        $this->get($url)->assertOk()->assertSee('<body class="site', false)->assertSee('class="trilho"', false)->assertDontSee('fonts.bunny.net');
    }
});

it('mostra no cadastro os dias de teste dos planos', function () {
    $original = Plan::pluck('trial_days', 'id');

    try {
        Plan::query()->update(['trial_days' => 7]);
        $this->get('http://localhost/cadastro')->assertSee('7 dias grátis')->assertSee('Teste, 7 dias')->assertDontSee('14 dias');
    } finally {
        $original->each(fn ($days, $id) => Plan::whereKey($id)->update(['trial_days' => $days]));
    }
});
