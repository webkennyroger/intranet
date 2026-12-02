#!/bin/sh
set -e
cd /var/www/html

# Sem APP_KEY o Laravel responde 500 em toda requisição: aborta já, antes de mexer em volumes e
# banco, com a instrução. Só vale para o start normal (CMD "supervisord"); comandos avulsos, como
# o "key:generate --show" do README, continuam rodando sem a chave.
if [ "$1" = "supervisord" ] && [ -z "${APP_KEY:-}" ]; then
    echo "ERRO: APP_KEY está vazio. Gere uma chave e cole em APP_KEY no .env.docker:" >&2
    echo "  docker compose run --rm app php artisan key:generate --show" >&2
    exit 1
fi

# O volume de storage começa vazio: recria a estrutura que o Laravel espera.
mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

# Banco SQLite num volume próprio (/data), fora da imagem.
DB_FILE="${DB_DATABASE:-/data/database.sqlite}"
mkdir -p "$(dirname "$DB_FILE")"
[ -f "$DB_FILE" ] || touch "$DB_FILE"

php artisan package:discover --ansi
php artisan storage:link --force
# Num banco novo, carrega o dump de schema; num existente, só aplica o que faltar.
php artisan migrate --force

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

chown -R www-data:www-data storage bootstrap/cache "$(dirname "$DB_FILE")"

exec "$@"
