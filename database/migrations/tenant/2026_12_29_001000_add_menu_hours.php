<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['categories', 'products', 'combos'];

    public function up(): void
    {
        // Dias e horário em que o cliente pode pedir: {days: [1,2,3], from: "11:00", until: "15:00"}.
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->jsonb('menu_hours')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('menu_hours'));
        }
    }
};
