<?php

use Illuminate\Mail\Markdown;

it('a logo do sistema aparece no site, na entrada, no painel e no cardápio, sem tomar o lugar do restaurante', function () {
    // Site: letras brancas no cabeçalho tomate.
    foreach (['/', '/cadastro', '/termos', '/privacidade'] as $path) {
        $this->get('http://localhost'.$path)->assertOk()
            ->assertSee('src="/marca/commy-negativo.svg"', false)
            ->assertSee('href="/marca/icone.svg"', false)
            ->assertSee('href="/marca/icone-180.png"', false);
    }

    // Admin da plataforma.
    $this->get('http://'.config('tenancy.platform_domain').'/login')->assertOk()
        ->assertSee('src="/marca/commy-negativo.svg"', false)->assertSee('Admin da plataforma');

    // Restaurante: o nome dele no alto, a logo do sistema só assina.
    $tenant = provisionTenant('marca');
    $this->get(tenantUrl($tenant, '/login'))->assertOk()
        ->assertSeeInOrder(['<h1>'.e($tenant->name).'</h1>', 'src="/marca/commy-negativo.svg"'], false)
        ->assertSee('href="/app-icon/apple.png', false)
        ->assertDontSee('icone-180.png');

    // Aba do cardápio: o ícone é o do restaurante.
    $this->get(tenantUrl($tenant, '/cardapio'))->assertOk()
        ->assertSee('rel="icon" type="image/png" sizes="192x192" href="'.tenantUrl($tenant, '/cardapio/app-icon/192.png'), false)
        ->assertDontSee('/marca/icone.svg');

    skipOnboarding($tenant);
    $this->actingAs(createTenantUser($tenant))->get(tenantUrl($tenant, '/'))->assertOk()
        ->assertSee('src="/marca/commy.svg"', false);
});

it('o e-mail leva a logo do sistema, ou o nome do restaurante quando a mensagem é dele', function () {
    config(['app.url' => 'https://sistema.test']);
    $data = ['level' => 'default', 'introLines' => ['Oi'], 'outroLines' => [], 'actionText' => null];
    $render = fn (array $extra = []) => (string) app(Markdown::class)->render('notifications::email', $data + $extra);

    // PNG com endereço completo: programas de e-mail não mostram SVG nem endereço relativo.
    expect($render())->toContain('src="https://sistema.test/marca/commy-email.png"')
        ->and($render(['brand' => 'Bar & Cia']))->toContain('Bar &amp; Cia')->not->toContain('&amp;amp;')->not->toContain('commy-email.png');
});

it('os arquivos da marca existem e têm o tamanho certo', function () {
    foreach (['commy.svg', 'commy-negativo.svg', 'icone.svg'] as $file) {
        expect(simplexml_load_file(public_path("marca/{$file}")))->not->toBeFalse();
    }

    foreach (['icone-180.png' => [180, 180], 'icone-512.png' => [512, 512], 'commy-email.png' => [420, 138]] as $file => $size) {
        expect(array_slice(getimagesize(public_path("marca/{$file}")), 0, 2))->toBe($size);
    }

    expect(array_slice(getimagesize(public_path('site/compartilhar.jpg')), 0, 2))->toBe([1200, 630])
        ->and(filesize(public_path('favicon.ico')))->toBeGreaterThan(0);
});
