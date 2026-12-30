<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CPF para a nota, só números. Fica no pedido, não no cadastro do cliente.
        Schema::table('orders', fn (Blueprint $table) => $table->string('customer_cpf', 11)->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('customer_cpf'));
    }
};
