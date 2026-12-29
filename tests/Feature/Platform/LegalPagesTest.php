<?php

use App\Platform\SystemHealth;
use App\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

function legalCheck(): array
{
    return collect(app(SystemHealth::class)->checks())->firstWhere('key', 'legal');
}

it('publica os termos e a privacidade, com link no cadastro, no site e no checkout', function () {
    $this->get('http://localhost/termos')->assertOk()->assertSee('Termos de uso')->assertSee('Rascunho.')->assertSee('[preencher: razão social ou nome]');
    $this->get('http://localhost/privacidade')->assertOk()->assertSee('Política de privacidade')->assertSee('Lei 13.709/2018');

    foreach (['http://localhost/', 'http://localhost/cadastro'] as $url) {
        $this->get($url)->assertSee('http://localhost/termos')->assertSee('http://localhost/privacidade');
    }

    $this->get(tenantUrl(tenantBySlug('teste1'), '/cardapio/pedido'))->assertOk()->assertSee('http://localhost/privacidade');
});

it('avisa na saúde enquanto faltam dados ou a revisão, e então tira a faixa de rascunho', function () {
    expect(legalCheck())->status->toBe('warning')->message->toContain('LEGAL_*');

    config(['platform.legal' => ['name' => 'Exemplo Ltda', 'document' => '11.222.333/0001-81', 'address' => 'Rua A, 1', 'city' => 'Campinas/SP',
        'email' => 'contato@exemplo.test', 'providers' => 'Hospedagem X', 'reviewed' => false] + config('platform.legal')]);
    expect(legalCheck())->status->toBe('warning')->message->toContain('LEGAL_REVIEWED');

    config(['platform.legal.reviewed' => true]);
    expect(legalCheck())->status->toBe('ok');
    $this->get('http://localhost/termos')->assertSee('Exemplo Ltda')->assertDontSee('Rascunho.')->assertDontSee('[preencher');
});

it('guarda no cadastro qual versão dos termos foi aceita', function () {
    Notification::fake();
    RateLimiter::clear('signup:127.0.0.1');
    $slug = 'termos-'.strtolower(str()->random(6));

    $this->post('http://localhost/cadastro', [
        'name' => 'Aceite', 'slug' => $slug, 'owner_name' => 'Dona', 'email' => $slug.'@restaurante.com',
        'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123', 'plan' => 'essencial', 'terms' => '1',
    ])->assertRedirect();

    $event = Tenant::where('slug', $slug)->firstOrFail()->events()->where('type', 'self_signup')->sole();
    expect($event->payload['terms'])->toBe(config('platform.legal.version'));
});
