<?php

use App\Platform\Models\Plan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/** Domínios centrais de produção (principal e www) no processo de teste. */
function withCentralDomains(string $domains, Closure $callback): void
{
    $previous = $_ENV['TENANCY_CENTRAL_DOMAINS'];
    $apply = function (string $value) {
        putenv("TENANCY_CENTRAL_DOMAINS={$value}");
        $_ENV['TENANCY_CENTRAL_DOMAINS'] = $_SERVER['TENANCY_CENTRAL_DOMAINS'] = $value;
        test()->refreshApplication();
    };

    try {
        $apply($domains);
        $callback();
    } finally {
        $apply($previous);
        unset($_SERVER['TENANCY_CENTRAL_DOMAINS']);
    }
}

/**
 * Roda scripts/deploy.sh com um "docker" de mentira, que anota os comandos e falha no que
 * contiver $failOn.
 *
 * @return array{0: Illuminate\Contracts\Process\ProcessResult, 1: string} resultado e comandos
 */
function runDeploy(?string $failOn = null): array
{
    $dir = storage_path('framework/testing/deploy-'.Str::random(6));
    File::makeDirectory($dir.'/scripts', recursive: true);
    File::makeDirectory($dir.'/bin');
    File::copy(base_path('scripts/deploy.sh'), $dir.'/scripts/deploy.sh');
    File::put($dir.'/.env', "TENANCY_DATABASE_ROLES=true\n");
    File::put($dir.'/bin/docker', <<<'SH'
        #!/usr/bin/env bash
        echo "$*" >> "$DEPLOY_LOG"
        if [ -n "$FAIL_ON" ] && [[ "$*" == *"$FAIL_ON"* ]]; then exit 1; fi
        SH);
    chmod($dir.'/bin/docker', 0755);

    try {
        $result = Process::env([
            'PATH' => $dir.'/bin:'.getenv('PATH'), 'SKIP_PULL' => '1',
            'DEPLOY_LOG' => $dir.'/log', 'FAIL_ON' => (string) $failOn,
        ])->run(['bash', $dir.'/scripts/deploy.sh']);

        return [$result, File::get($dir.'/log')];
    } finally {
        File::deleteDirectory($dir);
    }
}

$semBash = fn () => Process::run('command -v bash')->failed() ? 'Precisa do bash (o CI tem).' : false;

it('monta o cache de rotas com mais de um domínio central, como a produção faz ao iniciar', function () {
    $cache = storage_path('framework/testing/routes-'.Str::random(6).'.php');

    $result = Process::path(base_path())
        ->env(['TENANCY_CENTRAL_DOMAINS' => 'exemplo.test,www.exemplo.test', 'APP_ROUTES_CACHE' => $cache])
        ->run([PHP_BINARY, 'artisan', 'route:cache']);

    expect($result->successful())->toBeTrue($result->output().$result->errorOutput())
        ->and(File::get($cache))->toContain('www.exemplo.test');

    File::delete($cache);
});

it('leva o www para o mesmo endereço no domínio principal', function () {
    withCentralDomains('localhost,www.localhost', function () {
        $this->get('http://www.localhost/')->assertStatus(301)->assertRedirect('http://localhost/');
        $this->get('http://www.localhost/cadastro?plano=completo')->assertRedirect('http://localhost/cadastro?plano=completo');
        $this->get('http://www.localhost:8080/cardapio/teste1')->assertRedirect('http://localhost:8080/cardapio/teste1');
        $this->get('https://www.localhost//outro-site.com')->assertRedirect('https://localhost//outro-site.com');
        // Mantém o POST (webhook cadastrado com www).
        $this->post('http://www.localhost/webhooks/billing/fake')->assertStatus(308);

        $this->get('http://www.localhost/saude')->assertOk();
        expect(route('home'))->toBe('http://localhost');
    });
});

it('não desfaz no deploy o que foi editado nos planos', function () {
    $plan = Plan::where('slug', 'profissional')->firstOrFail();
    $original = $plan->only(['price_cents', 'trial_days', 'is_public', 'limits']);

    try {
        $plan->update(['price_cents' => 19990, 'trial_days' => 7, 'is_public' => false, 'limits' => ['users' => 5] + $plan->limits]);
        $this->artisan('central:migrate', ['--seed' => true])->assertSuccessful();

        $plan->refresh();
        expect($plan->price_cents)->toBe(19990)->and($plan->trial_days)->toBe(7)
            ->and($plan->is_public)->toBeFalse()->and($plan->limit('users'))->toBe(5)
            ->and(Plan::count())->toBe(3);
    } finally {
        $plan->update($original);
    }
});

it('faz o deploy completo e sai da manutenção', function () {
    [$result, $log] = runDeploy();

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($log)->toMatch('/artisan --version.*artisan down.*central:migrate.*tenants:migrate.*tenants:roles.*up -d --remove-orphans.*artisan up/s')
        ->and($log)->not->toContain('--entrypoint');
})->skip($semBash);

it('se um estabelecimento falha na migration, sai da manutenção e deixa a versão anterior', function () {
    [$result, $log] = runDeploy('tenants:migrate');

    expect($result->exitCode())->toBe(1)
        ->and($log)->toContain('artisan down')->toContain('--entrypoint php app artisan up')
        ->and($log)->not->toContain('--remove-orphans')
        ->and($result->errorOutput())->toContain('A versão anterior continua no ar');
})->skip($semBash);

it('não mexe no banco sem entrar em manutenção', function () {
    // Só a página própria falhou: entra com a página simples e segue.
    [$result, $log] = runDeploy('--render');
    expect($result->exitCode())->toBe(0)->and($log)->toMatch('/down --retry=30\n.*central:migrate/s');

    // Nem a simples funcionou: para antes das migrations.
    [$result, $log] = runDeploy('artisan down');
    expect($result->exitCode())->toBe(1)->and($log)->not->toContain('migrate')->not->toContain('--remove-orphans');
})->skip($semBash);

it('se a versão nova nem inicia, para antes de entrar em manutenção', function () {
    [$result, $log] = runDeploy('artisan --version');

    expect($result->exitCode())->toBe(1)->and($log)->not->toContain('artisan down')->not->toContain('artisan up');
})->skip($semBash);

it('limita o tempo de cada acesso, menos no admin, que restaura backup no próprio acesso', function () {
    $pools = parse_ini_file(base_path('docker/production/fpm.conf'), true, INI_SCANNER_RAW);

    // Cortado no meio, o restaurante ficaria "em restauração", com os dados fora do lugar.
    expect($pools['www']['request_terminate_timeout'])->toBe('300s')
        ->and($pools['admin'])->not->toHaveKey('request_terminate_timeout')
        ->and($pools['admin']['listen'])->toBe('9001')
        ->and(File::get(base_path('docker/production/Caddyfile')))
        ->toMatch('/@admin host \{\$TENANCY_PLATFORM_DOMAIN:[^}]+\}\s+php_fastcgi @admin app:9001 \{/')
        ->and(File::get(base_path('docker-compose.production.yml')))->toContain('TENANCY_PLATFORM_DOMAIN: ${TENANCY_PLATFORM_DOMAIN}');
});
