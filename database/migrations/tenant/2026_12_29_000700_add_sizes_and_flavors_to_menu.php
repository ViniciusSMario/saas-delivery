<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            // Quantos sabores (produtos da categoria) cabem num item: 1 = não divide.
            // Categoria com tamanhos usa o limite de cada tamanho.
            $table->unsignedSmallInteger('max_flavors')->default(1);
            // Média: Procons de várias cidades tratam a cobrança pelo sabor mais caro como abusiva.
            $table->string('flavor_price_rule', 10)->default('average');
        });

        DB::statement("alter table categories add constraint categories_flavors_check check (max_flavors between 1 and 4 and flavor_price_rule in ('highest', 'average'))");

        Schema::create('category_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('max_flavors')->default(1);
            // Quanto da ficha técnica do produto este tamanho gasta (100 = a ficha inteira).
            $table->unsignedSmallInteger('stock_percent')->default(100);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['category_id', 'position']);
        });

        DB::statement('alter table category_sizes add constraint category_sizes_values_check check (max_flavors between 1 and 4 and stock_percent between 1 and 1000)');

        // Preço do produto em cada tamanho. Sem linha = não é vendido naquele tamanho.
        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_size_id')->index()->constrained()->cascadeOnDelete();
            $table->bigInteger('price_cents');
            $table->unique(['product_id', 'category_size_id']);
        });

        DB::statement('alter table product_sizes add constraint product_sizes_price_check check (price_cents >= 0)');

        Schema::table('combo_items', function (Blueprint $table) {
            $table->foreignId('category_size_id')->nullable()->constrained()->restrictOnDelete();
        });

        // Retrato do tamanho e dos sabores no pedido.
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('category_size_id')->nullable()->constrained()->nullOnDelete();
            $table->string('size_name', 40)->nullable();
            $table->unsignedSmallInteger('stock_percent')->default(100);
        });

        // "1/4 Sabor + 1/4 Sabor + ... (Tamanho)" não cabe em 160. Só aumenta: não reescreve a tabela.
        DB::statement('alter table order_items alter column name type varchar(600)');

        Schema::table('order_item_products', function (Blueprint $table) {
            $table->unsignedSmallInteger('stock_percent')->default(100);
        });

        DB::statement('alter table order_item_products alter column name type varchar(200)');

        // Só em item dividido (2 sabores ou mais), em partes iguais.
        Schema::create('order_item_flavors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('parts');
            // Quanto custaria o item inteiro só deste sabor.
            $table->bigInteger('price_cents');
            $table->unique(['order_item_id', 'product_id']);
        });

        DB::statement('alter table order_item_flavors add constraint order_item_flavors_values_check check (parts between 2 and 4 and price_cents >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_flavors');
        Schema::table('order_item_products', fn (Blueprint $table) => $table->dropColumn('stock_percent'));
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_size_id');
            $table->dropColumn(['size_name', 'stock_percent']);
        });
        Schema::table('combo_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('category_size_id'));
        Schema::dropIfExists('product_sizes');
        Schema::dropIfExists('category_sizes');
        DB::statement('alter table categories drop constraint categories_flavors_check');
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn(['max_flavors', 'flavor_price_rule']));
    }
};
