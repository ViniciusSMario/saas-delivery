<?php

use App\Livewire\Tenant\Menu\Products\Form as ProductForm;
use App\Livewire\Tenant\Menu\Products\Index as ProductIndex;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\NextProductCode;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = provisionTenant();
    $this->owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);
    Product::query()->forceDelete();
    $this->pizzas = Category::firstOrCreate(['name' => 'Pizzas']);
    $this->drinks = Category::firstOrCreate(['name' => 'Bebidas']);
    $this->sweets = Category::firstOrCreate(['name' => 'Esfihas doces']);
});

function coded(Category $category, string ...$codes): void
{
    foreach ($codes as $code) {
        Product::create(['category_id' => $category->id, 'code' => $code, 'name' => "Produto {$code}", 'price_cents' => 1000]);
    }
}

it('sugere o próximo código seguindo a numeração da categoria', function () {
    expect(NextProductCode::for($this->pizzas->id))->toBe('101'); // cardápio sem nenhum código

    coded($this->pizzas, '101', '102', '104');
    coded($this->drinks, '301', '302');

    expect(NextProductCode::for($this->pizzas->id))->toBe('105')
        ->and(NextProductCode::for($this->drinks->id))->toBe('303')
        ->and(NextProductCode::for($this->sweets->id))->toBe('401') // categoria nova abre outra centena
        ->and(NextProductCode::for(null))->toBe('401');
});

it('continua a numeração corrida, pula os usados e mantém os zeros', function () {
    coded($this->pizzas, '1', '2');
    coded($this->drinks, '3', '4');
    expect(NextProductCode::for($this->pizzas->id))->toBe('5')
        ->and(NextProductCode::for($this->sweets->id))->toBe('5');

    Product::query()->forceDelete();
    coded($this->pizzas, '007', '7891000100103', 'PZ-90');
    expect(NextProductCode::for($this->pizzas->id))->toBe('008')
        ->and(NextProductCode::for($this->sweets->id))->toBe('008');
});

it('não reaproveita o código de um produto excluído', function () {
    coded($this->pizzas, '101', '102');
    Product::where('code', '102')->first()->delete();

    expect(NextProductCode::for($this->pizzas->id))->toBe('103');
});

it('produto novo já vem com o código, que acompanha a categoria até a pessoa digitar outro', function () {
    coded($this->pizzas, '101');
    coded($this->drinks, '201');
    $form = fn () => Livewire::actingAs($this->owner)->withQueryParams(['categoria' => $this->pizzas->id])->test(ProductForm::class);

    $form()->assertSet('code', '102')->assertSee('Próximo código livre')
        ->set('category_id', $this->drinks->id)->assertSet('code', '202')
        ->set('name', 'Suco')->set('price', '9,00')->call('save')->assertHasNoErrors();
    expect(Product::where('name', 'Suco')->value('code'))->toBe('202');

    $form()->set('code', 'X9')->set('category_id', $this->drinks->id)->assertSet('code', 'X9')->assertDontSee('Próximo código livre');

    // O código continua opcional: apagou, salva sem.
    $form()->set('code', '')->assertSee('Usar o próximo livre: 102')
        ->set('category_id', $this->drinks->id)->assertSet('code', '')
        ->set('name', 'Sem código')->set('price', '9,00')->call('save')->assertHasNoErrors();
    expect(Product::where('name', 'Sem código')->value('code'))->toBeNull();
});

it('produto antigo sem código oferece o próximo, sem mudar nada sozinho', function () {
    coded($this->pizzas, '101');
    $product = Product::create(['category_id' => $this->sweets->id, 'name' => 'Esfiha de Chocolate', 'price_cents' => 590]);
    $form = fn () => Livewire::actingAs($this->owner)->test(ProductForm::class, ['product' => $product->fresh()]);

    $form()->assertSet('code', '')->assertSee('Usar o próximo livre: 201')->call('save');
    expect($product->fresh()->code)->toBeNull();

    $form()->call('suggestCode')->assertSet('code', '201')->call('save')->assertHasNoErrors();
    expect($product->fresh()->code)->toBe('201');

    // Quem já tem código não é mexido, nem trocando de categoria.
    $form()->assertDontSee('Usar o próximo livre')->set('category_id', $this->pizzas->id)->assertSet('code', '201');
});

