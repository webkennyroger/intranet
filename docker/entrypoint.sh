#!/bin/sh
set -e
cd /var/www/html

# Validações do start normal (CMD "supervisord"); comandos avulsos, como o "key:generate --show"
# do README, continuam rodando sem a chave.
if [ "$1" = "supervisord" ]; then
    # Sem APP_KEY o Laravel responde 500 em toda requisição: aborta já, antes de mexer em volumes e
    # banco, com a instrução. Não basta estar preenchido: o formato tem de ser "base64:" seguido de
    # 32 bytes em base64 (o que o "key:generate" produz); uma chave truncada ou colada com sobra
    # só falharia depois, a cada requisição ("Unsupported cipher or incorrect key length").
    if [ -z "${APP_KEY:-}" ]; then
        echo "ERRO: APP_KEY está vazio. Gere uma chave e cole em APP_KEY no .env.docker:" >&2
        echo "  docker compose run --rm app php artisan key:generate --show" >&2
        exit 1
    fi
    key_bytes=0
    case "$APP_KEY" in
        base64:*) key_bytes=$(printf '%s' "${APP_KEY#base64:}" | base64 -d 2>/dev/null | wc -c | tr -d ' ') ;;
        # O Laravel também aceita a chave crua, com 32 caracteres (AES-256).
        *) key_bytes=${#APP_KEY} ;;
    esac
    if [ "$key_bytes" != "32" ]; then
        echo "ERRO: APP_KEY tem formato inválido (esperado: \"base64:\" + 32 bytes em base64, ou uma chave crua de 32 caracteres)." >&2
        echo "  Confira se a chave foi colada inteira, sem aspas ou espaços sobrando, ou gere outra:" >&2
        echo "  docker compose run --rm app php artisan key:generate --show" >&2
        echo "  Atenção: trocar a chave de um sistema em uso invalida as sessões e os dados criptografados." >&2
        exit 1
    fi

    # Atrás do proxy reverso, sem TRUSTED_PROXIES o Laravel ignora X-Forwarded-*: o IP de todo
    # cliente vira o do proxy (o limite de tentativas de login passa a valer para todos juntos) e
    # os links são gerados em http://. Só avisa, porque localmente (sem proxy) vazio é válido.
    if [ "${APP_ENV:-}" = "production" ] && [ -z "${TRUSTED_PROXIES:-}" ]; then
        echo "AVISO: TRUSTED_PROXIES está vazio em produção. Se o site está atrás de um proxy reverso, liste o IP/CIDR dele no .env.docker (nunca \"*\")." >&2
    fi
fi

# O volume de storage começa vazio: recria a estrutura que o Laravel espera.
mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

# Banco SQLite num volume próprio (/data), fora da imagem.
DB_FILE="${DB_DATABASE:-/data/database.sqlite}"
DB_DIR="$(dirname "$DB_FILE")"
mkdir -p "$DB_DIR"
[ -f "$DB_FILE" ] || touch "$DB_FILE"

php artisan package:discover --ansi
php artisan storage:link --force
# Num banco novo, carrega o dump de schema; num existente, só aplica o que faltar.
php artisan migrate --force

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Os comandos acima rodam como root e criam arquivos dele; o php-fpm e o scheduler rodam como
# www-data. bootstrap/cache é pequeno e é regravado a cada start: sempre ajusta. O storage (uploads,
# que podem ser muitos GB) e o diretório do banco só são percorridos de novo se algum arquivo
# estiver com outro dono (volume novo, restauração de backup): o "chown -R" cego, a cada start,
# deixava a subida lenta.
chown -R www-data:www-data bootstrap/cache
for dir in storage "$DB_DIR"; do
    if [ -n "$(find "$dir" ! -user www-data 2>/dev/null | head -n 1)" ]; then
        chown -R www-data:www-data "$dir"
    fi
done

exec "$@"
