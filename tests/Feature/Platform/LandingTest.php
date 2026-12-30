<?php

use App\Platform\Models\Plan;

it('monta os planos do site a partir do banco, com o cadastro já no plano escolhido', function () {
    $page = $this->get('http://localhost/')->assertOk()->assertSee('sem pagar comissão.')->assertSee('Testar 14 dias grátis');

    foreach (Plan::available()->get() as $plan) {
        $page->assertSee($plan->name)->assertSee(number_format($plan->price_cents / 100, 2, ',', '.'))
            ->assertSee(route('signup.create', ['plano' => $plan->slug]));
    }

    // Nada de prova inventada nem de promessa que o sistema ainda não cumpre.
    $page->assertDontSee('Mais escolhido')->assertDontSee('nota fiscal')->assertDontSee('NFC-e');
});

it('acompanha preço, dias de teste e planos escondidos', function () {
    $plan = Plan::where('slug', 'essencial')->firstOrFail();
    $original = $plan->only(['price_cents', 'trial_days', 'is_public']);

    try {
        $plan->update(['price_cents' => 12345, 'trial_days' => 7]);
        $this->get('http://localhost/')->assertSee('123,45')->assertSee('Testar 7 dias grátis')->assertDontSee('Testar 14 dias grátis');

        $plan->update(['is_public' => false]);
        $this->get('http://localhost/')->assertOk()->assertDontSee('123,45')->assertDontSee('plano=essencial');

        Plan::query()->update(['is_public' => false]);
        $this->get('http://localhost/')->assertOk()->assertDontSee('id="planos"', false)->assertDontSee('href="#planos"', false);
    } finally {
        Plan::query()->update(['is_public' => true]);
        $plan->update($original);
    }
});

it('só aponta para imagens que existem e descreve a página para buscas', function () {
    $html = $this->get('http://localhost/')->getContent();

    preg_match_all('#/site/[\w-]+\.\w+#', $html, $files);
    expect($files[0])->not->toBeEmpty();
    foreach (array_unique($files[0]) as $file) {
        expect(public_path($file))->toBeFile();
    }

    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $data);
    expect(json_decode($data[1], true))->toMatchArray(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication'])
        ->and(json_decode($data[1], true)['offers'])->toHaveCount(Plan::available()->count());
    expect(substr_count($html, '<h1'))->toBe(1);
});
