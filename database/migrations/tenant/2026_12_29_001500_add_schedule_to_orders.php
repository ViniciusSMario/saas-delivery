<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pedido agendado: para quando é, quando começar o preparo, quando a equipe confirmou e
        // quando foi para a cozinha (vazio = ainda esperando o dia ou a hora).
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('prepare_at')->nullable()->index();
            $table->timestamp('schedule_confirmed_at')->nullable();
            $table->timestamp('schedule_released_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['scheduled_for', 'prepare_at', 'schedule_confirmed_at', 'schedule_released_at']);
        });
    }
};
