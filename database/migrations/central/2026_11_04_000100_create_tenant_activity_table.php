<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Retrato do uso de cada estabelecimento, lido do schema dele (platform:collect-activity):
        // permite filtrar e ordenar a lista do admin sem abrir schema por schema.
        Schema::create('tenant_activity', function (Blueprint $table) {
            $table->uuid('tenant_id')->primary();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unsignedInteger('orders_month')->default(0);
            $table->unsignedInteger('orders_30d')->default(0);
            $table->unsignedBigInteger('revenue_30d_cents')->default(0);
            $table->timestamp('last_order_at')->nullable();
            $table->unsignedInteger('products')->default(0);
            $table->unsignedInteger('active_users')->default(0);
            $table->unsignedSmallInteger('onboarding_done')->default(0);
            $table->unsignedSmallInteger('onboarding_total')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('collected_at');
            $table->index('last_order_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_activity');
    }
};
