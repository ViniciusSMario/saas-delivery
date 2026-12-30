<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Estorno de um recebimento parcial da mesa: aponta para o recebimento, que só pode ser estornado uma vez.
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->foreignId('refund_of_id')->nullable()->unique()->constrained('cash_movements')->nullOnDelete();
            $table->index('command_id');
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dropIndex(['command_id']);
            $table->dropConstrainedForeignId('refund_of_id');
        });
    }
};
