<?php

use App\Livewire\Tenant\Fiscal\Index;
use App\Livewire\Tenant\Fiscal\Menu;
use App\Livewire\Tenant\Fiscal\Profiles;
use App\Livewire\Tenant\Menu\Categories;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\Actions\SaveFiscalProfile;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Fiscal\FiscalChecklist;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Fiscal\TaxRegime;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Support\PanelMenu;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Grupo fiscal direto na tabela, com o que não importa ao teste já preenchido. */
function fiscalProfile(string $name = 'Pratos', array $attributes = []): FiscalProfile
{
    return FiscalProfile::create($attributes + ['name' => $name, 'ncm' => '21069090', 'cfop' => '5101', 'icms_code' => '102']);
}

/** Situação de cada item da lista de pendências: ['company' => 'ok', ...]. */
function fiscalStatus(): array
{
    return collect(app(FiscalChecklist::class)->items())->flatten(1)->pluck('status', 'key')->all();
}

/** Campos que a tela manda para a ação, no regime e com os códigos do caso. */
function fiscalData(array $data): array
{
    return $data + [
        'name' => 'Grupo', 'ncm' => '21069090', 'cest' => null, 'origin' => 0, 'cfop' => '5101', 'icms_code' => '102',
        'icms_rate' => null, 'icms_reduction' => null, 'pis_cofins_cst' => null, 'ibs_cbs_class' => null,
    ];
}

beforeEach(function () {
    $this->tenant = provisionTenant('fis');
    inTenant($this->tenant, fn () => Setting::write(FiscalFeature::SETTING, true));
    $this->owner = createTenantUser($this->tenant);
});

it('só quem tem a permissão fiscal abre as telas', function () {
    $gerente = createTenantUser($this->tenant, ['gerente']);
    $caixa = createTenantUser($this->tenant, ['caixa']);

    foreach (['/fiscal', '/fiscal/grupos', '/fiscal/cardapio'] as $path) {
        $this->flushSession();
        $this->actingAs($gerente)->get(tenantUrl($this->tenant, $path))->assertOk();
        $this->flushSession();
        $this->actingAs($caixa)->get(tenantUrl($this->tenant, $path))->assertForbidden();
    }
});

it('vem desligada; o restaurante liga e desliga sem perder o que preencheu', function () {
    $new = provisionTenant('novo');
    $owner = createTenantUser($new);
    $this->actingAs($owner)->get(tenantUrl($new, '/fiscal'))->assertOk()->assertSee('Desligada')->assertSee('Ligar a parte fiscal')->assertDontSee('Grupos fiscais');
    foreach (['/fiscal/grupos', '/fiscal/cardapio', '/fiscal/previa'] as $path) {
        $this->get(tenantUrl($new, $path))->assertNotFound();
    }

    activateTenant($new);
    expect(FiscalFeature::enabled())->toBeFalse()
        ->and(collect(PanelMenu::pagesFor($owner))->pluck('label'))->toContain('Dados fiscais');

    Livewire::test(Index::class)
        ->call('setEnabled', true)->assertSee('Grupos fiscais')->assertSet('checkoutCpf', 'off')
        ->set('checkoutCpf', 'optional')->call('saveCheckoutCpf')
        ->set('tax_regime', '1')->call('save')->assertHasNoErrors();
    fiscalProfile();
    expect(CheckoutCpf::current())->toBe(CheckoutCpf::Optional);

    Livewire::test(Index::class)->call('setEnabled', false)->assertSee('Ligar a parte fiscal')->assertDontSee('Grupos fiscais');
    expect(FiscalFeature::enabled())->toBeFalse()->and(CheckoutCpf::current())->toBe(CheckoutCpf::Off);

    // Ligar de novo traz tudo de volta; repetir o clique não grava outra linha na auditoria.
    Livewire::test(Index::class)->call('setEnabled', true)->call('setEnabled', true)
        ->assertSet('checkoutCpf', 'optional')->assertSee('Desligar');
    expect(FiscalProfile::count())->toBe(1)
        ->and(FiscalSettings::current()->tax_regime)->toBe(TaxRegime::from(1))
        ->and(AuditLog::where('action', 'settings.updated')->get()->filter(fn ($log) => isset($log->changes['Parte fiscal'])))->toHaveCount(3);
});

it('com a chave desligada no servidor, as telas somem do menu e do endereço', function () {
    $labels = fn () => inTenant($this->tenant, fn () => collect(PanelMenu::pagesFor($this->owner))->pluck('label'));
    expect($labels())->toContain('Dados fiscais');

    config(['fiscal.enabled' => false]);

    expect($labels())->not->toContain('Dados fiscais')->toContain('Auditoria');
    foreach (['/fiscal', '/fiscal/grupos', '/fiscal/cardapio'] as $path) {
        $this->actingAs($this->owner)->get(tenantUrl($this->tenant, $path))->assertNotFound();
    }
});

