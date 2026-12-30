<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Divisão da conta: {people, names, picks}. Ver App\Modules\Tables\BillSplit.
        Schema::table('commands', fn (Blueprint $table) => $table->jsonb('split')->nullable());
    }

    public function down(): void
    {
        Schema::table('commands', fn (Blueprint $table) => $table->dropColumn('split'));
    }
};
