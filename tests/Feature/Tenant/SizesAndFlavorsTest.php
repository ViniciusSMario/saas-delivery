<?php

use App\Livewire\Tenant\Menu\Categories;
use App\Livewire\Tenant\Menu\CategorySizes;
use App\Livewire\Tenant\Menu\Combos\Form as ComboForm;
use App\Livewire\Tenant\Menu\Products\Form as ProductForm;
use App\Livewire\Tenant\Orders\Counter;
use App\Livewire\Tenant\Stock\Recipes;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Menu\Actions\SaveCombo;
use App\Modules\Menu\Actions\SaveProduct;
use App\Modules\Menu\FlavorPriceRule;
use App\Modules\Menu\Import\MenuImporter;
use App\Modules\Menu\Import\MenuSpreadsheet;
use App\Modules\Menu\Import\MenuTemplates;
use App\Modules\Menu\InvalidChoice;
use App\Modules\Menu\ItemChoice;
use App\Modules\Menu\Models\Addon;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\CategorySize;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Reports\SalesReport;
use App\Modules\Stock\Actions\SaveRecipe;
use App\Modules\Stock\Models\StockItem;
use App\Modules\Stock\Models\Unit;
use App\Modules\Stock\StockLedger;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\Models\DiningTable;
use App\Support\Money;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Pizzaria: broto (não divide, gasta 40% da ficha) e grande (2 sabores).
 * Calabresa 30/50, Portuguesa 34/61, Nordestina só grande (70), Calzone com preço único (38).
 *
 * @return array<string, mixed>
 */
function pizzeria(): array
{
    $tenant = provisionTenant('meia');
    activateTenant($tenant);
    OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '00:00', 'closes_at' => '23:59']);

    // Sabor mais caro: os preços esperados nos testes ficam fáceis de conferir. O padrão é a média.
    $category = Category::create(['name' => 'Pizzas', 'flavor_price_rule' => FlavorPriceRule::Highest]);
    $broto = CategorySize::create(['category_id' => $category->id, 'name' => 'Broto', 'stock_percent' => 40, 'position' => 0]);
    $grande = CategorySize::create(['category_id' => $category->id, 'name' => 'Grande', 'max_flavors' => 2, 'position' => 1]);

    $save = fn (string $name, string $price, array $sizes = []) => app(SaveProduct::class)->handle(null, [
        'category_id' => $category->id, 'name' => $name, 'price' => Money::parse($price), 'sizes' => array_map(Money::parse(...), $sizes),
    ]);

    $calabresa = $save('Calabresa', '0', [$broto->id => '30', $grande->id => '50']);
    $portuguesa = $save('Portuguesa', '0', [$broto->id => '34', $grande->id => '61']);
    $nordestina = $save('Nordestina', '0', [$grande->id => '70']);
    $calzone = $save('Calzone', '38');

    return compact('tenant', 'category', 'broto', 'grande', 'calabresa', 'portuguesa', 'nordestina', 'calzone');
}

function pizzaLine(Product $product, ?CategorySize $size, array $flavors = [], array $extra = []): array
{
    return $extra + [
        'type' => 'product', 'id' => $product->id, 'quantity' => 1,
        'size_id' => $size?->id, 'flavors' => array_map(fn (Product $p) => $p->id, $flavors),
    ];
}

function sellPizza(array ...$lines): Order
{
    return app(PlaceOrder::class)->handle([
        'lines' => $lines, 'fulfillment' => 'pickup', 'customer' => ['name' => 'Rita', 'phone' => '11977775555'], 'payment_method' => 'pix',
    ], OrderSource::Online);
}

/** Mensagem do erro ao vender, para conferir o que a pessoa lê. */
function pizzaError(array $line): string
{
    try {
        sellPizza($line);
    } catch (ValidationException $e) {
        return collect($e->errors())->flatten()->first();
    }

    return 'vendeu';
}

