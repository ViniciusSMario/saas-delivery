<?php

use App\Modules\Establishment\Models\Setting;
use App\Platform\Backups\TenantBackups;
use App\Platform\Models\TenantBackup;
use App\Platform\SystemHealth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['filesystems.disks.backups.root' => storage_path('framework/testing/backups')]);
    Storage::forgetDisk('backups');
    Storage::fake('s3');
    config(['platform.backups.offsite_disk' => 's3']);
});

afterEach(fn () => File::deleteDirectory(storage_path('framework/testing/backups')));

/** Bucket de verdade (sem o Storage::fake), num endereço que não responde. */
function breakBucket(bool $throw): void
{
    Storage::forgetDisk('s3');
    config(['filesystems.disks.s3' => ['key' => 'x', 'secret' => 'y', 'region' => 'auto', 'bucket' => 'b', 'endpoint' => 'http://127.0.0.1:9',
        'use_path_style_endpoint' => true, 'throw' => $throw, 'retries' => 0] + config('filesystems.disks.s3')]);
}

function healthCheck(string $key): array
{
    return collect(app(SystemHealth::class)->checks())->firstWhere('key', $key);
}

it('o disco do bucket vem com os erros ligados', fn () => expect(config('filesystems.disks.s3.throw'))->toBeTrue());

it('não marca como copiado o backup que não chegou ao bucket, e tenta de novo depois', function (bool $throw) {
    $tenant = provisionTenant('offfail');
    breakBucket($throw);

    $backup = app(TenantBackups::class)->create($tenant, 'manual', 'teste');
    expect($backup->status)->toBe('done')->and($backup->offsite_at)->toBeNull()
        ->and($tenant->events()->where('type', 'backup_offsite_failed')->count())->toBe(1);

    Storage::fake('s3');
    app(TenantBackups::class)->prune();
    expect($backup->refresh()->offsite_at)->not->toBeNull();
    Storage::disk('s3')->assertExists($backup->path.'/database.dump');
})->with(['disco que lança erro' => true, 'disco que só devolve false' => false]);

it('avisa quando o backup do banco inteiro não chega ao bucket e refaz só a cópia', function () {
    $this->travelTo(now('America/Sao_Paulo')->setTime(12, 0));
    expect(healthCheck('database_backup')['status'])->toBe('warning'); // nenhum ainda

    breakBucket(throw: true);
    $this->artisan('platform:backup-database --catch-up')->assertFailed();
    expect(healthCheck('database_backup'))->status->toBe('error')->message->toContain('não chegou');
    $this->artisan('platform:backup-database --catch-up')->assertFailed();

    Storage::fake('s3');
    $this->artisan('platform:backup-database --catch-up')->assertSuccessful();
    $files = Storage::disk('backups')->files('database');
    expect($files)->toHaveCount(1)->and(healthCheck('database_backup')['status'])->toBe('ok');
    Storage::disk('s3')->assertExists($files[0]);
});

it('copia o backup para o bucket e restaura de lá quando a cópia local sumiu', function () {
    $tenant = provisionTenant('off');
    inTenant($tenant, fn () => Setting::write('welcome_message', 'no bucket'));

    $backups = app(TenantBackups::class);
    $backup = $backups->create($tenant, 'manual', 'teste');

    expect($backup->offsite_at)->not->toBeNull();
    Storage::disk('s3')->assertExists($backup->path.'/database.dump');
    Storage::disk('s3')->assertExists($backup->path.'/manifest.json');

    // Servidor novo: a pasta local não existe mais.
    Storage::disk('backups')->deleteDirectory($backup->path);
    inTenant($tenant, fn () => Setting::write('welcome_message', 'mudou'));

    $backups->restore($backup->refresh(), 'teste');

    expect(inTenant($tenant, fn () => Setting::read('welcome_message')))->toBe('no bucket');
});

it('apaga do bucket o que sai da retenção', function () {
    $tenant = provisionTenant('offprune');
    $backup = app(TenantBackups::class)->create($tenant, 'manual', 'teste');
    $backup->update(['created_at' => now()->subDays(45)]);

    app(TenantBackups::class)->prune();

    expect(TenantBackup::find($backup->id))->toBeNull();
    Storage::disk('s3')->assertMissing($backup->path.'/database.dump');
});

it('faz o backup do banco inteiro, manda para o bucket e mantém só os mais recentes', function () {
    config(['platform.backups.keep_database' => 2]);

    foreach (range(1, 3) as $i) {
        $this->travel(1)->minutes();
        $this->artisan('platform:backup-database')->assertSuccessful();
    }

    $local = Storage::disk('backups')->files('database');
    expect($local)->toHaveCount(2)
        ->and(Storage::disk('s3')->files('database'))->toHaveCount(2)
        ->and(Storage::disk('backups')->size($local[0]))->toBeGreaterThan(1000);
});
