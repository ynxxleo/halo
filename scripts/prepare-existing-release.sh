#!/usr/bin/env bash
# Prepare a separate release using an existing Halo installation. No web-root
# switch, migration, application-key generation or source configuration edits.
set -euo pipefail
umask 077
trap 'printf "STOP: preparation failed at script line %s. Send the terminal summary only.\n" "$LINENO" >&2' ERR

if [ "$#" -ne 3 ]; then
  printf 'Usage: bash scripts/prepare-existing-release.sh EXISTING_APP NEW_RELEASE HTTPS_ORIGIN\n' >&2
  exit 1
fi
halo_source=$(cd -- "$1" && pwd -P)
halo_release=$(cd -- "$2" && pwd -P)
halo_origin=$3
halo_php=$(command -v php)
halo_dump=$(command -v mariadb-dump || command -v mysqldump)
halo_helper="$halo_release/scripts/release-continuity.php"

test "$halo_source" != "$halo_release"
test -f "$halo_source/.env"
test -f "$halo_source/artisan"
test -f "$halo_release/vendor/autoload.php"
test ! -e "$halo_release/.env"
test ! -L "$halo_release/.env"
test ! -e "$halo_release/bootstrap/cache/config.php"
test ! -L "$halo_source/storage"
test ! -L "$halo_release/storage"
test ! -e "$halo_release/public/storage"
test ! -L "$halo_release/public/storage"
if [ -e "$HOME/.mylogin.cnf" ]; then
  printf 'STOP: an existing MySQL login-path file needs explicit isolation before backup.\n' >&2
  exit 1
fi

halo_old_head=$(git -C "$halo_source" rev-parse HEAD)
git -C "$halo_release" merge-base --is-ancestor "$halo_old_head" HEAD
git -C "$halo_source" diff --quiet HEAD -- app config database routes resources public composer.json composer.lock
git -C "$halo_release" diff --quiet HEAD -- app config database routes resources public scripts composer.json composer.lock

halo_backups="$HOME/halo-deployment-backups"
test ! -L "$halo_backups"
mkdir -p -- "$halo_backups"
chmod 700 "$halo_backups"
halo_backup=$(mktemp -d "$halo_backups/release-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
trap 'rm -f -- "$halo_backup/client.cnf" "$halo_backup/database.sql.partial" "$halo_backup/database.sql.gz.partial" "$halo_backup/application.tar.gz.partial"' EXIT
printf 'Private backup folder: %s\n' "$halo_backup"

"$halo_php" "$halo_helper" snapshot "$halo_source" "$halo_backup"
halo_app_kb=$(du -sk -- "$halo_source" | awk '{print $1}')
halo_free_kb=$(df -Pk -- "$halo_backups" | awk 'NR == 2 {print $4}')
IFS= read -r halo_database_bytes < "$halo_backup/database.bytes"
if (( halo_free_kb < halo_app_kb + halo_database_bytes / 1024 + 102400 )); then
  printf 'STOP: insufficient filesystem space for backups and a 100 MiB reserve.\n' >&2
  exit 1
fi
IFS= read -r halo_database < "$halo_backup/database.name"
"$halo_dump" --defaults-file="$halo_backup/client.cnf" \
  --single-transaction --quick --hex-blob --no-tablespaces \
  --default-character-set=utf8mb4 \
  --skip-lock-tables --routines --events --triggers \
  --databases "$halo_database" | gzip > "$halo_backup/database.sql.gz.partial"
# pipefail propagates either dump or compression errors. Reading the complete
# stream validates CRC and confirms that the successful dump was nonempty.
halo_sql_bytes=$(gzip -cd -- "$halo_backup/database.sql.gz.partial" | wc -c)
test "$halo_sql_bytes" -gt 0
mv -- "$halo_backup/database.sql.gz.partial" "$halo_backup/database.sql.gz"
printf 'PASS private database dump and gzip integrity\n'

tar --exclude='./.git' --exclude='./vendor' \
  --exclude='./storage/logs/*' --exclude='./storage/framework/cache/*' \
  --exclude='./storage/framework/sessions/*' --exclude='./storage/framework/views/*' \
  -czf "$halo_backup/application.tar.gz.partial" -C "$halo_source" .
tar -tzf "$halo_backup/application.tar.gz.partial" > /dev/null
mv -- "$halo_backup/application.tar.gz.partial" "$halo_backup/application.tar.gz"
printf 'PASS source, environment and upload archive integrity\n'

"$halo_php" "$halo_helper" configure "$halo_source" "$halo_release" "$halo_backup" "$halo_origin"
mv -- "$halo_release/storage" "$halo_backup/release-empty-storage"
ln -s -- "$halo_source/storage" "$halo_release/storage"
ln -s -- "$halo_source/storage/app/public" "$halo_release/public/storage"
mkdir -p -- "$halo_release/bootstrap/cache/views"
"$halo_php" "$halo_release/artisan" package:discover --no-interaction
"$halo_php" "$halo_release/artisan" config:cache --no-interaction
"$halo_php" "$halo_helper" verify "$halo_release" "$halo_backup"
printf '%s\n' "$halo_backup" > "$halo_release/.deployment-backup-path"
chmod 600 "$halo_release/.deployment-backup-path"
printf 'READY: private backups and runtime continuity checks passed.\n'
printf 'NEXT: review the single additive migration, then switch the new domain public directory.\n'
