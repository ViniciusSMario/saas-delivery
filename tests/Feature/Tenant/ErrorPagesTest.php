<?php

use App\Http\ErrorPage;
use App\Tenancy\Enums\TenantStatus;
use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Página de erro com o que houve e um botão que funciona, para o cliente, a equipe e o site.

it('no cardápio, o erro leva de volta ao cardápio ou aos pedidos', function () {
    $tenant = provisionTenant();

    $this->get(tenantUrl($tenant, '/cardapio/nao-existe'))->assertNotFound()
        ->assertSee($tenant->name)->assertSee('O cardápio continua no ar.')->assertSee('href="/cardapio"', false);

    $this->get(tenantUrl($tenant, '/cardapio/pedido/'.Str::random(32)))->assertNotFound()
        ->assertSee('Pedido não encontrado')->assertSee('href="/cardapio#pedidos"', false);

    $this->get(tenantUrl($tenant, '/cardapio/mesa/'.Str::random(24)))->assertNotFound()
        ->assertSee('Este QR code não vale mais')->assertSee('Chame o garçom');

    // Mesmo cardápio pelo endereço central: o botão mantém o restaurante.
    $this->get('http://'.config('tenancy.central_domains')[0]."/cardapio/{$tenant->slug}/pedido/".Str::random(32))->assertNotFound()
        ->assertSee("href=\"/cardapio/{$tenant->slug}#pedidos\"", false);
});

it('no painel, explica a falta de acesso e volta ao início', function () {
    $tenant = provisionTenant();

    $this->get(tenantUrl($tenant, '/tela-que-nao-existe'))->assertNotFound()
        ->assertSee('Ver o cardápio')->assertSee('Entrar no painel');

    $this->actingAs(createTenantUser($tenant, ['caixa']))->get(tenantUrl($tenant, '/usuarios'))->assertForbidden()
        ->assertSee('Você não tem acesso a esta tela')->assertSee('Peça ao responsável pelo restaurante')
        ->assertDontSee('This action is unauthorized');
});

it('não oferece um cardápio que não abre', function () {
    $this->get('http://restaurante-que-nao-existe.test/cardapio')->assertNotFound()
        ->assertSee('Este endereço não está em uso')->assertDontSee('Ver o cardápio');

    $tenant = provisionTenant();
    $tenant->forceFill(['status' => TenantStatus::Provisioning])->save();
    $this->get(tenantUrl($tenant, '/cardapio'))->assertNotFound()->assertDontSee('Ver o cardápio');

    $this->get('http://'.config('tenancy.central_domains')[0].'/nao-existe')->assertNotFound()->assertSee('Ir para o início');
});

it('tentar de novo volta para a página de onde o envio saiu, nunca para outro site', function () {
    $retry = function (string $method, ?string $referer) {
        $request = Request::create('http://loja.test/cardapio/pedido', $method);
        $referer && $request->headers->set('referer', $referer);

        return ErrorPage::for($request, new HttpException(419))['actions'][0];
    };

    expect($retry('POST', 'http://loja.test/cardapio/pedido?x=1'))->toBe(['Atualizar a página', 'http://loja.test/cardapio/pedido?x=1'])
        ->and($retry('POST', 'https://outro-site.com/golpe'))->toBe(['Atualizar a página', '/'])
        ->and($retry('GET', null))->toBe(['Atualizar a página', '/cardapio/pedido']);
});

it('no erro do servidor, não mostra detalhe técnico e manda conferir os pedidos antes de repetir', function () {
    $page = ErrorPage::for(Request::create('http://loja.test/cardapio/pedido', 'GET'), new RuntimeException('SQLSTATE[08006] could not connect'));

    expect($page['status'])->toBe(500)
        ->and($page['text'])->toContain('aba Pedidos')->not->toContain('SQLSTATE')
        ->and($page['actions'][1])->toBe(['Ver meus pedidos', '/cardapio#pedidos'])
        ->and(ErrorPage::for(Request::create('http://loja.test/x'), new NotFoundHttpException('No query results for model [App\Order]'))['text'])->not->toContain('query');
});

it('monta a página de manutenção do deploy, que serve para todos os endereços', function () {
    // Como o "artisan down --render" faz: na linha de comando, antes de alguém abrir qualquer página.
    (new RegisterErrorViewPaths)();
    $html = view('errors::503', ['retryAfter' => 30])->render();

    expect($html)->toContain('Voltamos já')->toContain('Erro 503')
        // Link vazio reabre a página em que a pessoa está: o cliente no cardápio não cai no login do painel.
        ->toContain('<a href="">Tentar de novo</a>')
        ->and($html)->not->toMatch('#(href|src|url)=?\(?["\']https?://#');
});
