<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preço promocional: {cents, percent, hours, until}. Ver App\Modules\Menu\PromoPrice.
        Schema::table('products', fn (Blueprint $table) => $table->jsonb('promo')->nullable());
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('promo'));
    }
};