it('cobra pelo sabor mais caro ou pela média, sem perder centavo', function () {
    expect(FlavorPriceRule::Highest->price([5000, 6100]))->toBe(6100)
        ->and(FlavorPriceRule::Average->price([5000, 6100]))->toBe(5550)
        ->and(FlavorPriceRule::Average->price([5000, 5001]))->toBe(5001)       // meio centavo sobe
        ->and(FlavorPriceRule::Average->price([1000, 1000, 1001]))->toBe(1000)
        ->and(FlavorPriceRule::Average->price([4990]))->toBe(4990);
});

it('vende por tamanho e meio a meio, com o retrato dos sabores no pedido', function () {
    $p = pizzeria();

    $order = sellPizza(
        pizzaLine($p['calabresa'], $p['broto'], extra: ['quantity' => 2]),
        pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']]),
        pizzaLine($p['calzone'], null),
    );
    [$small, $half, $calzone] = $order->items()->with('flavors')->orderBy('id')->get()->all();

    expect($small->only(['name', 'size_name', 'stock_percent']))->toBe(['name' => 'Calabresa (Broto)', 'size_name' => 'Broto', 'stock_percent' => 40])
        ->and($small->total_cents->format())->toBe('R$ 60,00')
        ->and($small->flavors)->toHaveCount(0)
        ->and($half->name)->toBe('1/2 Calabresa + 1/2 Portuguesa (Grande)')
        ->and($half->product_id)->toBe($p['calabresa']->id)
        ->and($half->unit_price_cents->format())->toBe('R$ 61,00')
        ->and($half->flavors->map->label()->all())->toBe(['1/2 Calabresa', '1/2 Portuguesa'])
        ->and($half->flavors->map(fn ($f) => $f->price_cents->cents)->all())->toBe([5000, 6100])
        ->and($calzone->only(['name', 'size_name', 'stock_percent']))->toBe(['name' => 'Calzone', 'size_name' => null, 'stock_percent' => 100])
        ->and($order->total_cents->format())->toBe('R$ 159,00');

    // O dono troca a regra: vale para o próximo pedido, o antigo não muda.
    $p['category']->update(['flavor_price_rule' => FlavorPriceRule::Average]);
    $next = sellPizza(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']]));
    expect($next->total_cents->format())->toBe('R$ 55,50')->and($half->fresh()->total_cents->format())->toBe('R$ 61,00');
});

it('recusa tamanho e sabores que o cardápio não vende', function () {
    $p = pizzeria();
    $other = Category::create(['name' => 'Bebidas']);
    $soda = Product::create(['category_id' => $other->id, 'name' => 'Refri', 'price_cents' => Money::parse('8')]);

    expect(pizzaError(pizzaLine($p['calabresa'], null)))->toBe('Calabresa: escolha o tamanho.')
        ->and(pizzaError(pizzaLine($p['nordestina'], $p['broto'])))->toBe('Nordestina: o tamanho escolhido não está mais disponível.')
        ->and(pizzaError(pizzaLine($p['calzone'], $p['grande'])))->toBe('Calzone: o tamanho escolhido não está mais disponível.')
        ->and(pizzaError(pizzaLine($p['calabresa'], $p['broto'], [$p['portuguesa']])))->toBe('Calabresa (Broto) não pode ser dividido em sabores.')
        ->and(pizzaError(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa'], $p['nordestina']])))->toBe('Calabresa: escolha até 2 sabores.')
        ->and(pizzaError(pizzaLine($p['calabresa'], $p['grande'], [$p['calabresa']])))->toBe('Calabresa foi escolhido duas vezes.')
        ->and(pizzaError(pizzaLine($p['calabresa'], $p['grande'], [$p['calzone']])))->toBe('Calzone não é vendido no tamanho Grande.')
        ->and(pizzaError(pizzaLine($p['calabresa'], $p['grande'], [$soda])))->toBe('Calabresa: um dos sabores escolhidos não está mais no cardápio.')
        ->and(pizzaError(pizzaLine($p['calzone'], null, [$p['calabresa']])))->toBe('Calzone não pode ser dividido em sabores.');

    $p['portuguesa']->update(['is_available' => false]);
    expect(pizzaError(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']])))->toBe('Portuguesa está esgotado no momento.');

    $p['grande']->update(['is_active' => false]);
    expect(pizzaError(pizzaLine($p['calabresa'], $p['grande'])))->toBe('Calabresa: o tamanho escolhido não está mais disponível.')
        ->and(Order::count())->toBe(0);

    // Lixo vindo do navegador não derruba a leitura.
    expect(ItemChoice::read(['size_id' => ['x'], 'flavors' => 'abc']))->toBe(['size_id' => null, 'flavors' => []])
        ->and(ItemChoice::read(['size_id' => '7', 'flavors' => ['3', ['a'], 5, 6, 8, 9]])['flavors'])->toBe([3, 5, 6]);
});

it('categoria sem tamanhos também divide em sabores', function () {
    $tenant = provisionTenant('fatias');
    activateTenant($tenant);
    $category = Category::create(['name' => 'Pizzas', 'max_flavors' => 3]);
    $products = collect(['A' => '30', 'B' => '33', 'C' => '36'])
        ->map(fn ($price, $name) => Product::create(['category_id' => $category->id, 'name' => $name, 'price_cents' => Money::parse($price)]));
    $all = Product::with(ItemChoice::RELATIONS)->get()->keyBy('id');
    $make = fn (array $others) => ItemChoice::make($all[$products['A']->id], null, $others, $all);

    expect($make([$products['B']->id, $products['C']->id])->name())->toBe('1/3 A + 1/3 B + 1/3 C')
        ->and($make([$products['B']->id, $products['C']->id])->price->format())->toBe('R$ 33,00') // o padrão é a média
        ->and($make([])->name())->toBe('A')
        ->and(fn () => $make([$products['B']->id, $products['C']->id, 999]))->toThrow(InvalidChoice::class, 'A: escolha até 3 sabores.');
});

it('o dono cadastra tamanhos, sabores e preços numa tela só', function () {
    $tenant = provisionTenant('cadastro');
    activateTenant($tenant);
    $owner = createTenantUser($tenant, ['dono']);
    $category = Category::create(['name' => 'Pizzas']);
    $calabresa = Product::create(['category_id' => $category->id, 'name' => 'Calabresa', 'price_cents' => Money::parse('45')]);
    $calzone = Product::create(['category_id' => $category->id, 'name' => 'Calzone', 'price_cents' => Money::parse('38')]);

    $page = Livewire::actingAs($owner)->test(CategorySizes::class, ['category' => $category])
        ->assertSee('Sem tamanhos, cada produto tem um preço só.')
        ->call('addSize', 'Broto')->call('addSize', 'Grande')
        ->assertSee('Preço de cada produto')->assertSee('hoje R$ 45,00');
    [$broto, $grande] = array_keys($page->get('sizes'));

    $page->set("sizes.{$broto}.name", '')->set("prices.{$calabresa->id}.{$grande}", 'abc')->call('save')
        ->assertHasErrors(["sizes.{$broto}.name", "prices.{$calabresa->id}.{$grande}"])
        ->set("sizes.{$broto}.name", 'grande ')->set("prices.{$calabresa->id}.{$grande}", '59,90')->call('save')
        ->assertHasErrors(["sizes.{$grande}.name" => 'Já existe um tamanho com este nome.'])
        ->set("sizes.{$broto}.name", 'Broto')->set("sizes.{$grande}.max_flavors", 2)->assertSee('O sabor mais caro')
        ->assertSet('rule', 'average')->set('rule', 'highest')->set("prices.{$calabresa->id}.{$broto}", '29,90')
        ->call('moveSize', $grande, -1)
        ->call('save')->assertHasNoErrors()->assertRedirect(route('menu.categories'));

    expect($category->fresh()->flavor_price_rule)->toBe(FlavorPriceRule::Highest)
        ->and($category->sizes()->pluck('max_flavors', 'name')->all())->toBe(['Grande' => 2, 'Broto' => 1])
        ->and($calabresa->fresh()->price_cents->format())->toBe('R$ 29,90')      // o menor, para o "a partir de"
        ->and($calabresa->fresh()->sizes)->toHaveCount(2)
        ->and($calzone->fresh()->isSized())->toBeFalse()
        ->and($calzone->fresh()->price_cents->format())->toBe('R$ 38,00');
    Livewire::actingAs($owner)->test(Categories::class)->assertSee('2 tamanhos, até 2 sabores');

    // Tamanho usado num combo não some por engano; sem o combo, sai com os preços dele.
    $size = $category->sizes()->where('name', 'Broto')->sole();
    $combo = app(SaveCombo::class)->handle(null, ['name' => 'Solteiro', 'price' => Money::parse('35')], [['product_id' => $calabresa->id, 'size_id' => $size->id, 'quantity' => 1]]);
    $page = Livewire::actingAs($owner)->test(CategorySizes::class, ['category' => $category->fresh()])->call('removeSize', "s{$size->id}")->call('save')
        ->assertHasErrors('sizes')->assertSee('O tamanho Broto está no combo Solteiro.');
    app(SaveCombo::class)->delete($combo);
    $page->call('save')->assertHasNoErrors();
    expect($calabresa->fresh()->price_cents->format())->toBe('R$ 59,90')->and(CategorySize::count())->toBe(1);

    Livewire::actingAs(createTenantUser($tenant, ['garcom']))->test(CategorySizes::class, ['category' => $category])->call('save')->assertForbidden();
});

it('o cadastro do produto aceita preço por tamanho ou único e acompanha a categoria', function () {
    $p = pizzeria();
    $owner = createTenantUser($p['tenant'], ['dono']);
    $drinks = Category::create(['name' => 'Bebidas']);

    Livewire::actingAs($owner)->test(ProductForm::class)
        ->set('category_id', $p['category']->id)->assertSet('bySize', true)->assertSee('Preço em cada tamanho')
        ->set('name', 'Atum')->call('save')->assertHasErrors('bySize')
        ->set("sizePrices.{$p['grande']->id}", '64,90')->call('save')->assertHasNoErrors();
    $tuna = Product::where('name', 'Atum')->sole();
    expect($tuna->price_cents->format())->toBe('R$ 64,90')->and($tuna->sizeOptions()->map(fn ($s) => $s->size->name)->all())->toBe(['Grande']);

    // Mudou de categoria: os tamanhos da antiga não vão junto.
    Livewire::actingAs($owner)->test(ProductForm::class, ['product' => $tuna])
        ->assertSet('bySize', true)->assertSet("sizePrices.{$p['grande']->id}", '64,90')
        ->set('category_id', $drinks->id)->assertSet('bySize', false)->assertSet('sizePrices', [])
        ->set('price', '20')->call('save')->assertHasNoErrors();
    expect($tuna->fresh()->isSized())->toBeFalse()->and($tuna->fresh()->price_cents->format())->toBe('R$ 20,00');
});

it('o PDV e a comanda escolhem tamanho e sabores', function () {
    $p = pizzeria();
    $caixa = createTenantUser($p['tenant'], ['caixa']);

    $pdv = Livewire::actingAs($caixa)->test(Counter::class)->assertSee('a partir de')
        ->call('addProduct', $p['calabresa']->id)->assertSet('cart', [])->assertSee('obrigatório')
        ->call('confirmPick')->assertHasErrors('picked')->assertSee('Calabresa: escolha o tamanho.')
        ->call('pickSize', $p['broto']->id)->assertDontSee('Meio a meio com')
        ->call('toggleFlavor', $p['portuguesa']->id)->assertSet('pickFlavors', [])           // broto não divide
        ->call('pickSize', $p['grande']->id)->assertSee('Meio a meio com')->assertSee('vale o preço do sabor mais caro')
        ->call('toggleFlavor', $p['calzone']->id)->assertSet('pickFlavors', [])              // não existe no grande
        ->call('toggleFlavor', $p['nordestina']->id)
        ->call('toggleFlavor', $p['portuguesa']->id)->assertSet('pickFlavors', [$p['portuguesa']->id]) // troca a metade
        ->assertSee('R$ 61,00')
        ->call('confirmPick')->assertHasNoErrors()->assertSee('1/2 Calabresa + 1/2 Portuguesa (Grande)')
        ->call('addProduct', $p['calzone']->id);                                              // preço único: direto
    expect(array_column($pdv->get('cart'), 'unit'))->toBe([6100, 3800]);

    // A mesma pizza de novo soma na linha; outro tamanho é outra linha.
    $pdv->call('addProduct', $p['calabresa']->id)->call('pickSize', $p['grande']->id)->call('toggleFlavor', $p['portuguesa']->id)->call('confirmPick')
        ->call('addProduct', $p['calabresa']->id)->call('pickSize', $p['broto']->id)->call('confirmPick');
    expect(array_column($pdv->get('cart'), 'quantity'))->toBe([2, 1, 1]);

    $pdv->set('fulfillment', 'pickup')->set('customerName', 'Rita')->call('checkout')->assertHasNoErrors();
    expect(Order::sole()->total_cents->format())->toBe('R$ 190,00')
        ->and(Order::sole()->items()->pluck('name')->all())->toBe(['1/2 Calabresa + 1/2 Portuguesa (Grande)', 'Calzone', 'Calabresa (Broto)']);

    // Mesa: mesmo caminho.
    $garcom = createTenantUser($p['tenant'], ['garcom']);
    $command = app(ManageCommand::class)->open(DiningTable::create(['name' => '1', 'seats' => 4]), null, 2, $garcom);
    Livewire::actingAs($garcom)->test(CommandPage::class, ['command' => $command])
        ->call('addProduct', $p['nordestina']->id)->assertSet('pickSizeId', $p['grande']->id)  // só um tamanho: já vem escolhido
        ->call('toggleFlavor', $p['calabresa']->id)->call('confirmPick')->call('send')->assertHasNoErrors();
    expect($command->orders()->first()->items()->value('name'))->toBe('1/2 Nordestina + 1/2 Calabresa (Grande)');
});

it('rascunho do PDV de antes dos tamanhos continua valendo', function () {
    $p = pizzeria();
    $caixa = createTenantUser($p['tenant'], ['caixa']);
    $old = ['key' => 'x', 'type' => 'product', 'id' => $p['calzone']->id, 'name' => 'Calzone', 'unit' => 3800, 'addons' => [], 'quantity' => 1, 'notes' => ''];

    Livewire::actingAs($caixa)->test(Counter::class)->set('cart', [$old])->set('fulfillment', 'pickup')->set('customerName', 'Rita')
        ->call('checkout')->assertHasNoErrors();
    expect(Order::sole()->total_cents->format())->toBe('R$ 38,00');
});

it('o cliente vê os tamanhos no cardápio e pede meio a meio pelo site', function () {
    $p = pizzeria();
    $page = asCustomer($p['tenant'], fn () => $this->get(tenantUrl($p['tenant'], '/cardapio')))->assertOk()->assertSee('A partir de');
    $catalog = collect($page->viewData('catalog'))->keyBy('id');

    expect($catalog[$p['calabresa']->id]['sizes']->all())->toBe([
        ['id' => $p['broto']->id, 'name' => 'Broto', 'price' => 3000, 'was' => null, 'maxFlavors' => 1],
        ['id' => $p['grande']->id, 'name' => 'Grande', 'price' => 5000, 'was' => null, 'maxFlavors' => 2],
    ])->and($catalog[$p['calabresa']->id])->toMatchArray(['price' => 3000, 'was' => null, 'maxFlavors' => 1, 'flavorRule' => 'highest', 'available' => true])
        ->and($catalog[$p['calzone']->id]['sizes']->all())->toBe([]);

    $form = fn (array $line) => [
        'cart' => json_encode([$line]), 'fulfillment' => 'pickup', 'payment_method' => 'cash', 'name' => 'Rita', 'phone' => '11977775555',
    ];
    asCustomer($p['tenant'], fn () => $this->post(tenantUrl($p['tenant'], '/cardapio/pedido'), $form(['type' => 'product', 'id' => $p['calabresa']->id, 'quantity' => 1])))
        ->assertSessionHasErrors(['lines.0' => 'Calabresa: escolha o tamanho.']);
    asCustomer($p['tenant'], fn () => $this->post(tenantUrl($p['tenant'], '/cardapio/pedido'), $form(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']]))))->assertRedirect();

    $order = Order::sole();
    expect($order->total_cents->format())->toBe('R$ 61,00');
    asCustomer($p['tenant'], fn () => $this->get(tenantUrl($p['tenant'], "/cardapio/pedido/{$order->public_token}")))->assertOk()->assertSee('1/2 Calabresa + 1/2 Portuguesa (Grande)');

    // Pedir de novo: mesmo tamanho e sabores, com o preço de hoje.
    $p['portuguesa']->sizes()->where('category_size_id', $p['grande']->id)->update(['price_cents' => 6500]);
    $repeat = fn () => asCustomer($p['tenant'], fn () => $this->getJson(tenantUrl($p['tenant'], "/cardapio/pedido/{$order->public_token}/repetir")))->assertOk()->json();
    expect($repeat()['lines'][0])->toMatchArray(['size_id' => $p['grande']->id, 'flavors' => [$p['portuguesa']->id], 'unit' => 6500, 'name' => '1/2 Calabresa + 1/2 Portuguesa (Grande)']);

    $p['grande']->delete();
    expect($repeat())->toBe(['lines' => [], 'skipped' => ['1/2 Calabresa + 1/2 Portuguesa (Grande)']]);

    // Sem nenhum tamanho à venda, o produto aparece esgotado.
    $p['broto']->update(['is_active' => false]);
    $catalog = collect(asCustomer($p['tenant'], fn () => $this->get(tenantUrl($p['tenant'], '/cardapio')))->viewData('catalog'))->keyBy('id');
    expect($catalog[$p['calabresa']->id]['available'])->toBeFalse();
});

it('a cozinha recebe os sabores separados e o combo com o tamanho', function () {
    $p = pizzeria();
    PrintStation::create(['name' => 'Forno', 'is_default' => true]);
    $combo = app(SaveCombo::class)->handle(null, ['name' => 'Família', 'price' => Money::parse('55')], [['product_id' => $p['calabresa']->id, 'size_id' => $p['grande']->id, 'quantity' => 1]]);
    expect($combo->load(Combo::RELATIONS)->regularPrice()->format())->toBe('R$ 50,00');

    $order = sellPizza(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']], ['quantity' => 2, 'notes' => 'sem cebola']), ['type' => 'combo', 'id' => $combo->id, 'quantity' => 1]);
    $text = collect(PrintJob::sole()->lines)->pluck('text')->map(fn ($line) => trim($line))->implode("\n");

    expect($text)->toContain("2x Grande, 2 sabores\n1/2 Calabresa\n1/2 Portuguesa\nOBS: sem cebola")
        ->toContain('- 1x Calabresa (Grande)')
        ->and($order->items()->whereNotNull('combo_id')->value('description'))->toBe('1× Calabresa (Grande)');
});

it('combo pede o tamanho e sai do cardápio quando ele não é mais vendido', function () {
    $p = pizzeria();
    $owner = createTenantUser($p['tenant'], ['dono']);

    Livewire::actingAs($owner)->test(ComboForm::class)->set('name', 'Dupla')->set('price', '70')
        ->set('items.0.product_id', $p['calabresa']->id)->assertSee('Escolha o tamanho')
        ->call('save')->assertHasErrors(['items' => 'Escolha o tamanho de Calabresa.'])
        ->set('items.0.size_id', $p['grande']->id)->assertSee('R$ 50,00')
        ->set('items.0.product_id', $p['nordestina']->id)->assertSet('items.0.size_id', null)
        ->set('items.0.size_id', $p['grande']->id)->call('save')->assertHasNoErrors();

    $combo = fn () => Combo::with(Combo::RELATIONS)->sole();
    expect($combo()->composition())->toBe('1× Nordestina (Grande)')->and($combo()->isAvailable())->toBeTrue();
    $p['grande']->update(['is_active' => false]);
    expect($combo()->isAvailable())->toBeFalse();
});

it('o estoque baixa a fração de cada sabor e a parte da ficha que o tamanho gasta', function () {
    $p = pizzeria();
    $kg = Unit::where('code', 'kg')->first();
    $g = Unit::where('code', 'g')->first();
    $cheese = StockItem::create(['name' => 'Muçarela', 'unit_id' => $kg->id]);
    $ham = StockItem::create(['name' => 'Presunto', 'unit_id' => $kg->id]);
    app(StockLedger::class)->purchase($cheese, '10.000', Money::parse('400'), null); // R$ 40/kg
    app(StockLedger::class)->purchase($ham, '10.000', Money::parse('300'), null);    // R$ 30/kg
    $recipe = fn (Product $product, StockItem $item, string $grams) => app(SaveRecipe::class)->handle($product, [['stock_item_id' => $item->id, 'quantity' => $grams, 'unit_id' => $g->id]]);
    $recipe($p['calabresa'], $cheese, '300.000');
    $recipe($p['portuguesa'], $ham, '200.000');

    $combo = app(SaveCombo::class)->handle(null, ['name' => 'Solteiro', 'price' => Money::parse('33')], [['product_id' => $p['calabresa']->id, 'size_id' => $p['broto']->id, 'quantity' => 1]]);
    $order = sellPizza(
        pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']], ['quantity' => 3]), // 450 g + 300 g
        pizzaLine($p['calabresa'], $p['broto']),                                          // 120 g
        ['type' => 'combo', 'id' => $combo->id, 'quantity' => 1],                         // 120 g
    );

    expect(app(StockLedger::class)->requirements($order))->toBe([$cheese->id => '0.690', $ham->id => '0.300']);

    // Relatório: meia pizza é 0,5 na linha do sabor inteiro, com a parte dela no valor e no custo.
    sellPizza(pizzaLine($p['calabresa'], $p['grande']));
    $top = app(SalesReport::class)->topProducts(now()->subDay()->toImmutable(), now()->addDay()->toImmutable())->keyBy('name');
    expect($top['Calabresa (Grande)']['quantity'])->toBe(2.5)                       // 3 metades + 1 inteira
        ->and($top['Calabresa (Grande)']['revenue']->format())->toBe('R$ 141,50')   // 91,50 + 50,00
        ->and($top['Calabresa (Grande)']['cost']->format())->toBe('R$ 30,00')       // 2,5 × R$ 12,00
        ->and($top['Portuguesa (Grande)']['quantity'])->toBe(1.5)
        ->and($top['Calabresa (Broto)']['quantity'])->toBe(1)
        ->and($top['Calabresa (Broto)']['cost']->format())->toBe('R$ 4,80')
        ->and($top['Solteiro (combo)']['cost']->format())->toBe('R$ 4,80');

    $gerente = createTenantUser($p['tenant'], ['dono']);
    Livewire::actingAs($gerente)->test(Recipes::class)->assertSee('R$ 4,80')->assertSee('84,0%')->assertSee('76,0%');
    $csv = $this->actingAs($gerente)->get(tenantUrl($p['tenant'], '/relatorios/exportar/produtos'))->assertOk()->streamedContent();
    expect($csv)->toContain('"Calabresa (Grande)";2,5;141,50')->toContain('"Calabresa (Broto)";1;');
});

it('a planilha leva e traz os preços por tamanho, e desfazer volta ao que era', function () {
    Storage::fake('tenant');
    $p = pizzeria();

    // Exporta e importa de volta: nada muda.
    $path = tempnam(sys_get_temp_dir(), 'cardapio').'.xlsx';
    app(MenuSpreadsheet::class)->writeXlsx($path, Category::ordered()->with(['products.addonGroups', 'products.sizes.size'])->get(), AddonGroup::with('addons')->get());
    [$same] = importMenu($path, apply: false);
    expect($same->errors)->toBe([])->and($same->warnings)->toBe([])->and($same->hasWork())->toBeFalse();

    $head = ['Categoria', 'Nome', 'Preço', 'Tamanhos'];
    [$bad] = importMenu(menuSheet(['Produtos' => [$head, ['Pizzas', 'Atum', '', 'Broto; Grande 60; grande: 62']]]), apply: false);
    expect($bad->errors)->toBe(['Produtos, linha 2: tamanho sem preço ("Broto"), use Grande 49,90; o tamanho grande aparece duas vezes.']);

    [$plan, $import] = importMenu(menuSheet(['Produtos' => [
        $head,
        ['Pizzas', 'Calabresa', '', 'Broto 32,00; Grande: R$ 55,00; 45 cm 79,90'],
        ['Pizzas', 'Portuguesa', '99,00', ''],                     // tem tamanhos: o preço solto não vale
        ['Pizzas', 'Atum', '', 'Grande 64,90'],
        ['Pizzas', 'Calzone', '40', ''],
    ]]));
    expect($plan->warnings)->toBe(['Produtos, linha 3: Portuguesa tem preço por tamanho; o preço só muda pela coluna Tamanhos.'])
        ->and($plan->products[0]['changes'])->toBe(['tamanhos: Broto R$ 30,00, Grande R$ 50,00 → Broto R$ 32,00, Grande R$ 55,00, 45 cm R$ 79,90'])
        ->and($p['calabresa']->fresh()->price_cents->format())->toBe('R$ 32,00')
        ->and($p['category']->sizes()->pluck('name')->all())->toBe(['Broto', 'Grande', '45 cm'])
        ->and(Product::where('name', 'Atum')->sole()->price_cents->format())->toBe('R$ 64,90')
        ->and($p['portuguesa']->fresh()->price_cents->format())->toBe('R$ 34,00')
        ->and($p['calzone']->fresh()->price_cents->format())->toBe('R$ 40,00');

    app(MenuImporter::class)->undo($import, null);
    expect($p['calabresa']->fresh()->sizes()->orderBy('price_cents')->get()->map(fn ($s) => $s->price_cents->cents)->all())->toBe([3000, 5000])
        ->and($p['calabresa']->fresh()->price_cents->format())->toBe('R$ 30,00')
        ->and($p['category']->sizes()->pluck('name')->all())->toBe(['Broto', 'Grande'])
        ->and(Product::where('name', 'Atum')->exists())->toBeFalse();
});

it('o modelo de pizzaria já vem com broto, grande e meio a meio', function () {
    $tenant = provisionTenant('modelo-meia');
    activateTenant($tenant);
    app(MenuTemplates::class)->apply('pizzaria', null);

    $sizes = Category::where('name', 'Pizzas')->sole()->sizes()->pluck('max_flavors', 'name')->all();
    $margherita = Product::where('name', 'Margherita')->sole();
    expect($sizes)->toBe(['Broto' => 1, 'Grande' => 2])
        ->and($margherita->priceLabel())->toBe('A partir de R$ 34,90')
        ->and(Product::where('name', 'Refrigerante lata')->sole()->priceLabel())->toBe('R$ 6,00');
});

it('os adicionais são os do primeiro sabor e somam ao preço', function () {
    $p = pizzeria();
    $crust = AddonGroup::create(['name' => 'Borda', 'min_choices' => 1, 'max_choices' => 1]);
    $cheddar = Addon::create(['addon_group_id' => $crust->id, 'name' => 'Cheddar', 'price_cents' => Money::parse('8')]);
    $p['calabresa']->addonGroups()->sync([$crust->id => ['position' => 0]]);

    $order = sellPizza(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']], ['addons' => [$cheddar->id]]));
    expect($order->total_cents->format())->toBe('R$ 69,00')->and($order->items()->first()->addons()->value('name'))->toBe('Cheddar');
});
