<?php

use Dotenv\Dotenv;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Um servidor de mentira para o scripts/instalar.sh: os comandos do sistema (apt-get, docker, ufw...)
 * só anotam que foram chamados, e as respostas do teclado vêm de $answers.
 */
class FakeServer
{
    public string $dir;

    /** Situação do servidor; cada teste muda o que precisa. */
    public array $state = [
        'FAKE_UID' => '0', 'FAKE_DNS' => '203.0.113.10', 'FAKE_WILDCARD' => '203.0.113.10', 'FAKE_IPV6' => '',
        'FAKE_PORTS' => '', 'FAKE_DISK' => '40000', 'FAKE_VOLUME' => '0', 'FAKE_USERS' => '0', 'FAKE_RUNNING' => '', 'FAKE_FAIL' => '',
    ];

    public function __construct()
    {
        $this->dir = storage_path('framework/testing/install-'.Str::random(6));
        File::makeDirectory($this->dir.'/bin', recursive: true);
        File::makeDirectory($this->dir.'/repo/scripts', recursive: true);

        foreach (['.env.production.example', 'docker-compose.production.yml'] as $file) {
            File::copy(base_path($file), "{$this->dir}/repo/{$file}");
        }

        File::put($this->dir.'/repo/scripts/deploy.sh', "#!/usr/bin/env bash\necho \"deploy.sh SKIP_PULL=\$SKIP_PULL\" >> \"\$FAKE_LOG\"\n");
        chmod($this->dir.'/repo/scripts/deploy.sh', 0755);
        File::copy(base_path('scripts/instalar.sh'), $this->dir.'/instalar.sh');

        File::put($this->dir.'/bin/fake', <<<'SH'
            #!/usr/bin/env bash
            name="$(basename "$0")"
            [ "$name" = runuser ] || echo "$name $*" >> "$FAKE_LOG"
            if [ -n "$FAKE_FAIL" ] && [[ "$name $*" == *"$FAKE_FAIL"* ]]; then exit 1; fi
            case "$name $*" in
                "id -u") echo "$FAKE_UID" ;;
                "id "*) exit 1 ;;
                "runuser "*) while [ "$1" != -- ]; do shift; done; shift; exec "$@" ;;
                "getent passwd "*) echo "deploy:x:1001:1001::/home/deploy:/bin/bash" ;;
                "getent ahostsv4 teste-"*) [ -z "$FAKE_WILDCARD" ] || echo "$FAKE_WILDCARD STREAM" ;;
                "getent ahostsv4 "*) [ -z "$FAKE_DNS" ] || printf '%s STREAM\n%s DGRAM\n' "$FAKE_DNS" "$FAKE_DNS" ;;
                "getent ahostsv6 "*) echo "::ffff:$FAKE_DNS STREAM"; [ -z "$FAKE_IPV6" ] || echo "$FAKE_IPV6 STREAM" ;;
                "ip -4 route"*) echo "1.1.1.1 via 203.0.113.1 dev eth0 src 203.0.113.10 uid 0" ;;
                "ss -ltnpH"*) [ -z "$FAKE_PORTS" ] || echo "$FAKE_PORTS" ;;
                "ss -tnpH"*) echo '0 0 203.0.113.10:2222 198.51.100.7:50000 users:(("sshd",pid=9,fd=4))' ;;
                "df "*) printf 'Filesystem 1048576-blocks Used Available Capacity Mounted\n/dev/sda1 50000 1 %s 1%% /\n' "$FAKE_DISK" ;;
                "sshd -T") printf 'port 2222\nport 22\n' ;;
                "openssl rand -base64 32") printf 'segredo-de-teste-com-32-bytes!!!' | base64 ;;
                "openssl rand -hex "*) echo "hex$RANDOM$RANDOM" ;;
                "git clone "*) cp -a "$FAKE_REPO/." "${!#}/" ;;
                "docker volume inspect "*) [ "$FAKE_VOLUME" = 1 ] ;;
                *" ps -q app") echo "$FAKE_RUNNING" ;;
                *"push:vapid") printf 'VAPID_PUBLIC_KEY=publica-123\r\nVAPID_PRIVATE_KEY=privada_456\r\n\r\nCopie as duas linhas\r\n' ;;
                *"from platform_users") echo "$FAKE_USERS" ;;
            esac
            SH);
        chmod($this->dir.'/bin/fake', 0755);

        foreach (['id', 'apt-get', 'adduser', 'usermod', 'chown', 'df', 'runuser', 'getent', 'ip', 'ss', 'sshd', 'ufw', 'openssl', 'git', 'docker', 'curl', 'timeout', 'sleep'] as $command) {
            symlink('fake', "{$this->dir}/bin/{$command}");
        }
    }

    /** @return array{0: ProcessResult, 1: string} resultado e comandos chamados */
    public function install(array $answers, string $script = 'instalar.sh'): array
    {
        File::put($this->dir.'/log', '');

        $result = Process::env($this->state + [
            'PATH' => $this->dir.'/bin:'.getenv('PATH'), 'FAKE_LOG' => $this->dir.'/log', 'FAKE_REPO' => $this->dir.'/repo',
            'APP_DIR' => $this->app(), 'ANSWERS_FROM_STDIN' => '1',
        ])->input(implode("\n", $answers)."\n")->run(['bash', "{$this->dir}/{$script}"]);

        return [$result, File::get($this->dir.'/log')];
    }

    public function app(string $path = ''): string
    {
        return $this->dir.'/app'.$path;
    }

    public function env(): array
    {
        return Dotenv::parse(File::get($this->app('/.env')));
    }
}

