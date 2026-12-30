#!/usr/bin/env bash
# Atualiza a produção: código novo, imagens, migrations (plataforma e todos os
# estabelecimentos) e containers. Roda no servidor, na pasta do projeto:
#   ./scripts/deploy.sh
# Também é chamado pelo GitHub Actions depois que os testes passam.
#
# Se algo falhar antes da troca dos containers (ex.: a migration de um estabelecimento),
# o deploy para, o sistema sai da manutenção e a versão anterior continua no ar.
set -euo pipefail

cd "$(dirname "$0")/.."
COMPOSE="docker compose -f docker-compose.production.yml"
# Comandos da versão nova antes da troca. As views compiladas ficam fora do volume "storage":
# a versão que está no ar usa as dela.
NEW="$COMPOSE run --rm -e VIEW_COMPILED_PATH=/tmp/views app"
MAINTENANCE=0
SWAPPED=0

finish() {
    local code=$?
    trap - EXIT

    if [ "$MAINTENANCE" = 1 ]; then
        echo "==> O deploy parou no meio: tirando o sistema da manutenção" >&2
        # Sem o entrypoint: funciona mesmo se a versão nova não conseguir iniciar.
        $COMPOSE run --rm --no-deps --entrypoint php app artisan up >&2 \
            || echo "ERRO: não saiu da manutenção. Rode: $COMPOSE exec app php artisan up" >&2

        if [ "$SWAPPED" = 0 ]; then
            echo "ERRO: deploy não concluído. A versão anterior continua no ar. Corrija o erro acima e rode de novo." >&2
        fi
    fi

    exit "$code"
}
trap finish EXIT

echo "==> Código"
if [ -d .git ] && [ "${SKIP_PULL:-0}" != "1" ]; then
    git pull --ff-only
fi

echo "==> Imagens"
$COMPOSE build --pull

echo "==> Banco e Redis"
$COMPOSE up -d postgres redis

echo "==> Conferindo se a versão nova inicia"
$NEW php artisan --version

echo "==> Modo manutenção"
MAINTENANCE=1
# Sem manutenção o deploy não segue: as migrations rodariam com pedidos entrando.
$NEW php artisan down --retry=30 --render="errors::503" || $NEW php artisan down --retry=30

echo "==> Migrations"
$NEW php artisan central:migrate --seed
$NEW php artisan tenants:migrate
$NEW php artisan tenants:seed

if grep -q '^TENANCY_DATABASE_ROLES=true' .env; then
    $NEW php artisan tenants:roles
fi

echo "==> Containers"
SWAPPED=1
$COMPOSE up -d --remove-orphans
$COMPOSE exec -T app php artisan up
MAINTENANCE=0

echo "==> Saúde"
for i in $(seq 1 30); do
    if $COMPOSE exec -T web wget -qO- http://127.0.0.1:8081/saude > /dev/null 2>&1; then
        echo "OK: aplicação no ar."
        docker image prune -f > /dev/null
        # Com o sistema já no ar: fotos antigas pesadas ficam leves (as novas já entram assim).
        $COMPOSE exec -T app php artisan tenants:photos || echo "AVISO: tenants:photos falhou; o sistema segue no ar." >&2
        exit 0
    fi
    sleep 2
done

echo "ERRO: /saude não respondeu. Veja: $COMPOSE logs --tail=100 app web" >&2
exit 1
