<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dinheiro das entregas que o entregador entregou no caixa.
        Schema::create('courier_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('orders_count');
            $table->bigInteger('expected_cents');
            // Parte do esperado que é troco levado do caixa.
            $table->bigInteger('change_cents')->default(0);
            $table->bigInteger('received_cents');
            $table->string('notes', 255)->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->index(['courier_id', 'id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('courier_settlement_id')->nullable()->constrained('courier_settlements')->nullOnDelete();
            $table->timestampTz('courier_settled_at')->nullable();
        });

        // O que foi entregue antes de existir o acerto já foi resolvido de outro jeito.
        DB::table('orders')->whereNotNull('courier_id')->where('status', 'completed')
            ->update(['courier_settled_at' => DB::raw('coalesce(completed_at, now())')]);

        DB::statement("create index orders_courier_cash_open on orders (courier_id) where status = 'completed' and courier_id is not null and courier_settled_at is null");
    }

    public function down(): void
    {
        DB::statement('drop index if exists orders_courier_cash_open');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('courier_settlement_id');
            $table->dropColumn('courier_settled_at');
        });

        Schema::dropIfExists('courier_settlements');
    }
};