it('a migration dá a permissão ao gerente que já existia e pode ser desfeita', function () {
    inTenant($this->tenant, fn () => DB::usingConnection('tenant', function () {
        $migration = require database_path('migrations/tenant/2026_12_29_000100_create_fiscal_tables.php');
        $granted = fn () => DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_id')
            ->where('permission', 'fiscal.manage')->pluck('slug')->all();

        $migration->down();
        expect($granted())->toBe([])
            ->and(Schema::hasTable('fiscal_profiles'))->toBeFalse()
            ->and(Schema::hasColumn('products', 'fiscal_profile_id'))->toBeFalse();

        $migration->up();
        expect($granted())->toBe(['gerente'])->and(Schema::hasColumn('products', 'fiscal_profile_id'))->toBeTrue();
    }));
});

it('salva regime, inscrição estadual e código do município', function () {
    activateTenant($this->tenant);
    Establishment::current()->fill(['trade_name' => 'Casa', 'state' => 'SP'])->save();

    $screen = Livewire::actingAs($this->owner)->test(Index::class)
        ->set('state_registration', '110.042.490.114')->set('city_code', '3550308')
        ->call('save')->assertHasErrors(['tax_regime' => 'required'])
        ->set('tax_regime', '1')->call('save')->assertHasNoErrors()
        ->assertSet('state_registration', '110042490114');

    $settings = FiscalSettings::sole();
    expect($settings->tax_regime)->toBe(TaxRegime::Simples)
        ->and($settings->state_registration)->toBe('110042490114')
        ->and($settings->city_code)->toBe('3550308');

    // Salvar sem mudar nada não enche a auditoria; mudar registra o antes e o depois.
    $screen->call('save');
    expect(AuditLog::where('action', 'fiscal_settings.updated')->count())->toBe(1);

    $screen->set('tax_regime', '3')->call('save')->assertHasNoErrors();
    expect(FiscalSettings::count())->toBe(1)
        ->and(AuditLog::where('action', 'fiscal_settings.updated')->latest('id')->first()->changes['tax_regime'])->toBe(['de' => 1, 'para' => 3]);
});

it('recusa inscrição "isento" e município de outro estado', function () {
    activateTenant($this->tenant);
    Establishment::current()->fill(['trade_name' => 'Casa', 'state' => 'SP'])->save();

    Livewire::actingAs($this->owner)->test(Index::class)
        ->set('tax_regime', '1')
        ->set('state_registration', 'ISENTO')
        ->set('city_code', '3304557')   // Rio de Janeiro
        ->call('save')
        ->assertHasErrors(['state_registration', 'city_code']);

    expect(FiscalSettings::count())->toBe(0);
});

it('recusa as combinações que a SEFAZ recusa', function (TaxRegime $regime, array $data, string $field) {
    activateTenant($this->tenant);

    try {
        app(SaveFiscalProfile::class)->handle(null, fiscalData($data), $regime);
        $errors = [];
    } catch (ValidationException $e) {
        $errors = array_keys($e->errors());
    }

    expect($errors)->toBe([$field])->and(FiscalProfile::count())->toBe(0);
})->with([
    'CST no Simples' => [TaxRegime::Simples, ['icms_code' => '40'], 'icms_code'],
    'CST no MEI' => [TaxRegime::Mei, ['icms_code' => '40'], 'icms_code'],
    'CSOSN no regime normal' => [TaxRegime::Normal, ['icms_code' => '102'], 'icms_code'],
    'CSOSN acima do sublimite' => [TaxRegime::SimplesExcess, ['icms_code' => '102'], 'icms_code'],
    'ST com CFOP de revenda comum' => [TaxRegime::Simples, ['icms_code' => '500', 'cfop' => '5102', 'cest' => '0301100'], 'cfop'],
    'CFOP de ST sem ST' => [TaxRegime::Simples, ['icms_code' => '102', 'cfop' => '5405'], 'cfop'],
    'ST sem CEST' => [TaxRegime::Normal, ['icms_code' => '60', 'cfop' => '5405'], 'cest'],
    'tributado sem alíquota' => [TaxRegime::Normal, ['icms_code' => '00'], 'icms_rate'],
    'redução sem percentual' => [TaxRegime::Normal, ['icms_code' => '20', 'icms_rate' => '18'], 'icms_reduction'],
]);

