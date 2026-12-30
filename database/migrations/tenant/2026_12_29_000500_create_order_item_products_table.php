<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Produtos de um combo vendido, como eram na hora da venda. A nota divide o valor do
        // combo entre eles. Pedido anterior a esta tabela fica sem linhas aqui.
        Schema::create('order_item_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->string('name', 160);
            // Em um combo; o total é vezes a quantidade do item do pedido.
            $table->unsignedSmallInteger('quantity');
            // Preço avulso, fora do combo.
            $table->bigInteger('unit_price_cents');
            $table->unique(['order_item_id', 'product_id']);
        });

        DB::statement('alter table order_item_products add constraint order_item_products_values_check check (quantity >= 1 and unit_price_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_products');
    }
};