beforeEach(function () {
    if (Process::run('command -v bash')->failed()) {
        $this->markTestSkipped('Precisa do bash (o CI tem).');
    }

    $this->server = new FakeServer;
    // Domínio e "certo?", e-mail, SMTP (servidor, porta, usuário, senha, remetente), três "agora não" e o nome.
    $this->answers = ['exemplo.com.br', '', 'dona@exemplo.com.br', 'smtp.exemplo.com', '', 'usuario', 'senha', '', 'n', 'n', 'n', 'Dona Maria'];
});

afterEach(fn () => isset($this->server) && File::deleteDirectory($this->server->dir));

it('instala do zero: configura, gera os segredos, sobe e cria o acesso', function () {
    [$result, $log] = $this->server->install($this->answers);
    $env = $this->server->env();

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($env)->toMatchArray([
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode('segredo-de-teste-com-32-bytes!!!'),
            'APP_URL' => 'https://exemplo.com.br',
            'TENANCY_CENTRAL_DOMAINS' => 'exemplo.com.br,www.exemplo.com.br',
            'TENANCY_PLATFORM_DOMAIN' => 'admin.exemplo.com.br',
            'TENANCY_BASE_DOMAIN' => 'exemplo.com.br',
            'ACME_EMAIL' => 'dona@exemplo.com.br',
            'MAIL_HOST' => 'smtp.exemplo.com',
            'MAIL_PORT' => '587',
            'MAIL_FROM_ADDRESS' => 'nao-responda@exemplo.com.br',
            'VAPID_PUBLIC_KEY' => 'publica-123',
            'VAPID_PRIVATE_KEY' => 'privada_456',
            'VAPID_SUBJECT' => 'mailto:dona@exemplo.com.br',
            'LEGAL_REVIEWED' => 'false',
        ])
        // Nenhum <exemplo> do modelo sobrou, e o deploy acha a linha que procura no arquivo.
        ->and(array_filter($env, fn ($value) => preg_match('/<.+>/', (string) $value)))->toBe([])
        ->and(File::get($this->server->app('/.env')))->toContain("\nTENANCY_DATABASE_ROLES=true\n")
        ->and(substr(sprintf('%o', fileperms($this->server->app('/.env'))), -3))->toBe('600')
        ->and(File::glob($this->server->app('/.env.??????')))->toBe([])
        ->and($log)->toMatch('/adduser .*deploy.*git clone.*usermod -aG docker deploy.*ufw --force enable.*push:vapid.*deploy\.sh SKIP_PULL=1.*platform:create-user dona@exemplo\.com\.br Dona Maria/s')
        ->and($result->output())->toContain('https://admin.exemplo.com.br')->toContain('GUARDE UMA CÓPIA')->toContain('Asaas: sem ele')
        ->and($result->output())->not->toContain('Serviço de e-mail: sem ele');
});

