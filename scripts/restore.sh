#!/usr/bin/env bash
# Restores a backup into the database named on the command line. Never overwrites the live database by accident.
#   scripts/restore.sh <backup.tar.enc> <target_database> [--with-files]
set -Eeuo pipefail
cd "$(dirname "$0")/.."
FILE="${1:?backup file}"; TARGET="${2:?target database}"
value() { { grep -E "^$1=" .env || true; } | tail -1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/'; }
KEY="$(value BACKUP_PASSPHRASE_FILE)"
SUM="${FILE%.tar.enc}.sha256"; [ -f "$SUM" ] && (cd "$(dirname "$FILE")" && sha256sum -c "$(basename "$SUM")")
if [ "$TARGET" = "$(value DB_DATABASE)" ]; then
    read -r -p "This replaces the LIVE database $TARGET. Type its name to continue: " answer
    [ "$answer" = "$TARGET" ] || { echo "Cancelled."; exit 1; }
fi
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY" -in "$FILE" | tar -C "$WORK" -xf -
CLIENT="$(command -v mariadb || command -v mysql)"; export MYSQL_PWD="$(value DB_PASSWORD)"
C=("$CLIENT" -h "$(value DB_HOST)" -P "$(value DB_PORT)" -u "$(value DB_USERNAME)")
"${C[@]}" -e "CREATE DATABASE IF NOT EXISTS \`$TARGET\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c "$WORK/database.sql.gz" | "${C[@]}" "$TARGET"
[ "${3:-}" = --with-files ] && tar -C storage/app -xzf "$WORK/files.tar.gz"
echo "Restored into $TARGET: $("${C[@]}" -Ne "SELECT COUNT(*) FROM \`$TARGET\`.employees") employees"
