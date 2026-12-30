<?php

use App\Livewire\Tenant\AuditLogIndex;
use App\Modules\Access\Audit;
use App\Modules\Access\AuditText;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Support\Money;
use Livewire\Livewire;

// A auditoria é lida pelo dono: nada de nome de coluna, código da ação ou JSON.

it('toda ação gravada tem nome em português', function () {
    preg_match_all("/Audit::record\((?:[^;]*?)\)/s", implode("\n", phpFilesIn('app')), $calls);
    preg_match_all("/'([a-z_]+\.[a-z_]+)'/", implode("\n", $calls[0]), $actions);
    $actions = array_values(array_unique($actions[1]));

    expect(count($actions))->toBeGreaterThan(60);

    foreach ($actions as $action) {
        expect((new AuditLog(['action' => $action]))->actionLabel())->not->toBe($action, "Falta o nome de {$action} em AuditLog::actionLabel()");
    }
});

it('mostra os detalhes como o dono lê', function () {
    $lines = fn (array $changes) => array_map(fn ($line) => implode(': ', $line), AuditText::lines(new AuditLog(['changes' => $changes])));

    expect($lines([
        'price_cents' => ['de' => 3990, 'para' => 4500],
        'is_active' => ['de' => true, 'para' => false],
        'description' => ['de' => null, 'para' => 'Com borda'],
        'category_id' => ['de' => 3, 'para' => 8],
        'logo_path' => ['de' => null, 'para' => 'logo/x.png'],
        'due_date' => ['de' => '2026-12-01', 'para' => '2026-12-20'],
        'pagamento: Pix' => 'ativado',
        'updated_at' => ['de' => 'x', 'para' => 'y'],
    ]))->toBe([
        'Preço: R$ 39,90 → R$ 45,00', 'Ativo: sim → não', 'Descrição: vazio → Com borda', 'Categoria: trocado', 'Logo: definido',
        'Vencimento: 01/12/2026 → 20/12/2026', 'Pagamento em Pix: ativado',
    ])->and($lines(['permissoes' => ['de' => ['orders.view', 'orders.cancel'], 'para' => ['orders.view', 'pos.use']]]))
        ->toBe(['Permissões: liberou usar o PDV; tirou cancelar pedidos e itens'])
        ->and($lines(['perfis' => ['de' => ['Caixa'], 'para' => ['Caixa', 'Garçom']]]))->toBe(['Perfis: Caixa → Caixa, Garçom']);
});

it('a tela diz qual produto mudou, sem repetir o nome que já está nos detalhes', function () {
    $tenant = provisionTenant();
    activateTenant($tenant);
    $this->actingAs(createTenantUser($tenant));
    $product = Product::create(['category_id' => Category::create(['name' => 'Pizzas'])->id, 'name' => 'Calabresa', 'price_cents' => Money::parse('50')]);

    $changed = Audit::record('product.updated', $product, ['price_cents' => ['de' => 5000, 'para' => 5500]]);
    $removed = Audit::record('product.deleted', $product, ['nome' => 'Calabresa']);
    $product->delete();

    $owner = auth()->user();
    $colleague = createTenantUser($tenant, ['caixa'], ['name' => 'Leo']);
    $login = Audit::record('auth.login', $owner);
    $edited = Audit::record('user.updated', $colleague);

    // Quem entrou já está em "Quem": não aparece de novo ao lado da ação.
    expect(AuditText::subjects([$changed, $removed, $login, $edited]))->toBe([$changed->id => 'Calabresa', $edited->id => 'Leo']);

    Livewire::test(AuditLogIndex::class)
        ->assertSee('Alterou produto')->assertSee('Calabresa')->assertSee('R$ 50,00 → R$ 55,00')
        ->assertDontSee('price_cents')->assertDontSee('Product #');
});