it('libera a porta do SSH em uso antes de ligar o firewall', function () {
    [, $log] = $this->server->install($this->answers);

    expect($log)->toMatch('/ufw allow 22\/tcp\nufw allow 2222\/tcp\nufw allow 80\/tcp\nufw allow 443\nufw --force enable/');
});

it('guarda a senha exatamente como foi digitada', function (string $password) {
    $this->answers[6] = $password;
    [$result] = $this->server->install($this->answers);

    expect($result->exitCode())->toBe(0, $result->errorOutput())
        ->and($this->server->env()['MAIL_PASSWORD'])->toBe($password)
        // Nem na tela, nem nos comandos chamados.
        ->and($result->output().$result->errorOutput().File::get($this->server->dir.'/log'))->not->toContain($password);
})->with(['pa$$w#rd"\'x', 'fim\\', 'a&b|c/d\\1 e ${APP_NAME}', 'Çédilha <b>=;`id`$(id)']);

it('aceita o domínio colado do navegador, recusa o que não é domínio e deixa corrigir', function () {
    [$result] = $this->server->install(['lanchonete', 'açaí.com.br', 'exenplo.com.br', 'n', 'https://WWW.Exemplo.com.br/inicio', ...array_slice($this->answers, 1)]);

    expect($result->exitCode())->toBe(0, $result->errorOutput())
        ->and($this->server->env()['APP_URL'])->toBe('https://exemplo.com.br')
        ->and(substr_count($result->output(), 'Digite só o domínio'))->toBe(2);
});

it('rodando de novo mantém senhas e chaves e pergunta só o que falta', function () {
    $this->server->install($this->answers);
    $before = $this->server->env();

    $this->server->state['FAKE_USERS'] = '1';
    $this->server->state['FAKE_RUNNING'] = 'abc123';
    // Continuar; Asaas agora sim; backup e termos ainda não.
    [$result, $log] = $this->server->install(['s', 's', 'chave-do-asaas', 'n', 'n']);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($this->server->env())->toBe(array_merge($before, ['ASAAS_API_KEY' => 'chave-do-asaas']))
        ->and($log)->not->toContain('push:vapid')->not->toContain('create-user')->not->toContain('git clone')
        ->and($log)->toContain('deploy.sh SKIP_PULL=1')
        ->and($result->output())->toContain('https://exemplo.com.br/webhooks/billing/asaas')
        ->and($result->output())->not->toContain($before['ASAAS_WEBHOOK_TOKEN']);
});

it('com o sistema no ar, só continua se a pessoa confirmar', function () {
    $this->server->install($this->answers);
    $this->server->state['FAKE_RUNNING'] = 'abc123';
    [$result, $log] = $this->server->install(['n']);

    expect($result->exitCode())->toBe(0)->and($log)->not->toContain('deploy.sh');
});

it('sem o e-mail, sobe do mesmo jeito e avisa o que falta', function () {
    [$result] = $this->server->install(['exemplo.com.br', '', 'dona@exemplo.com.br', '', 'n', 'n', 'n', 'Dona Maria']);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($this->server->env())->toMatchArray(['MAIL_HOST' => '', 'MAIL_USERNAME' => '', 'MAIL_PASSWORD' => '', 'MAIL_FROM_ADDRESS' => 'nao-responda@exemplo.com.br'])
        ->and($result->output())->toContain('Serviço de e-mail: sem ele');
});

