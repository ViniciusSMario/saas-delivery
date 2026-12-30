<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UF e código IBGE do município: a nota de uma entrega precisa dos dois.
        Schema::table('orders', function (Blueprint $table) {
            $table->string('address_state', 2)->nullable();
            $table->string('address_city_code', 7)->nullable();
        });

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->string('state', 2)->nullable();
            $table->string('city_code', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['address_state', 'address_city_code']));
        Schema::table('customer_addresses', fn (Blueprint $table) => $table->dropColumn(['state', 'city_code']));
    }
};
