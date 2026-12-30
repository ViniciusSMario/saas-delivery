<?php

use App\Modules\Establishment\Models\Setting;
use App\Platform\Actions\TenantDeletion;
use App\Tenancy\Exceptions\MissingTenantForJob;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\Fixtures\RecordTenantJob;

function runTenancyTestQueue(): void
{
    Artisan::call('queue:work', [
        'connection' => 'redis',
        '--queue' => 'tenancy-test',
        '--stop-when-empty' => true,
        '--tries' => 1,
        // Com a suíte inteira num processo só, ela passa dos 128 MB e o worker pararia após o primeiro job.
        '--memory' => 0,
    ]);
}

function failedTenancyJobs(): \Illuminate\Support\Collection
{
    return DB::connection('central')->table('failed_jobs')
        ->where('payload', 'like', '%RecordTenantJob%')
        ->orderBy('id')
        ->get();
}

it('roda o job de A no schema de A mesmo logo depois de um job de B', function () {
    $a = tenantBySlug('teste1');
    $b = tenantBySlug('teste2');

    inTenant($b, function () {
        RecordTenantJob::dispatch('B')->onConnection('redis')->onQueue('tenancy-test');
    });
    inTenant($a, function () {
        RecordTenantJob::dispatch('A')->onConnection('redis')->onQueue('tenancy-test');
    });

    // Um worker processa B e depois A, no mesmo processo.
    runTenancyTestQueue();

    expect(inTenant($a, fn () => [Setting::read('job_marker'), Setting::read('job_schema')]))
        ->toBe(['A', $a->schema_name])
        ->and(inTenant($b, fn () => [Setting::read('job_marker'), Setting::read('job_schema')]))
        ->toBe(['B', $b->schema_name])
        ->and(app(TenantContext::class)->check())->toBeFalse();
});

it('recusa despachar job de tenant sem tenant ativo', function () {
    expect(function () {
        RecordTenantJob::dispatch('sem-tenant')->onConnection('redis')->onQueue('tenancy-test');
    })->toThrow(MissingTenantForJob::class);
});

it('descarta, sem falhar, o job de um tenant excluído depois do despacho', function () {
    // Como o aviso de pedido sem aceite: despachado com delay, roda depois da exclusão.
    Notification::fake();
    $tenant = provisionTenant('jobdel');
    $failedBefore = failedTenancyJobs()->count();

    inTenant($tenant, function () {
        RecordTenantJob::dispatch('depois-da-exclusao')->onConnection('redis')->onQueue('tenancy-test');
    });

    app(TenantDeletion::class)->schedule($tenant, 'equipe@saas.test');
    app(TenantDeletion::class)->purge($tenant->refresh());

    runTenancyTestQueue();

    expect(failedTenancyJobs()->count())->toBe($failedBefore)
        ->and(Redis::connection('default')->llen('queues:tenancy-test'))->toBe(0)
        ->and(app(TenantContext::class)->check())->toBeFalse();
});

it('continua falhando o job que chega ao worker sem tenant no payload', function () {
    $failedBefore = failedTenancyJobs()->count();

    // Payload montado à mão: pelo dispatch normal o próprio despacho já recusaria.
    Queue::connection('redis')->pushRaw(json_encode([
        'uuid' => (string) Str::uuid(),
        'displayName' => RecordTenantJob::class,
        'job' => 'Illuminate\Queue\CallQueuedHandler@call',
        'maxTries' => null,
        'maxExceptions' => null,
        'failOnTimeout' => false,
        'backoff' => null,
        'timeout' => null,
        'id' => Str::random(32),
        'attempts' => 0,
        'data' => [
            'commandName' => RecordTenantJob::class,
            'command' => serialize(new RecordTenantJob('sem-payload')),
        ],
    ]), 'tenancy-test');

    runTenancyTestQueue();

    $failed = failedTenancyJobs();

    expect($failed->count())->toBe($failedBefore + 1)
        ->and($failed->last()->exception)->toContain(MissingTenantForJob::class);
});
