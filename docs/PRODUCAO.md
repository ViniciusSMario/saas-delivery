# Colocando em produção

Um servidor Linux com Docker roda tudo: app (PHP-FPM), fila, agendador, PostgreSQL, Redis e o Caddy (HTTPS automático). Este guia leva de um servidor vazio até o sistema no ar.

## 1. O que contratar

| Item | Sugestão | Custo aproximado |
|---|---|---|
| Servidor (VPS) | Ubuntu 24.04, 2 vCPU, 4 GB de RAM, 40 GB de disco; de preferência em São Paulo. Hospedagem compartilhada não serve (precisa de Docker) | varia: compare o preço da renovação, não só o da promoção |
| Domínio | Registro.br (`.com.br`) | R$ 40/ano |
| E-mail transacional | Amazon SES, Brevo, Resend ou Mailgun | grátis a poucos reais no começo |
| Backup fora do servidor | Backblaze B2, Cloudflare R2 ou Wasabi (compatíveis com S3) | centavos por GB |
| Erros (opcional) | sentry.io (plano grátis) ou GlitchTip | grátis |

## 2. DNS

No painel do domínio (ex.: Registro.br → DNS), aponte para o IP do servidor:

| Tipo | Nome | Valor |
|---|---|---|
| A | `@` (seudominio.com.br) | IP do servidor |
| A | `*` (todos os subdomínios: estabelecimentos e `admin`) | IP do servidor |
| A | `www` | IP do servidor |

Com o registro curinga (`*`), cada estabelecimento novo já funciona em `slug.seudominio.com.br`, e o Caddy emite o certificado na primeira visita (pergunta ao app se o domínio existe, em `/caddy/ask`).

## 3. Instalar (jeito rápido)

Com o domínio e o servidor contratados, entre no servidor como root e rode:

```bash
curl -fsSL -o instalar.sh https://raw.githubusercontent.com/ViniciusSMario/saas-delivery/main/scripts/instalar.sh
bash instalar.sh
```

Ele pergunta o domínio, o seu e-mail e os dados do serviço de e-mail (Asaas, backup externo e termos podem ficar para depois). O resto é com ele: atualiza o servidor, instala o Docker, liga o firewall sem fechar a porta do SSH, gera as senhas e chaves, confere se o domínio aponta para o servidor, sobe o sistema e cria o seu acesso de administrador. No fim, mostra o que ainda falta.

- **Parou no meio?** Rode de novo: ele continua dali e não troca senha nem chave que já existe.
- **Respondeu algo errado?** Corrija a linha no `/opt/saas-delivery/.env` e rode de novo.
- **Ficou algo para depois?** Rode de novo e responda só o que faltava. Com o sistema no ar, são uns 40 segundos fora do ar.
- **No fim, guarde uma cópia do `/opt/saas-delivery/.env` num gerenciador de senhas.** Sem a `APP_KEY`, as credenciais criptografadas (WhatsApp) e as sessões ficam inválidas.
- **Repositório privado:** o endereço acima deixa de abrir. Clone o projeto com uma chave de leitura (passo 4) e rode `./scripts/instalar.sh` como root, de dentro da pasta.

