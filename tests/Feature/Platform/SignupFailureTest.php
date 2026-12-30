<?php

use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use Database\Seeders\Tenant\TenantDatabaseSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Fixtures\FailingSeeder;

// Cadastro que falha: a pessoa tenta de novo com os mesmos dados, sem perder o endereço que escolheu.

beforeEach(fn () => RateLimiter::clear('signup:127.0.0.1'));

function trySignup(string $slug, array $extra = []): mixed
{
    return test()->from('http://localhost/cadastro')->post('http://localhost/cadastro', $extra + [
        'name' => 'Cantina da Bia', 'slug' => $slug, 'owner_name' => 'Bia', 'email' => 'bia@exemplo.com',
        'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123', 'plan' => 'profissional', 'terms' => '1',
    ]);
}

it('se a criação falhar no meio, os dados voltam e o endereço continua livre', function () {
    Notification::fake();
    $slug = 'cantina-'.Str::lower(Str::random(6));
    config(['tenancy.seeder' => FailingSeeder::class]);

    trySignup($slug)->assertRedirect('http://localhost/cadastro')->assertSessionHasErrors('signup');
    $this->get('http://localhost/cadastro')->assertOk()
        ->assertSee('Não conseguimos criar sua conta agora')->assertSee('value="Bia"', false)->assertDontSee('senha-forte-123');

    config(['tenancy.seeder' => TenantDatabaseSeeder::class]);
    trySignup($slug)->assertRedirect('http://localhost/cadastro/pronto');
    expect(Tenant::where('slug', $slug)->sole()->status)->toBe(TenantStatus::Active);
});

it('com o e-mail fora do ar, a conta é criada do mesmo jeito', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    $slug = 'cantina-'.Str::lower(Str::random(6));

    trySignup($slug)->assertRedirect('http://localhost/cadastro/pronto');

    $tenant = Tenant::where('slug', $slug)->sole();
    $owner = inTenant($tenant, fn () => \App\Modules\Access\Models\User::sole());
    $this->actingAs($owner)->from(tenantUrl($tenant, '/'))->post(tenantUrl($tenant, '/confirmar-email/reenviar'))
        ->assertRedirect(tenantUrl($tenant, '/'))->assertSessionHas('error');
});

it('endereço em uso não gasta o limite de cadastros', function () {
    Notification::fake();
    $slug = 'cantina-'.Str::lower(Str::random(6));
    trySignup($slug)->assertRedirect('http://localhost/cadastro/pronto');

    foreach (range(1, config('platform.signup_per_hour') + 1) as $i) {
        trySignup($slug)->assertSessionHasErrors(['slug' => 'Este endereço já está em uso. Escolha outro.']);
    }

    $this->get('http://localhost/cadastro')->assertSee('Confira os campos marcados abaixo. A senha precisa ser digitada de novo.');
});
