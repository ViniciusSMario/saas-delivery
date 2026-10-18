<?php

namespace App\Platform\Console;

use App\Platform\TenantActivityCollector;
use Illuminate\Console\Command;

/** Atualiza o retrato de uso de cada estabelecimento mostrado no admin (painel e lista). */
class CollectTenantActivity extends Command
{
    protected $signature = 'platform:collect-activity';

    protected $description = 'Lê pedidos, primeiros passos e último acesso de cada estabelecimento para o admin';

    public function handle(TenantActivityCollector $collector): int
    {
        $result = $collector->collectAll();

        $this->components->info("Estabelecimentos lidos: {$result['collected']}");

        foreach ($result['failed'] as $slug) {
            $this->components->warn("Falhou: {$slug}");
        }

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