it('mostra o que falta no domínio e guarda as respostas para depois', function () {
    $this->server->state['FAKE_WILDCARD'] = '';
    $answers = array_slice($this->answers, 0, 11);
    [$result, $log] = $this->server->install([...$answers, '', 's']);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($result->output())->toContain('certo   admin.exemplo.com.br')->toMatch('/FALTA   teste-\d+\.exemplo\.com\.br/')->toContain('tipo A   nome *     valor 203.0.113.10')
        ->and($log)->not->toContain('deploy.sh')->not->toContain('ufw allow')
        ->and($this->server->env()['MAIL_PASSWORD'])->toBe('senha');

    // Domínio acertado: só faltam os três "agora não" e o nome.
    $this->server->state['FAKE_WILDCARD'] = '203.0.113.10';
    [$result, $log] = $this->server->install(['n', 'n', 'n', 'Dona Maria']);
    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())->and($log)->toContain('deploy.sh');
});

it('avisa do IPv6 que aponta para outro servidor', function () {
    $this->server->state['FAKE_IPV6'] = '2001:db8::99';
    [$result, $log] = $this->server->install([...array_slice($this->answers, 0, 11), 'c', 'Dona Maria']);

    expect($result->output())->toContain('registro AAAA (2001:db8::99)')->toContain('Apontar o domínio')
        ->and($log)->toContain('deploy.sh')->not->toContain('https://exemplo.com.br/saude');
});

it('não mexe em nada quando não deve', function (array $state, ?string $env, string $message) {
    $this->server->state = array_merge($this->server->state, $state);
    if ($env !== null) {
        File::copyDirectory($this->server->dir.'/repo', $this->server->app());
        File::put($this->server->app('/.env'), $env);
    }
    [$result, $log] = $this->server->install($this->answers);

    expect($result->exitCode())->toBe(1)->and($result->errorOutput())->toContain($message)
        ->and($log)->not->toMatch('/apt-get|adduser|ufw|docker|git/')
        ->and($env === null || File::get($this->server->app('/.env')) === $env)->toBeTrue();
})->with([
    'sem ser root' => [['FAKE_UID' => '1000'], null, 'Rode como root'],
    'ambiente de desenvolvimento' => [[], "APP_ENV=local\nAPP_KEY=x\n", 'ambiente de desenvolvimento'],
    'disco cheio' => [['FAKE_DISK' => '4000'], null, 'Só há 4000 MB livres'],
    'porta 80 ocupada' => [['FAKE_PORTS' => 'LISTEN 0 511 *:80 *:* users:(("apache2",pid=7,fd=4))'], null, 'apache2'],
]);

it('se o .env sumiu mas o banco existe, para em vez de criar senhas novas', function () {
    $this->server->state['FAKE_VOLUME'] = '1';
    [$result, $log] = $this->server->install($this->answers);

    expect($result->exitCode())->toBe(1)->and($result->errorOutput())->toContain('o .env sumiu')
        ->and(File::exists($this->server->app('/.env')))->toBeFalse()
        ->and($log)->toContain('docker volume inspect saas-delivery_pgdata')->not->toContain('deploy.sh');
});

it('diz em que passo parou, uma vez só, e continua dali', function () {
    $this->server->state['FAKE_FAIL'] = 'push:vapid';
    [$result, $log] = $this->server->install($this->answers);

    expect($result->exitCode())->toBe(1)->and($log)->not->toContain('deploy.sh')
        ->and(substr_count($result->errorOutput(), 'a instalação parou em "Chaves das notificações no celular"'))->toBe(1);

    $password = $this->server->env()['DB_PASSWORD'];
    $this->server->state['FAKE_FAIL'] = '';
    [$result, $log] = $this->server->install(['n', 'n', 'n', 'Dona Maria']);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($this->server->env()['DB_PASSWORD'])->toBe($password)->and($log)->toContain('deploy.sh');
});

it('usa a pasta já clonada quando roda de dentro do projeto', function () {
    File::copyDirectory($this->server->dir.'/repo', $this->server->dir.'/clonado');
    File::copy(base_path('scripts/instalar.sh'), $this->server->dir.'/clonado/scripts/instalar.sh');
    [$result, $log] = $this->server->install($this->answers, 'clonado/scripts/instalar.sh');

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput())
        ->and($log)->not->toContain('git clone')
        ->and(File::exists($this->server->dir.'/clonado/.env'))->toBeTrue()->and(File::exists($this->server->app()))->toBeFalse();
});
