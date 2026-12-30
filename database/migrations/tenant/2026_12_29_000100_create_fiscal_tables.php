<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TARGETS = ['categories', 'products', 'addon_groups'];

    public function up(): void
    {
        // Dados do emitente que não estão no cadastro do estabelecimento (uma linha só).
        Schema::create('fiscal_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tax_regime')->nullable();
            $table->string('state_registration', 14)->nullable();
            $table->string('city_code', 7)->nullable();
            $table->timestamps();
        });

        // Grupo fiscal: a tributação que vários produtos têm em comum.
        Schema::create('fiscal_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('ncm', 8);
            $table->string('cest', 7)->nullable();
            $table->unsignedSmallInteger('origin')->default(0);
            $table->string('cfop', 4);
            $table->string('icms_code', 3);
            $table->decimal('icms_rate', 5, 2)->nullable();
            $table->decimal('icms_reduction', 5, 2)->nullable();
            $table->string('pis_cofins_cst', 2)->nullable();
            $table->string('ibs_cbs_class', 6)->nullable();
            $table->timestamps();
        });

        DB::statement('create unique index fiscal_profiles_name_unique on fiscal_profiles (lower(name))');

        // Produto sem grupo segue a categoria; adicional sem grupo segue o produto.
        foreach (self::TARGETS as $target) {
            Schema::table($target, function (Blueprint $table) {
                $table->foreignId('fiscal_profile_id')->nullable()->index()->constrained('fiscal_profiles')->nullOnDelete();
            });
        }

        // Nova permissão: o gerente já existente passa a ter (o dono tem todas).
        $roles = DB::table('roles')->where('slug', 'gerente')->pluck('id');
        DB::table('role_permissions')->insertOrIgnore($roles->map(fn ($id) => ['role_id' => $id, 'permission' => 'fiscal.manage'])->all());
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'fiscal.manage')->delete();

        foreach (self::TARGETS as $target) {
            Schema::table($target, fn (Blueprint $table) => $table->dropConstrainedForeignId('fiscal_profile_id'));
        }

        Schema::dropIfExists('fiscal_profiles');
        Schema::dropIfExists('fiscal_settings');
    }
};