it('cria, edita e exclui um grupo pela tela', function () {
    activateTenant($this->tenant);
    FiscalSettings::create(['tax_regime' => 3]);

    $screen = Livewire::actingAs($this->owner)->test(Profiles::class)
        ->set('name', 'Pratos')->set('ncm', '2106.90.9')->set('cfop', '5101')->set('icms_code', '20')
        ->set('icms_rate', '18')->set('icms_reduction', '33,33')
        ->call('save')->assertHasErrors(['ncm'])
        ->set('ncm', '2106.90.90')->call('save')->assertHasNoErrors()->assertSet('name', '');

    $profile = FiscalProfile::sole();
    expect($profile->only('ncm', 'icms_rate', 'icms_reduction', 'cest'))
        ->toBe(['ncm' => '21069090', 'icms_rate' => '18.00', 'icms_reduction' => '33.33', 'cest' => null]);

    // Nome repetido (sem diferenciar maiúsculas) não passa.
    $screen->set('name', 'PRATOS')->set('ncm', '21069090')->set('cfop', '5101')->set('icms_code', '40')
        ->call('save')->assertHasErrors(['name']);

    // Trocar para um código sem alíquota não deixa a alíquota antiga para trás.
    $screen->call('edit', $profile->id)->assertSet('icms_reduction', '33,33')->assertHasNoErrors()
        ->set('icms_code', '40')->call('save')->assertHasNoErrors();
    expect($profile->fresh()->only('icms_code', 'icms_rate', 'icms_reduction'))
        ->toBe(['icms_code' => '40', 'icms_rate' => null, 'icms_reduction' => null]);

    // Em uso no cardápio, não sai.
    $category = Category::create(['name' => 'Pratos']);
    $category->forceFill(['fiscal_profile_id' => $profile->id])->save();
    $screen->call('delete', $profile->id)->assertHasErrors(['list']);

    $category->forceFill(['fiscal_profile_id' => null])->save();
    $screen->call('delete', $profile->id)->assertHasNoErrors();
    expect(FiscalProfile::count())->toBe(0)
        ->and(AuditLog::where('action', 'like', 'fiscal_profile.%')->orderBy('id')->pluck('action')->all())
        ->toBe(['fiscal_profile.created', 'fiscal_profile.updated', 'fiscal_profile.deleted']);
});

it('sem regime escolhido, a tela de grupos pede o regime antes', function () {
    activateTenant($this->tenant);

    Livewire::actingAs($this->owner)->test(Profiles::class)
        ->assertSee('Escolha antes o regime')->assertDontSee('Novo grupo')
        ->call('save')->assertHasErrors(['list']);
});

it('o modelo só preenche o formulário e deixa a ST para a pessoa decidir', function () {
    activateTenant($this->tenant);
    FiscalSettings::create(['tax_regime' => 1]);

    Livewire::actingAs($this->owner)->test(Profiles::class)
        ->call('useTemplate', 'dishes')
        ->assertSet('ncm', '21069090')->assertSet('icms_code', '102')->assertSet('ibs_cbs_class', '200047')
        ->assertSee('confirme com o seu contador')
        ->call('useTemplate', 'sodas')
        ->assertSet('ncm', '22021000')->assertSet('cfop', '')->assertSet('icms_code', '')
        ->call('save')->assertHasErrors(['cfop', 'icms_code'])
        ->call('useTemplate', 'inexistente');

    expect(FiscalProfile::count())->toBe(0);
});

it('o produto segue a categoria, a não ser que tenha um grupo próprio', function () {
    activateTenant($this->tenant);
    $drinks = Category::create(['name' => 'Bebidas']);
    $soda = Product::create(['category_id' => $drinks->id, 'name' => 'Refrigerante', 'price_cents' => 600]);
    $juice = Product::create(['category_id' => $drinks->id, 'name' => 'Suco', 'price_cents' => 900]);
    Product::create(['category_id' => $drinks->id, 'name' => 'Fora do cardápio', 'price_cents' => 900, 'is_active' => false]);
    $sides = AddonGroup::create(['name' => 'Bebida do combo', 'min_choices' => 0, 'max_choices' => 1]);
    $sodas = fiscalProfile('Refrigerantes');
    $juices = fiscalProfile('Sucos');
    $pending = fn () => Product::active()->withoutFiscalProfile()->orderBy('name')->pluck('name')->all();

    expect($pending())->toBe(['Refrigerante', 'Suco']);

    $screen = Livewire::actingAs($this->owner)->test(Menu::class)
        ->assertSee('2 produtos sem grupo')
        ->call('assignProduct', $juice->id, (string) $juices->id)->assertSee('1 produto sem grupo');
    expect($pending())->toBe(['Refrigerante']);

    $screen->call('assignCategory', $drinks->id, (string) $sodas->id)->assertSee('Todos os produtos ativos têm grupo')
        ->call('assignAddonGroup', $sides->id, (string) $sodas->id)
        ->call('toggleCategory', $drinks->id)->assertSee('Segue a categoria (Refrigerantes)');
    expect($pending())->toBe([])
        ->and($soda->fresh()->fiscal_profile_id)->toBeNull()
        ->and($juice->fresh()->fiscal_profile_id)->toBe($juices->id)
        ->and($sides->fresh()->fiscal_profile_id)->toBe($sodas->id);

    // Editar a categoria na tela do cardápio não apaga o grupo fiscal dela.
    Livewire::actingAs($this->owner)->test(Categories::class)
        ->call('edit', $drinks->id)->set('name', 'Bebidas geladas')->call('save')->assertHasNoErrors();
    expect($drinks->fresh()->only('name', 'fiscal_profile_id'))->toBe(['name' => 'Bebidas geladas', 'fiscal_profile_id' => $sodas->id]);

    // Escolher o mesmo grupo de novo não registra nada.
    $before = AuditLog::count();
    $screen->call('assignProduct', $juice->id, (string) $juices->id);
    expect(AuditLog::count())->toBe($before);

    // Tirar o grupo da categoria devolve a pendência, menos para quem tem um próprio.
    $screen->call('assignCategory', $drinks->id, '');
    expect($pending())->toBe(['Refrigerante']);
});

