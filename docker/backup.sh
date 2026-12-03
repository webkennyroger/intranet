#!/bin/sh
# Backup da Intranet DPEMT, para rodar NO SERVIDOR (host), fora do container:
#   - o banco SQLite, com "sqlite3 .backup" (cópia consistente mesmo com o site no ar; copiar os
#     arquivos .sqlite/-wal/-shm "a quente" pode gerar um banco corrompido);
#   - os uploads (storage/app/public), em tar.gz;
#   - retenção: apaga os backups mais velhos que N dias.
#
# Uso (a partir de qualquer pasta):  sh /caminho/da/intranet/docker/backup.sh [destino] [dias]
#   destino  pasta dos backups no host (padrão: ./backups, dentro da pasta do projeto)
#   dias     por quantos dias guardar (padrão: 14)
# Variáveis: SERVICE (nome do serviço no compose, padrão "app"), DB_PATH (padrão /data/database.sqlite).
# Rode ANTES de cada atualização da imagem (o container aplica as migrations ao subir) e agende
# no cron do host (veja o README). Copie também a pasta de destino para outra máquina/storage.
#
# NÃO TESTADO em Docker real (o ambiente de desenvolvimento não tem Docker): rode uma vez à mão
# e confira os arquivos gerados e a restauração antes de confiar nele.

set -eu
umask 077

# Vai para a raiz do projeto (onde está o docker-compose.yml).
cd "$(dirname "$0")/.."

DEST="${1:-./backups}"
DAYS="${2:-14}"
SERVICE="${SERVICE:-app}"
DB_PATH="${DB_PATH:-/data/database.sqlite}"
STAMP="$(date +%Y%m%d-%H%M%S)"

case "$DAYS" in
    ''|*[!0-9]*) echo "ERRO: dias deve ser um número inteiro (recebido: $DAYS)" >&2; exit 2 ;;
esac

mkdir -p "$DEST"
DB_RAW="$DEST/intranet-db-$STAMP.sqlite.tmp"
DB_OUT="$DEST/intranet-db-$STAMP.sqlite.gz"
FILES_OUT="$DEST/intranet-uploads-$STAMP.tar.gz"

# Se algo falhar no meio, não deixa um arquivo pela metade parecendo um backup válido.
cleanup() { rm -f "$DB_RAW" "$DB_OUT" "$FILES_OUT"; }
trap 'cleanup; echo "ERRO: backup interrompido, arquivos parciais removidos." >&2' EXIT

# 1) Banco. O .backup grava num arquivo temporário dentro do container; o integrity_check
# confirma que a cópia abre e está íntegra; depois o arquivo sai por stdout. (Sem "| gzip" direto:
# num pipe, a falha do docker passaria despercebida e sairia um .gz vazio.)
docker compose exec -T "$SERVICE" sh -c '
    set -e
    tmp=$(mktemp /tmp/backup-XXXXXX.sqlite)
    trap "rm -f \"$tmp\"" EXIT
    sqlite3 "$1" ".backup $tmp"
    result=$(sqlite3 "$tmp" "PRAGMA integrity_check;")
    [ "$result" = "ok" ] || { echo "integrity_check falhou: $result" >&2; exit 1; }
    cat "$tmp"
' sh "$DB_PATH" > "$DB_RAW"
[ "$(head -c 15 "$DB_RAW")" = "SQLite format 3" ] || { echo "ERRO: a cópia do banco não parece um SQLite." >&2; exit 1; }
gzip -c "$DB_RAW" > "$DB_OUT"
rm -f "$DB_RAW"

# 2) Uploads: só o disco público (storage/app/public). Logs, sessões e caches não entram.
docker compose exec -T "$SERVICE" tar -czf - -C /var/www/html/storage/app public > "$FILES_OUT"

# Confere que os dois arquivos abrem antes de considerar o backup bom e de apagar os antigos.
gzip -t "$DB_OUT"
gzip -t "$FILES_OUT"

trap - EXIT
echo "Backup concluído:"
ls -lh "$DB_OUT" "$FILES_OUT"

# 3) Retenção: remove o que passou de N dias (só arquivos gerados por este script).
find "$DEST" -maxdepth 1 -type f \( -name 'intranet-db-*.sqlite.gz' -o -name 'intranet-uploads-*.tar.gz' \) -mtime +"$DAYS" -print -delete
