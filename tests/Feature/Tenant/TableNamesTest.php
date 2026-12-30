<?php

use App\Livewire\Tenant\Tables\Manage;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\Models\DiningTable;
use App\Tenancy\TenantContext;
use Livewire\Livewire;

// "5" e "Mesa 5" são a mesma mesa: o nome nunca aparece como "Mesa Mesa 5".

it('mostra o nome da mesa uma vez só, do jeito que ela foi cadastrada', function (string $name, string $label, string $short) {
    $table = new DiningTable(['name' => $name]);

    expect($table->label())->toBe($label)->and($table->shortName())->toBe($short);
})->with([
    ['5', 'Mesa 5', '5'],
    ['Mesa 5', 'Mesa 5', '5'],
    ['MESA 05', 'Mesa 05', '05'],
    ['mesa-7', 'Mesa 7', '7'],
    ['Varanda 2', 'Mesa Varanda 2', 'Varanda 2'],
    ['Mesanino', 'Mesa Mesanino', 'Mesanino'],
    ['Mesa', 'Mesa', 'Mesa'],
]);

it('o cliente e a equipe veem "Mesa 5" quando o dono cadastrou "Mesa 5"', function () {
    $tenant = provisionTenant();
    activateTenant($tenant);
    $table = DiningTable::create(['name' => 'Mesa 5']);
    $command = app(ManageCommand::class)->open($table, null, 2, createTenantUser($tenant));

    expect($command->displayName())->toBe('Mesa 5');

    app(TenantContext::class)->reset();
    $this->get(tenantUrl($tenant, "/cardapio/mesa/{$table->qr_token}"))->assertOk()->assertSee('Mesa 5')->assertDontSee('Mesa Mesa')->assertDontSee('mesa Mesa');
    $this->actingAs(createTenantUser($tenant));
    foreach (['/mesas', '/mesas/qrcodes', "/comandas/{$command->id}"] as $path) {
        $this->get(tenantUrl($tenant, $path))->assertOk()->assertDontSee('Mesa Mesa')->assertDontSee('mesa Mesa');
    }
});

it('não deixa cadastrar a mesma mesa de dois jeitos', function () {
    $tenant = provisionTenant();
    activateTenant($tenant);
    $this->actingAs(createTenantUser($tenant));
    DiningTable::create(['name' => 'Mesa 2']);

    Livewire::test(Manage::class)
        ->set('name', '2')->call('save')->assertHasErrors('name')
        ->set('name', 'mesa 2')->call('save')->assertHasErrors('name');
    Livewire::test(Manage::class)->set('range', '1-3')->call('createRange')->assertHasNoErrors();

    expect(DiningTable::orderBy('position')->pluck('name')->sort()->values()->all())->toBe(['1', '3', 'Mesa 2']);

    $table = DiningTable::where('name', 'Mesa 2')->sole();
    Livewire::test(Manage::class)->call('edit', $table->id)->set('seats', 6)->call('save')->assertHasNoErrors();
    expect($table->fresh()->seats)->toBe(6);
});
