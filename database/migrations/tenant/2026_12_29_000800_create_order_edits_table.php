<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Itens incluídos ou tirados de um pedido que já tinha entrado: a cozinha e o cliente
        // veem o que mudou, e o restaurante sabe quem mudou.
        Schema::create('order_edits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Lista de {quantity (negativa = tirado), name, details}.
            $table->jsonb('items');
            $table->bigInteger('total_before_cents');
            $table->bigInteger('total_after_cents');
            $table->timestampTz('created_at')->nullable();
            $table->index(['order_id', 'id']);
        });

        // O cupom de entrega grátis desconta a taxa, que pode ser maior que os itens.
        $this->amountsCheck('discount_cents <= subtotal_cents + delivery_fee_cents');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_edits');
        $this->amountsCheck('discount_cents <= subtotal_cents', 'not valid');
    }

    private function amountsCheck(string $discount, string $suffix = ''): void
    {
        DB::statement('alter table orders drop constraint orders_amounts_check');
        DB::statement("alter table orders add constraint orders_amounts_check check (subtotal_cents >= 0 and discount_cents >= 0 and delivery_fee_cents >= 0 and total_cents >= 0 and {$discount}) {$suffix}");
    }
};