Depois, siga para as [atualizações](#7-atualizações). Os passos 4 a 6 são a mesma instalação feita à mão.

## 4. À mão: preparar o servidor

```bash
# como root
apt update && apt upgrade -y
curl -fsSL https://get.docker.com | sh
adduser deploy && usermod -aG docker deploy
ufw allow OpenSSH && ufw allow 80 && ufw allow 443 && ufw --force enable
```

Entre como `deploy` e traga o código (GitHub privado: crie uma "deploy key" de leitura):

```bash
sudo mkdir -p /opt/saas-delivery && sudo chown deploy: /opt/saas-delivery
git clone git@github.com:SUA-CONTA/saas-delivery.git /opt/saas-delivery
cd /opt/saas-delivery
```

## 5. À mão: configurar

```bash
cp .env.production.example .env
nano .env    # preencha os campos <...>
```

- `APP_KEY`: gere com `docker compose -f docker-compose.production.yml run --rm --no-deps app php -r 'echo "base64:".base64_encode(random_bytes(32)), PHP_EOL;'`
- `CADDY_ASK_TOKEN`: `openssl rand -hex 32`
- Senhas do banco: `openssl rand -base64 24`
- Notificações no celular: `docker compose -f docker-compose.production.yml run --rm --no-deps app php artisan push:vapid` e copie as duas linhas para `VAPID_PUBLIC_KEY` e `VAPID_PRIVATE_KEY`; em `VAPID_SUBJECT`, `mailto:` com o e-mail de contato. Gere uma vez só: trocar depois obriga cada celular a ativar as notificações de novo.
- **Cobrança (Asaas):** `BILLING_DRIVER=asaas`, a chave de produção em `ASAAS_API_KEY` e um segredo seu em `ASAAS_WEBHOOK_TOKEN` (`openssl rand -hex 32`), o mesmo cadastrado no webhook do Asaas (`https://seudominio.com.br/webhooks/billing/asaas`). O modo de teste (`fake`) não vale em produção: sem o Asaas, o cadastro e o teste grátis funcionam, mas ninguém consegue assinar. Admin → Saúde mostra o que faltar.
- **Termos e privacidade** (`LEGAL_*`): os textos de `/termos` e `/privacidade` são um rascunho. Preencha os dados, peça a revisão de um advogado e só então use `LEGAL_REVIEWED=true`. Se mudar o texto (`resources/views/central/legal`), mude também a data em `config/platform.php`.
- **Guarde o `.env` num gerenciador de senhas.** Sem a `APP_KEY`, as credenciais criptografadas (WhatsApp) e as sessões ficam inválidas.

## 6. À mão: primeira subida

```bash
SKIP_PULL=1 ./scripts/deploy.sh
docker compose -f docker-compose.production.yml exec app php artisan platform:create-user voce@seudominio.com.br "Seu Nome"
```

Abra `https://admin.seudominio.com.br`, entre e configure o 2FA. Depois, `https://seudominio.com.br` mostra o site com os planos e o cadastro.

## 7. Atualizações

- **Automático:** cada push na `main` roda os testes no GitHub Actions; passando, ele entra no servidor por SSH e roda `./scripts/deploy.sh`. Configure em *Settings → Secrets and variables → Actions*: `DEPLOY_HOST`, `DEPLOY_USER` (deploy), `DEPLOY_SSH_KEY` (chave privada cuja pública está em `~deploy/.ssh/authorized_keys`) e, se mudar a pasta, `DEPLOY_PATH`.
- **Manual:** `cd /opt/saas-delivery && ./scripts/deploy.sh`.

O deploy confere se a versão nova inicia, coloca o sistema em manutenção (cerca de meio minuto fora do ar: prefira atualizar fora do horário de pico), roda as migrations da plataforma e de todos os estabelecimentos, sobe os containers novos e confere `/saude`.

Se uma migration falhar (mesmo em um estabelecimento só), o deploy para com erro, o sistema sai da manutenção sozinho e a versão anterior continua no ar. A mensagem diz qual estabelecimento falhou; corrija e rode o deploy de novo (o que já passou não roda outra vez). Por isso, prefira migrations que a versão anterior também aceite: crie a coluna nova num deploy e apague a antiga no seguinte.

## 8. Backups

- **Estabelecimentos:** backup diário às 03:00 (schema + fotos), com retenção. Com `BACKUPS_OFFSITE_DISK=s3` e as variáveis `AWS_*`, cada backup também vai para o bucket (fora do servidor).
- **Banco inteiro:** `platform:backup-database` roda às 02:30 (plataforma + todos os estabelecimentos, num arquivo só) e também vai para o bucket. É o que salva o dia se o servidor sumir.
- **Teste de restauração:** pelo menos uma vez por mês, restaure um backup num estabelecimento de teste (admin → estabelecimento → Restaurar).

### Recuperar tudo num servidor novo

1. Faça os passos 4 e 5 com o mesmo `.env` (mesma `APP_KEY`).
2. `docker compose -f docker-compose.production.yml up -d postgres redis`
3. Baixe o último `database-*.dump` do bucket e restaure:
   `docker compose -f docker-compose.production.yml exec -T postgres pg_restore -U postgres -d saas --clean --if-exists --no-owner --role=saas < database-AAAAMMDD.dump`
4. Restaure os arquivos dos estabelecimentos do bucket para o volume `storage` (pasta `app/tenants`).
5. `SKIP_PULL=1 ./scripts/deploy.sh`

## 9. Monitoramento

- **Disponibilidade:** cadastre `https://seudominio.com.br/saude` num monitor (UptimeRobot, Better Stack). Responde 200 com banco, Redis e disco em ordem; 503 se algo falhar.
- **Erros:** preencha `SENTRY_LARAVEL_DSN`. Cada erro chega com o estabelecimento (tenant) e o usuário.
- **Falhas de segurança nas bibliotecas:** toda segunda-feira o GitHub confere (`.github/workflows/seguranca.yml`) e, se achar uma, manda um e-mail com "Falhas de segurança" no assunto. Para conferir na hora: aba *Actions → Falhas de segurança → Run workflow*. Com 60 dias sem mudança no projeto, o GitHub pausa a checagem num repositório público; é só reativar ali.
- **Logs:** `docker compose -f docker-compose.production.yml logs -f app queue` ou em `storage/logs` (14 dias).

## 10. Comandos úteis

```bash
C="docker compose -f docker-compose.production.yml"
$C ps                                   # situação dos containers
$C logs -f --tail=100 app web queue     # logs
$C exec app php artisan tenants:status  # estabelecimentos e migrations
$C exec app php artisan tinker          # console
$C restart queue                        # reinicia a fila
```

## 11. Segurança

- O banco e o Redis não têm porta aberta: só os containers acessam.
- Com `TENANCY_DATABASE_ROLES=true`, cada estabelecimento usa um papel do PostgreSQL que só enxerga o próprio schema: mesmo um erro de código não lê dados de outro.
- A equipe de suporte entra num estabelecimento pelo admin ("Entrar como suporte"), com registro na auditoria do estabelecimento e da plataforma.
- Cada acesso ao site e aos painéis tem no máximo 5 minutos (`docker/production/fpm.conf`): uma página travada não ocupa o servidor para sempre. O admin não tem esse limite, porque fazer e restaurar backup rodam no próprio acesso.
- Mantenha o servidor atualizado (`apt upgrade`) e o Docker com `restart: unless-stopped` (já configurado).
