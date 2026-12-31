#!/usr/bin/env bash
# Encrypted backup of the database and private files. Restore with scripts/restore.sh
set -Eeuo pipefail
cd "$(dirname "$0")/.."
value() { { grep -E "^$1=" .env || true; } | tail -1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/'; }
DIR="$(value BACKUP_DIR)"; DIR="${DIR:-/var/backups/mspl-hrms}"
KEY="$(value BACKUP_PASSPHRASE_FILE)"; KEEP="$(value BACKUP_KEEP_DAYS)"
[ -s "$KEY" ] || { echo "No passphrase in $KEY. Create it with: openssl rand -base64 48 > $KEY" >&2; exit 1; }
mkdir -p "$DIR"; umask 077
STAMP="$(date +%Y%m%d-%H%M%S)"; WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
DUMP="$(command -v mariadb-dump || command -v mysqldump)"
MYSQL_PWD="$(value DB_PASSWORD)" "$DUMP" --single-transaction --quick --routines --no-tablespaces -h "$(value DB_HOST)" -P "$(value DB_PORT)" -u "$(value DB_USERNAME)" "$(value DB_DATABASE)" | gzip > "$WORK/database.sql.gz"
tar -C storage/app -czf "$WORK/files.tar.gz" private
tar -C "$WORK" -cf - database.sql.gz files.tar.gz | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" -out "$DIR/hrms-$STAMP.tar.enc.part"
mv "$DIR/hrms-$STAMP.tar.enc.part" "$DIR/hrms-$STAMP.tar.enc"
(cd "$DIR" && sha256sum "hrms-$STAMP.tar.enc" > "hrms-$STAMP.sha256")
find "$DIR" -name 'hrms-*' -mtime "+${KEEP:-30}" -delete
echo "$DIR/hrms-$STAMP.tar.enc"
