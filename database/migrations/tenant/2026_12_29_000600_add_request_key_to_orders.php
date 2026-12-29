<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Código do envio, criado no celular do cliente: reenviar não cria outro pedido.
        Schema::table('orders', fn (Blueprint $table) => $table->string('request_key', 32)->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('request_key'));
    }
};
