<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro do que a equipe da plataforma fez (planos, equipe, avisos e ações num
        // estabelecimento): o "quem fez o quê" do admin inteiro, numa lista só.
        Schema::create('platform_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor')->nullable();
            $table->string('action', 50);
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('subject')->nullable();
            $table->jsonb('payload')->default('{}');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
            $table->index(['actor', 'created_at']);
        });

        // Aviso da equipe que aparece no painel dos estabelecimentos (manutenção, novidades).
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('body')->nullable();
            $table->string('tone', 20)->default('info');
            $table->string('audience', 20)->default('all');
            $table->jsonb('plan_ids')->nullable();
            $table->string('link_url')->nullable();
            $table->string('link_label', 40)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('dismissible')->default(true);
            $table->string('created_by')->nullable();
            $table->timestamps();
        });

        // Quem já fechou o aviso ("Entendi"): usuário do schema do estabelecimento.
        Schema::create('announcement_dismissals', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['announcement_id', 'tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_dismissals');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('platform_audit_logs');
    }
};