it('a lista de pendências aponta o que falta e fica completa', function () {
    $this->travelTo('2026-12-29 12:00');
    activateTenant($this->tenant);
    $establishment = Establishment::current();
    $establishment->fill(['trade_name' => 'Casa', 'legal_name' => null, 'document' => '11.222.333/0001-80', 'state' => 'SP'])->save();

    expect(fiscalStatus())->toBe([
        'company' => 'pending', 'address' => 'pending', 'tax_regime' => 'pending', 'state_registration' => 'pending', 'city_code' => 'pending',
        'checkout_cpf' => 'notice', 'profiles' => 'pending', 'products' => 'pending',
    ]);

    $establishment->fill([
        'legal_name' => 'Casa Ltda', 'document' => '11.222.333/0001-81', 'zip_code' => '01310-100', 'street' => 'Avenida Paulista',
        'number' => '1', 'district' => 'Bela Vista', 'city' => 'São Paulo',
    ])->save();
    $settings = FiscalSettings::create(['tax_regime' => 1, 'state_registration' => '110042490114', 'city_code' => '3550308']);
    $profile = fiscalProfile();
    $category = Category::create(['name' => 'Pratos']);
    Product::create(['category_id' => $category->id, 'name' => 'Feijoada', 'price_cents' => 4500]);

    expect(array_filter(fiscalStatus(), fn ($s) => $s !== 'ok'))->toBe(['checkout_cpf' => 'notice', 'products' => 'pending', 'ibs_cbs' => 'notice']);
    $this->actingAs($this->owner);
    Livewire::test(Index::class)->assertSee('Feijoada')->assertSee('Falta 1 item')->assertSee('01/03/2027');

    $category->forceFill(['fiscal_profile_id' => $profile->id])->save();
    $profile->update(['ibs_cbs_class' => '200047']);
    Setting::write(CheckoutCpf::SETTING, 'delivery');
    expect(array_unique(array_values(fiscalStatus())))->toBe(['ok']);
    Livewire::test(Index::class)->assertSee('Cadastro completo')->assertSee('ainda não emite nota');

    // CPF não serve, e o código do município tem de ser do estado do endereço.
    $establishment->fill(['document' => '529.982.247-25', 'state' => 'RJ'])->save();
    expect(array_filter(fiscalStatus(), fn ($s) => $s !== 'ok'))->toBe(['company' => 'pending', 'city_code' => 'pending']);

    // Trocar o regime invalida os códigos de ICMS dos grupos.
    $settings->update(['tax_regime' => 3]);
    expect(fiscalStatus()['profiles'])->toBe('pending');
});

it('IBS e CBS: obrigatório no regime normal, com data no Simples e fora do MEI', function () {
    activateTenant($this->tenant);
    fiscalProfile();
    $status = function (int $regime) {
        FiscalSettings::query()->delete();
        FiscalSettings::create(['tax_regime' => $regime]);

        return fiscalStatus()['ibs_cbs'] ?? null;
    };

    $this->travelTo('2027-02-28 23:00');
    expect($status(1))->toBe('notice')->and($status(3))->toBe('pending')->and($status(4))->toBeNull();

    $this->travelTo('2027-03-01 12:00');
    expect($status(1))->toBe('pending')->and($status(2))->toBe('pending')->and($status(4))->toBeNull();
});