it('se o número sugerido for usado por outra pessoa antes de salvar, pega o seguinte e avisa', function () {
    coded($this->pizzas, '101');
    $form = Livewire::actingAs($this->owner)->withQueryParams(['categoria' => $this->pizzas->id])->test(ProductForm::class)->assertSet('code', '102');
    coded($this->pizzas, '102');

    $form->set('name', 'Portuguesa')->set('price', '50,00')->call('save')->assertHasNoErrors();
    expect(Product::where('name', 'Portuguesa')->value('code'))->toBe('103')
        ->and(session('status'))->toBe('Produto salvo com o código 103: o 102 acabou de ser usado em outro produto.');

    // Digitado à mão, o repetido continua sendo recusado.
    Livewire::actingAs($this->owner)->test(ProductForm::class)->set('code', '101')->set('name', 'Outra')->set('price', '50,00')->call('save')->assertHasErrors('code');
});

/** @return array<string, string|null> nome => código */
function codesByName(): array
{
    return Product::orderBy('id')->pluck('code', 'name')->all();
}

function uncoded(Category $category, string ...$names): void
{
    foreach ($names as $position => $name) {
        Product::create(['category_id' => $category->id, 'name' => $name, 'price_cents' => 1000, 'position' => $position + 1]);
    }
}

it('numera de uma vez os produtos sem código, mostrando antes de salvar', function () {
    foreach ([$this->pizzas, $this->drinks, $this->sweets] as $position => $category) {
        $category->update(['position' => $position + 1]);
    }
    uncoded($this->sweets, 'Chocolate');
    uncoded($this->pizzas, 'Calabresa', 'Portuguesa');
    uncoded($this->drinks, 'Suco');
    Product::where('name', 'Suco')->update(['is_active' => false]);

    $list = Livewire::actingAs($this->owner)->test(ProductIndex::class)
        ->assertSee('produtos estão')->assertDontSee('Confira os códigos')
        ->call('previewNumbering')->assertSee('Confira os códigos')->assertSeeHtmlInOrder(['Confira os códigos', 'Pizzas', '101', '102', 'Bebidas', '201', 'Esfihas doces', '301', 'Salvar 4 códigos']);
    expect(array_filter(codesByName()))->toBe([]); // só mostrou

    $list->call('cancelNumbering')->assertDontSee('Confira os códigos')
        ->call('previewNumbering')->call('saveNumbering')->assertHasNoErrors()
        ->assertDispatched('toast', message: '4 produtos ganharam código.')
        ->assertDontSee('sem código do PDV');
    expect(codesByName())->toBe(['Chocolate' => '301', 'Calabresa' => '101', 'Portuguesa' => '102', 'Suco' => '201'])
        ->and(AuditLog::where('action', 'products.numbered')->sole()->changes)->toBe(['produtos' => 4]);

    // Desfazer tira só o que ele deu; o que alguém já trocou à mão fica.
    Product::where('name', 'Suco')->update(['code' => 'S1']);
    $list->call('undoNumbering')->assertSee('sem código do PDV');
    expect(codesByName())->toBe(['Chocolate' => null, 'Calabresa' => null, 'Portuguesa' => null, 'Suco' => 'S1']);
});

it('ao numerar, respeita quem já tem código e continua cada categoria', function () {
    coded($this->pizzas, '101', '102');
    coded($this->drinks, '201');
    uncoded($this->pizzas, 'Atum');
    uncoded($this->drinks, 'Suco', 'Água');
    uncoded($this->sweets, 'Chocolate');

    Livewire::actingAs($this->owner)->test(ProductIndex::class)->call('previewNumbering')->call('saveNumbering')->assertHasNoErrors();

    expect(codesByName())->toBe([
        'Produto 101' => '101', 'Produto 102' => '102', 'Produto 201' => '201',
        'Atum' => '103', 'Suco' => '202', 'Água' => '203', 'Chocolate' => '301',
    ]);
});

it('se o cardápio mudou enquanto a pessoa conferia, não grava e mostra os códigos novos', function () {
    uncoded($this->pizzas, 'Calabresa');
    $list = Livewire::actingAs($this->owner)->test(ProductIndex::class)->call('previewNumbering');
    coded($this->drinks, '101');

    $list->call('saveNumbering')->assertHasErrors('numbering')->assertSee('O cardápio mudou enquanto você conferia')->assertSee('201');
    expect(Product::where('name', 'Calabresa')->value('code'))->toBeNull();

    $list->call('saveNumbering')->assertHasNoErrors();
    expect(Product::where('name', 'Calabresa')->value('code'))->toBe('201');
});

it('só quem cuida do cardápio numera', function () {
    uncoded($this->pizzas, 'Calabresa');

    Livewire::actingAs(createTenantUser($this->tenant, ['garcom']))->test(ProductIndex::class)->call('previewNumbering')->assertForbidden();
});
