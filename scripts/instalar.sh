#!/usr/bin/env bash
# Instala o sistema num servidor vazio (Ubuntu ou Debian), do Docker ao primeiro acesso.
# No servidor, como root:
#
#   curl -fsSL -o instalar.sh https://raw.githubusercontent.com/ViniciusSMario/saas-delivery/main/scripts/instalar.sh
#   bash instalar.sh
#
# Pode rodar de novo quando quiser: continua de onde parou, não troca senha nem chave que já
# existe e pergunta só o que falta (é também o jeito de ligar depois o Asaas ou o backup externo).
# Para atualizar o sistema use ./scripts/deploy.sh. Detalhes em docs/PRODUCAO.md.
set -euo pipefail

REPO="${REPO:-https://github.com/ViniciusSMario/saas-delivery.git}"
APP_DIR="${APP_DIR:-/opt/saas-delivery}"
DEPLOY_USER="${DEPLOY_USER:-deploy}"
STEP="conferir o servidor"

# ---------- tela ----------

step() { STEP="$1"; printf '\n\033[1m==> %s\033[0m\n' "$1"; }
note() { printf '    %s\n' "$@"; }
warn() { printf '\033[33mATENÇÃO:\033[0m %s\n' "$1" >&2; shift; [ $# = 0 ] || printf '    %s\n' "$@" >&2; }
die() { trap - ERR; printf '\n\033[31mERRO:\033[0m %s\n' "$1" >&2; shift; [ $# = 0 ] || printf '    %s\n' "$@" >&2; exit 1; }

stopped() {
    trap - ERR
    # Dentro de um subshell só sai: quem avisa é o de fora, uma vez.
    [ "$BASH_SUBSHELL" = 0 ] || exit 1
    printf '\n\033[31mERRO:\033[0m a instalação parou em "%s". O motivo está logo acima.\n' "$STEP" >&2
    echo "O que já foi feito não se perde: corrija e rode o mesmo comando de novo." >&2
    exit 1
}

# ---------- perguntas ----------

# read_into VARIÁVEL "Pergunta" [-s]   (-s: não mostra o que é digitado)
read_into() {
    local line
    # -r: a barra invertida de uma senha não some.
    IFS= read -r ${3:+"$3"} -p "$2: " line || die "Fim das respostas em \"$2\"."
    [ -z "${3:-}" ] || echo >&2
    line="${line#"${line%%[![:space:]]*}"}"
    line="${line%"${line##*[![:space:]]}"}"
    printf -v "$1" '%s' "$line"
}

# ask "Pergunta" [padrão] [função que confere]: a resposta fica em $REPLY_VALUE
ask() {
    local question="$1" default="${2:-}" check="${3:-filled}"
    while true; do
        read_into REPLY_VALUE "$question${default:+ [$default]}"
        REPLY_VALUE="${REPLY_VALUE:-$default}"
        if printable "$REPLY_VALUE" && "$check" "$REPLY_VALUE"; then return; fi
        note "Não entendi. Confira e digite de novo."
    done
}

ask_secret() {
    while true; do
        read_into REPLY_VALUE "$1 (não aparece na tela)" -s
        if printable "$REPLY_VALUE" && filled "$REPLY_VALUE"; then return; fi
        note "Ficou vazio ou veio com um caractere inválido. Cole de novo."
    done
}

confirm() {
    local answer
    read_into answer "$1 [s/N]"
    [[ "$answer" =~ ^[sS] ]]
}

filled() { [ -n "$1" ]; }
anything() { true; }
# Setas e teclas de atalho viram caracteres invisíveis na resposta.
printable() { [[ "$1" != *[[:cntrl:]]* ]]; }
is_domain() { [[ "$1" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$ ]]; }
is_host() { [[ "$1" =~ ^[A-Za-z0-9.-]+$ ]]; }
is_email() { [[ "$1" =~ ^[^[:space:]@\"\'\<\>]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ ]]; }
is_port() { [[ "$1" =~ ^[0-9]{2,5}$ ]]; }
is_url() { [[ "$1" =~ ^https://[^[:space:]]+$ ]]; }

# ---------- .env ----------

get_env() {
    local value
    value="$(sed -n "s/^$1=//p" "$APP_DIR/.env" | tail -n 1)"
    value="${value#\"}"
    printf '%s' "${value%\"}"
}

# Falta preencher: vazio ou ainda com o <exemplo> do modelo.
missing() { local value; value="$(get_env "$1")"; [ -z "$value" ] || [[ "$value" == *"<"*">"* ]]; }

# Entre aspas, com \ " e $ protegidos: o Docker lê a senha exatamente como foi digitada.
set_env() {
    local key="$1" value="$2" temp
    if [[ ! "$value" =~ ^[A-Za-z0-9_./:@+=,-]*$ ]]; then
        value="${value//\\/\\\\}"
        value="${value//\"/\\\"}"
        value="${value//\$/\\\$}"
        value="\"$value\""
    fi
    temp="$(mktemp "$APP_DIR/.env.XXXXXX")"
    KEY="$key=" LINE="$key=$value" awk '
        index($0, ENVIRON["KEY"]) == 1 { if (!done) print ENVIRON["LINE"]; done = 1; next }
        { print }
        END { if (!done) print ENVIRON["LINE"] }
    ' "$APP_DIR/.env" > "$temp"
    # cat, e não mv: mantém o dono e a permissão do .env.
    cat "$temp" > "$APP_DIR/.env"
    rm -f "$temp"
}

# ---------- comandos ----------

# Roda na pasta do sistema como o usuário do deploy, o mesmo que o GitHub Actions usa depois.
as_deploy() {
    (
        cd "$APP_DIR"
        runuser -u "$DEPLOY_USER" -- env HOME="$(getent passwd "$DEPLOY_USER" | cut -d: -f6)" "$@"
    )
}
compose() { as_deploy docker compose -f docker-compose.production.yml "$@"; }
apt_get() { DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a apt-get -y -q -o DPkg::Lock::Timeout=300 -o Dpkg::Options::=--force-confold "$@"; }

# ---------- passos ----------

check_server() {
    [ "$(id -u)" = 0 ] || die "Rode como root (ou com sudo na frente)."
    command -v apt-get > /dev/null || die "Este instalador é para Ubuntu ou Debian. Em outro sistema, siga o passo a passo à mão de docs/PRODUCAO.md."

    # Rodando de dentro do projeto já clonado (repositório privado, por exemplo): usa esta pasta.
    local here
    here="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")/.." 2> /dev/null && pwd || true)"
    if [ -f "$here/docker-compose.production.yml" ] && [ -f "$here/scripts/deploy.sh" ]; then APP_DIR="$here"; fi

    if [ -f "$APP_DIR/.env" ] && [ "$(get_env APP_ENV)" != production ]; then
        die "$APP_DIR é um ambiente de desenvolvimento (o .env não é de produção). Nada foi alterado."
    fi

    local memory disk busy
    memory=$(awk '/^MemTotal/ { print int($2 / 1024) }' /proc/meminfo)
    disk=$(df -Pm / | awk 'NR == 2 { print $4 }')
    [ "$memory" -ge 1800 ] || die "O servidor tem ${memory} MB de memória. O mínimo é 2 GB; o recomendado, 4 GB."
    [ "$memory" -ge 3500 ] || warn "O servidor tem ${memory} MB de memória. Funciona para começar, mas o recomendado é 4 GB."
    [ "$disk" -ge 10000 ] || die "Só há ${disk} MB livres no disco. São necessários pelo menos 10 GB."

    # docker-proxy é o próprio sistema, já no ar.
    busy="$(ss -ltnpH '( sport = :80 or sport = :443 )' 2> /dev/null | grep -v docker-proxy || true)"
    [ -z "$busy" ] || die "Já existe um programa usando a porta 80 ou 443 (Apache, Nginx ou um painel). Desligue-o antes:" "$busy"
}

get_code() {
    step "Ferramentas básicas"
    apt_get update
    apt_get install ca-certificates curl git openssl ufw

    step "Usuário e código"
    if ! id "$DEPLOY_USER" > /dev/null 2>&1; then
        adduser --disabled-password --gecos "" "$DEPLOY_USER"
    fi

    if [ ! -f "$APP_DIR/docker-compose.production.yml" ]; then
        [ -z "$(ls -A "$APP_DIR" 2> /dev/null)" ] || die "$APP_DIR já existe e não é este sistema. Mude o nome da pasta ou use APP_DIR=/outra/pasta."
        mkdir -p "$APP_DIR"
        chown "$DEPLOY_USER:" "$APP_DIR"
        as_deploy git clone "$REPO" "$APP_DIR" || die \
            "Não deu para baixar o código de $REPO." \
            "Se o repositório for privado, clone com uma chave de leitura (docs/PRODUCAO.md, passo 4) e rode ./scripts/instalar.sh de dentro da pasta."
    fi

    chown -R "$DEPLOY_USER:" "$APP_DIR"
    note "Código em $APP_DIR"
}

create_env() {
    [ ! -f "$APP_DIR/.env" ] || { note "O .env já existe: mantenho o que está preenchido."; return; }

    # O PostgreSQL grava a senha só na primeira subida: um .env novo não abriria o banco que já existe.
    local project
    project="$(sed -n 's/^name: *//p' "$APP_DIR/docker-compose.production.yml")"
    if command -v docker > /dev/null && docker volume inspect "${project}_pgdata" > /dev/null 2>&1; then
        die "Já existe um banco de dados deste sistema aqui, mas o .env sumiu." \
            "Coloque em $APP_DIR/.env a cópia que você guardou (é ela que abre o banco) e rode de novo. Nada foi alterado."
    fi

    install -m 600 "$APP_DIR/.env.production.example" "$APP_DIR/.env"
    chown "$DEPLOY_USER:" "$APP_DIR/.env"
}

ask_domain() {
    if missing APP_URL; then
        local domain answer
        while true; do
            read_into domain "Domínio do sistema (ex.: seudominio.com.br)"
            # Aceita colado do navegador: sem https://, sem www e sem barra no fim.
            domain="${domain,,}"
            domain="${domain#*://}"
            domain="${domain%%/*}"
            domain="${domain#www.}"
            if ! is_domain "$domain"; then
                note "Digite só o domínio, sem acento nem espaço. Exemplo: seudominio.com.br"
                continue
            fi
            read_into answer "O site fica em https://$domain e o admin em https://admin.$domain. Certo? [S/n]"
            [[ "$answer" =~ ^[nN] ]] || break
        done
        set_env APP_URL "https://$domain"
        set_env TENANCY_CENTRAL_DOMAINS "$domain,www.$domain"
        set_env TENANCY_PLATFORM_DOMAIN "admin.$domain"
        set_env TENANCY_BASE_DOMAIN "$domain"
    fi

    if missing ACME_EMAIL; then
        ask "Seu e-mail (entra no admin e recebe avisos do certificado)" "" is_email
        set_env ACME_EMAIL "$REPLY_VALUE"
        set_env VAPID_SUBJECT "mailto:$REPLY_VALUE"
    fi
}

ask_mail() {
    missing MAIL_HOST || return 0
    echo
    note "Serviço de e-mail (Brevo, Resend, Amazon SES...): envia o link do cadastro e a senha nova." "Sem ele, ninguém consegue terminar o cadastro. Enter em branco deixa para depois."

    ask "Servidor SMTP (ex.: smtp-relay.brevo.com)" "" optional_host
    if [ -z "$REPLY_VALUE" ]; then
        # Nem o <exemplo> do modelo pode ficar: o sistema tentaria usá-lo.
        local key
        for key in MAIL_HOST MAIL_USERNAME MAIL_PASSWORD; do set_env "$key" ""; done
        set_env MAIL_FROM_ADDRESS "nao-responda@$(get_env TENANCY_BASE_DOMAIN)"
        return
    fi

    local host="$REPLY_VALUE" port user password
    ask "Porta" 587 is_port; port="$REPLY_VALUE"
    ask "Usuário"; user="$REPLY_VALUE"
    ask_secret "Senha ou chave SMTP"; password="$REPLY_VALUE"
    ask "Remetente dos e-mails" "nao-responda@$(get_env TENANCY_BASE_DOMAIN)" is_email

    set_env MAIL_PORT "$port"
    set_env MAIL_USERNAME "$user"
    set_env MAIL_PASSWORD "$password"
    set_env MAIL_FROM_ADDRESS "$REPLY_VALUE"
    # Por último: é o que diz que esta parte está pronta.
    set_env MAIL_HOST "$host"

    # shellcheck disable=SC2016 # $0 e $1 são do bash de dentro
    timeout 8 bash -c 'exec 3<> "/dev/tcp/$0/$1"' "$host" "$port" 2> /dev/null || warn \
        "O servidor não alcançou $host na porta $port. Confira os dados; se estiverem certos, a hospedagem pode bloquear essa porta (tente a 2525 ou peça a liberação)."
}
optional_host() { [ -z "$1" ] || is_host "$1"; }

ask_optional() {
    if missing ASAAS_API_KEY && confirm "Configurar agora a cobrança das assinaturas (Asaas)?"; then
        ask_secret "Chave de API de produção do Asaas"
        [[ "$REPLY_VALUE" != *_hmlg_* ]] || warn "Esta chave parece ser do ambiente de testes do Asaas: nenhum dinheiro seria cobrado."
        set_env ASAAS_API_KEY "$REPLY_VALUE"
    fi

    if missing BACKUPS_OFFSITE_DISK && confirm "Configurar agora a cópia dos backups fora do servidor (Backblaze, Cloudflare R2, Wasabi)?"; then
        ask "Endereço (endpoint), começando com https://" "" is_url; set_env AWS_ENDPOINT "$REPLY_VALUE"
        ask "Região" auto; set_env AWS_DEFAULT_REGION "$REPLY_VALUE"
        ask "Nome do bucket"; set_env AWS_BUCKET "$REPLY_VALUE"
        ask "Identificador da chave (key ID)"; set_env AWS_ACCESS_KEY_ID "$REPLY_VALUE"
        ask_secret "Chave secreta"; set_env AWS_SECRET_ACCESS_KEY "$REPLY_VALUE"
        set_env BACKUPS_OFFSITE_DISK s3
    fi

    if missing LEGAL_NAME && confirm "Preencher agora os dados dos termos de uso e da privacidade?"; then
        ask "CNPJ ou CPF"; set_env LEGAL_DOCUMENT "$REPLY_VALUE"
        ask "Endereço completo"; set_env LEGAL_ADDRESS "$REPLY_VALUE"
        ask "Cidade/UF do foro"; set_env LEGAL_CITY "$REPLY_VALUE"
        ask "E-mail de contato" "$(get_env ACME_EMAIL)" is_email; set_env LEGAL_EMAIL "$REPLY_VALUE"
        ask "Empresas de hospedagem, backup e e-mail (ex.: Hetzner, Backblaze e Brevo)"; set_env LEGAL_PROVIDERS "$REPLY_VALUE"
        ask "Razão social ou nome de quem responde pelo sistema"; set_env LEGAL_NAME "$REPLY_VALUE"
    fi
}

create_secrets() {
    # Só o que falta: trocar qualquer um destes depois derruba o banco, as sessões ou os avisos no celular.
    if missing APP_KEY; then set_env APP_KEY "base64:$(openssl rand -base64 32)"; fi
    if missing CADDY_ASK_TOKEN; then set_env CADDY_ASK_TOKEN "$(openssl rand -hex 32)"; fi
    if missing DB_PASSWORD; then set_env DB_PASSWORD "$(openssl rand -hex 24)"; fi
    if missing POSTGRES_SUPERUSER_PASSWORD; then set_env POSTGRES_SUPERUSER_PASSWORD "$(openssl rand -hex 24)"; fi
    if missing ASAAS_WEBHOOK_TOKEN; then set_env ASAAS_WEBHOOK_TOKEN "$(openssl rand -hex 32)"; fi
}

resolve() { getent ahostsv4 "$1" 2> /dev/null | awk '{ print $1 }' | sort -u | paste -sd ' ' - || true; }

server_ip() {
    local ip
    ip="$(ip -4 route get 1.1.1.1 2> /dev/null | sed -n 's/.* src \([0-9.]*\).*/\1/p' || true)"
    # Rede interna do provedor: pergunta de fora qual é o endereço público.
    if [[ -z "$ip" || "$ip" =~ ^(10|192\.168|172\.(1[6-9]|2[0-9]|3[01])|100\.(6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7]))\. ]]; then
        ip="$(curl -4fsS --max-time 8 https://api.ipify.org 2> /dev/null || true)"
    fi
    printf '%s' "$ip"
}

check_dns() {
    step "O domínio aponta para este servidor?"
    local domain ip host found answer ok other
    domain="$(get_env TENANCY_BASE_DOMAIN)"
    ip="$(server_ip)"
    DNS_OK=0

    while true; do
        ok=1
        # O último é um nome qualquer: só responde com o registro curinga (*).
        for host in "$domain" "www.$domain" "admin.$domain" "teste-$RANDOM.$domain"; do
            found="$(resolve "$host")"
            if [ -n "$ip" ] && [ "$found" = "$ip" ]; then
                note "certo   $host"
            else
                ok=0
                note "FALTA   $host (${found:-sem resposta})"
            fi
        done

        # Com IPv6 errado, o certificado falha mesmo com o IPv4 certo.
        other="$(getent ahostsv6 "$domain" 2> /dev/null | awk '$1 !~ /^::ffff:/ { print $1 }' | sort -u | head -n 1 || true)"
        if [ -n "$other" ] && ! ip -6 addr 2> /dev/null | grep -qiF "$other/"; then
            ok=0
            note "SOBRA   $domain tem um registro AAAA ($other) que não é deste servidor: apague-o."
        fi

        if [ "$ok" = 1 ]; then DNS_OK=1; return; fi

        echo
        note "No painel do domínio, crie estes três registros:" \
            "  tipo A   nome @     valor ${ip:-o IP deste servidor}" \
            "  tipo A   nome *     valor ${ip:-o IP deste servidor}" \
            "  tipo A   nome www   valor ${ip:-o IP deste servidor}" \
            "Na Cloudflare, deixe a nuvem cinza (só DNS). A mudança costuma levar de minutos a algumas horas."
        read_into answer "Enter confere de novo, C continua assim mesmo, S sai"
        case "${answer,,}" in
            c*) warn "Sem o domínio apontado, o sistema sobe, mas o endereço não abre."; return ;;
            s*) echo "Quando o domínio estiver apontado, rode o mesmo comando: as respostas já estão guardadas."; exit 0 ;;
        esac
    done
}

install_docker() {
    if ! command -v docker > /dev/null; then
        step "Atualizações de segurança do servidor"
        # Só na primeira vez: depois, atualizar o Docker reiniciaria o sistema no ar.
        apt_get upgrade

        step "Docker"
        local installer
        installer="$(mktemp)"
        curl -fsSL https://get.docker.com -o "$installer"
        sh "$installer"
        rm -f "$installer"
    fi
    docker compose version > /dev/null 2>&1 || die "Falta o Docker Compose (docker-compose-plugin). Instale-o e rode de novo."
    usermod -aG docker "$DEPLOY_USER"
}

setup_firewall() {
    step "Firewall"
    local ports port
    # Fechar a porta do SSH trancaria você para fora do servidor. Nem sempre é a 22: junta a da
    # conexão aberta agora com as da configuração.
    ports="$( {
        ss -tnpH state established 2> /dev/null | awk '/"sshd/ { sub(/.*:/, "", $3); print $3 }'
        sshd -T 2> /dev/null | awk '$1 == "port" { print $2 }'
        cat /etc/ssh/sshd_config /etc/ssh/sshd_config.d/*.conf 2> /dev/null | awk 'tolower($1) == "port" { print $2 }'
    } | grep -E '^[0-9]+$' | sort -un || true)"
    for port in ${ports:-22}; do ufw allow "$port/tcp"; done
    ufw allow 80/tcp
    ufw allow 443
    ufw --force enable
}

start_system() {
    if missing VAPID_PUBLIC_KEY || missing VAPID_PRIVATE_KEY; then
        step "Montando o sistema (alguns minutos na primeira vez)"
        compose build

        step "Chaves das notificações no celular"
        local keys name value
        keys="$(compose run --rm --no-deps -T app php artisan push:vapid | tr -d '\r')"
        for name in VAPID_PUBLIC_KEY VAPID_PRIVATE_KEY; do
            value="$(sed -n "s/^$name=//p" <<< "$keys")"
            [ -n "$value" ] || die "Não deu para gerar as chaves das notificações (php artisan push:vapid)."
            set_env "$name" "$value"
        done
    fi

    step "Subindo o sistema"
    as_deploy env SKIP_PULL=1 bash scripts/deploy.sh
}

create_admin() {
    local users tries
    users="$(compose exec -T postgres psql -U postgres -d "$(get_env DB_DATABASE)" -Atc 'select count(*) from platform_users')"
    [ "$users" = 0 ] || return 0

    step "Seu acesso de administrador"
    note "Você entra com $(get_env ACME_EMAIL). Escolha a senha agora (mínimo de 12 caracteres); vazio gera uma."
    ask "Seu nome"
    for tries in 1 2 3; do
        if compose exec app php artisan platform:create-user "$(get_env ACME_EMAIL)" "$REPLY_VALUE"; then return; fi
        [ "$tries" = 3 ] || note "Vamos de novo."
    done
    warn "O acesso não foi criado. Rode este instalador de novo para tentar outra vez."
}

check_https() {
    [ "$DNS_OK" = 1 ] || return 0
    step "Conferindo o endereço com HTTPS"
    local domain url tries
    domain="$(get_env TENANCY_BASE_DOMAIN)"
    for url in "https://$domain/saude" "https://admin.$domain/"; do
        for tries in $(seq 1 6); do
            if curl -fsSL -o /dev/null --max-time 20 "$url"; then note "certo   $url"; break; fi
            [ "$tries" = 6 ] || { sleep 5; continue; }
            warn "$url ainda não abriu. Se a hospedagem tiver um firewall no painel dela, libere as portas 80 e 443." \
                "O motivo aparece em: cd $APP_DIR && docker compose -f docker-compose.production.yml logs --tail=50 web"
        done
    done
}

summary() {
    local domain pending=()
    domain="$(get_env TENANCY_BASE_DOMAIN)"
    ! missing MAIL_HOST || pending+=("Serviço de e-mail: sem ele ninguém termina o cadastro.")
    ! missing BACKUPS_OFFSITE_DISK || pending+=("Backup fora do servidor: se o servidor se perder, os backups vão junto.")
    ! missing ASAAS_API_KEY || pending+=("Asaas: sem ele ninguém consegue assinar.")
    ! missing LEGAL_NAME || pending+=("Dados dos termos de uso e da privacidade.")
    [ "$(get_env LEGAL_REVIEWED)" = true ] || pending+=("Revisão dos termos por um advogado (depois dela, LEGAL_REVIEWED=true no .env).")
    [ "$DNS_OK" = 1 ] || pending+=("Apontar o domínio para este servidor.")

    step "Pronto"
    note "Site:   https://$domain" "Admin:  https://admin.$domain (no primeiro acesso, configure a verificação em duas etapas)"
    if ! missing ASAAS_API_KEY; then
        note "No Asaas, cadastre o webhook https://$domain/webhooks/billing/asaas" "com o token que aparece em: grep ASAAS_WEBHOOK_TOKEN $APP_DIR/.env"
    fi
    echo
    note "GUARDE UMA CÓPIA de $APP_DIR/.env num gerenciador de senhas. Sem ela, os backups não abrem num servidor novo."
    if [ "${#pending[@]}" -gt 0 ]; then
        echo
        note "Ainda falta:"
        printf '    - %s\n' "${pending[@]}"
        note "Para preencher, rode este instalador de novo: ele pergunta só o que falta."
    fi
}

main() {
    # "curl ... | bash": o teclado não está na entrada padrão.
    if [ ! -t 0 ] && [ "${ANSWERS_FROM_STDIN:-0}" != 1 ]; then exec < /dev/tty; fi
    trap stopped ERR
    set -E

    check_server
    get_code

    if [ -f "$APP_DIR/.env" ] && command -v docker > /dev/null && [ -n "$(compose ps -q app 2> /dev/null || true)" ]; then
        confirm "O sistema já está no ar aqui. Continuar deixa ele uns 40 segundos fora do ar. Continuar?" || exit 0
    fi

    step "Configuração"
    create_env
    ask_domain
    ask_mail
    ask_optional
    create_secrets
    check_dns

    install_docker
    setup_firewall
    start_system
    create_admin
    check_https
    summary
}

# Tudo em funções: um download cortado no meio não executa nada pela metade.
main "$@"
