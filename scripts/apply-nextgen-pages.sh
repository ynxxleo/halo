#!/usr/bin/env bash
# Run from a private temporary copy fetched from the reviewed target commit.
# This updates an existing release. It never migrates or resets application data.
set -Eeuo pipefail
umask 077

stop() { printf 'STOP: %s\n' "$*" >&2; exit 1; }
if command -v sha256sum >/dev/null; then
    hash_command=(sha256sum)
elif command -v shasum >/dev/null; then
    hash_command=(shasum -a 256)
else
    stop 'A SHA-256 checksum command is required.'
fi
[[ $# == 2 ]] || stop 'Usage: bash apply-nextgen-pages.sh RELEASE_DIRECTORY FULL_TARGET_COMMIT'
release=$(cd -- "$1" && pwd -P)
target=$2
[[ $target =~ ^[0-9a-f]{40}$ ]] || stop 'A full reviewed commit SHA is required.'
cd -- "$release"
[[ -f artisan && -f .env && -f .deployment-backup-path && -d bootstrap/cache && ! -L bootstrap/cache ]] || stop 'The existing deployed application and private backup marker are required.'
[[ $(git rev-parse --show-toplevel) == "$release" ]] || stop 'Use the application Git root.'
[[ $(git cat-file -t "$target") == commit ]] || stop 'Fetch the reviewed commit first.'
old_head=$(git rev-parse HEAD)
case "$old_head" in
    e12909f4da6f45979b7b86f0e849dcedd4e89411|f09a1dbb20148193c103eb711d898839be466937|c316326015cec2e7ccacd39da8e6adace507f73c|4a0cb841f6f91a4145bce87fda6f07cc4bbe18c9|"$target") ;;
    *) stop 'The current commit differs from the reviewed deployed releases.' ;;
esac
git merge-base --is-ancestor "$old_head" "$target" || stop 'The target must descend from the current release.'
git diff --quiet "$old_head" "$target" -- composer.json composer.lock || stop 'Dependency changes need a separate reviewed deployment.'

# Git reports tracked descendants of the established storage symlink as deleted.
# Permit only these housekeeping deletions, never edits or an incoming storage change.
expected_storage=''
check_shared_storage() {
    [[ -L storage && -d storage ]] || return 1
    local current_storage
    current_storage=$(cd -- storage && pwd -P) || return 1
    if [[ -n $expected_storage ]]; then
        [[ $current_storage == "$expected_storage" ]]
        return
    fi
    local original_backup original_source
    original_backup=$(cd -- "$(cat .deployment-backup-path)" && pwd -P) || return 1
    [[ -f $original_backup/source.path ]] || return 1
    original_source=$(cd -- "$(cat "$original_backup/source.path")" && pwd -P) || return 1
    [[ -f $original_source/artisan && -d $original_source/storage && ! -L $original_source/storage ]] || return 1
    [[ $current_storage == "$original_source/storage" ]] || return 1
    expected_storage=$current_storage
}
deployment_tree_is_clean() {
    git diff --cached --quiet || return 1
    if git diff --quiet; then
        [[ -z $expected_storage ]] || check_shared_storage
        return
    fi
    check_shared_storage || return 1
    git diff --quiet HEAD "$target" -- storage || return 1
    git diff --quiet --diff-filter=d || return 1
    git diff --quiet -- . \
        ':(exclude)storage/app/private/.gitignore' \
        ':(exclude)storage/app/public/.gitignore' \
        ':(exclude)storage/framework/cache/.gitignore' \
        ':(exclude)storage/framework/sessions/.gitignore' \
        ':(exclude)storage/framework/testing/.gitignore' \
        ':(exclude)storage/framework/views/.gitignore' \
        ':(exclude)storage/logs/.gitignore'
}
deployment_tree_is_clean || stop 'Tracked server changes must be reviewed before deploying.'
if [[ -n $expected_storage ]]; then
    printf 'PASS established shared storage link; only expected Git housekeeping deletions\n'
fi
# DirectAdmin's jailed shell may not expose /dev/fd for process substitution.
# Use a private, NUL-delimited file so errors and unusual filenames are handled.
incoming_list=$(mktemp "${TMPDIR:-/tmp}/mygee-incoming-XXXXXX") || stop 'Could not create the private incoming-path list.'
trap 'rm -f -- "$incoming_list"' EXIT
git diff --no-renames --name-only --diff-filter=A -z "$old_head" "$target" -- > "$incoming_list" || stop 'Could not inspect incoming paths.'
while IFS= read -r -d '' path; do
    [[ ! -e $path && ! -L $path ]] || stop "A newly tracked path already exists on the server: $path"
done < "$incoming_list"
rm -f -- "$incoming_list"
trap - EXIT
[[ -f bootstrap/cache/config.php ]] || stop 'The active configuration cache is required for continuity checks.'
[[ -L "$release/../public_html" && $(cd -- "$release/../public_html" && pwd -P) == "$release/public" ]] || stop 'The active web root must point to this release public directory.'
for path in resources/views public/css public/js public/assets; do
    [[ -d $path && ! -L $path ]] || stop "Expected a regular directory: $path"
done
for path in scripts/rebrand-mygee.php scripts/release-continuity.php; do
    git cat-file -e "$target:$path" || stop "Target is missing $path"
done

backup_root="$HOME/halo-deployment-backups"
mkdir -p -- "$backup_root"
[[ ! -L $backup_root && -O $backup_root ]] || stop 'The private backup root must be owned by this account.'
chmod 700 "$backup_root"
lock="$backup_root/.nextgen-pages.lock"
mkdir -- "$lock" 2>/dev/null || stop 'Another page update is running, or its private deployment lock needs review.'
trap 'rmdir -- "$lock"' EXIT
backup=$(mktemp -d "$backup_root/pages-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
printf '%s\n' "$old_head" > "$backup/previous-commit.txt"
printf '%s\n' "$target" > "$backup/target-commit.txt"
printf '%s\n' "$release" > "$backup/release-directory.txt"
cp -p -- .env "$backup/original.env"
chmod 600 "$backup/original.env"
tar -czf "$backup/pages.tar.gz" resources/views public/css public/js public/assets
tar -czf "$backup/runtime-cache.tar.gz" bootstrap/cache
gzip -t "$backup/pages.tar.gz" "$backup/runtime-cache.tar.gz"
tar -tzf "$backup/pages.tar.gz" > "$backup/pages-file-list.txt"
[[ -s $backup/pages-file-list.txt ]] || stop 'The page archive is empty.'
(cd -- "$backup" && "${hash_command[@]}" pages.tar.gz runtime-cache.tar.gz original.env > SHA256SUMS && "${hash_command[@]}" -c SHA256SUMS)
chmod 600 "$backup"/*
printf 'PASS private current-page, environment and runtime backups: %s\n' "$backup"

# This standalone recovery script remains available even after changing Git HEAD.
{
    printf '#!/usr/bin/env bash\nset -Eeuo pipefail\numask 077\n'
    printf 'release=%q\nbackup=%q\nold_head=%q\ntarget=%q\n' "$release" "$backup" "$old_head" "$target"
    printf 'expected_storage=%q\n' "$expected_storage"
    declare -p hash_command
    declare -f check_shared_storage deployment_tree_is_clean
    cat <<'RECOVERY'
cd -- "$release"
[[ $(git rev-parse HEAD) == "$target" ]] || { printf 'STOP: release changed since this update; review before reverting.\n' >&2; exit 1; }
deployment_tree_is_clean || { printf 'STOP: tracked server files changed; review before reverting.\n' >&2; exit 1; }
(cd -- "$backup" && "${hash_command[@]}" -c SHA256SUMS)
# Preserve any later configuration changes: this manual restore only restores pages.
tar -xzpf "$backup/pages.tar.gz" -C "$release"
php artisan view:cache
printf 'RESTORED the backed-up public pages. Application data and current environment were preserved.\n'
printf 'The restored tracked pages are intentional local changes; review them before the next Git update.\n'
RECOVERY
} > "$backup/restore-pages.sh"
chmod 700 "$backup/restore-pages.sh"

rollback() {
    local failed_status=$?
    trap - ERR INT TERM
    set +e
    printf 'STOP: update failed; restoring the previous release and configuration.\n' >&2
    local rollback_failed=0
    if [[ -z $expected_storage ]] || check_shared_storage; then
        git checkout --detach "$old_head" || rollback_failed=1
        [[ -z $expected_storage ]] || check_shared_storage || rollback_failed=1
        # Git checkout inherits the private umask; recover the original public
        # file modes as well as page contents from the verified archive.
        tar -xzpf "$backup/pages.tar.gz" -C "$release" || rollback_failed=1
    else
        rollback_failed=1
    fi
    cp -- "$backup/original.env" .env || rollback_failed=1
    chmod 600 .env || rollback_failed=1
    find bootstrap/cache -maxdepth 1 -type f -name '*.php' -delete || rollback_failed=1
    tar -xzpf "$backup/runtime-cache.tar.gz" -C "$release" || rollback_failed=1
    [[ $(git rev-parse HEAD) == "$old_head" ]] || rollback_failed=1
    cmp -s .env "$backup/original.env" || rollback_failed=1
    if [[ $rollback_failed == 0 ]]; then
        printf 'RESTORED previous commit and environment. Private backup: %s\n' "$backup" >&2
    else
        printf 'STOP: recovery needs attention. Private backup: %s\n' "$backup" >&2
    fi
    exit "$failed_status"
}
trap rollback ERR
trap 'false' INT TERM

[[ -z $expected_storage ]] || check_shared_storage
git checkout --detach "$target"
[[ -z $expected_storage ]] || check_shared_storage
# Keep backups/configuration private while making only public campaign assets
# readable by nginx, which may serve static files as a different account.
for directory in public public/css public/js public/assets public/assets/brand public/assets/brand/nextgen; do
    if [[ ! -d $directory || -L $directory ]]; then
        printf "STOP: unexpected public directory: %s\n" "$directory" >&2
        false
    fi
    chmod 755 "$directory"
done
for asset in public/css/mygee-marketing.css public/js/mygee-marketing.js \
    public/assets/brand/nextgen/mygee-merchant-hero-v1.webp \
    public/assets/brand/nextgen/mygee-conversation-sculpture-v1.webp \
    public/assets/brand/nextgen/mygee-tote-brand-v1.webp; do
    if [[ ! -f $asset || -L $asset ]]; then
        printf "STOP: unexpected public asset: %s\n" "$asset" >&2
        false
    fi
    chmod 644 "$asset"
done
php scripts/rebrand-mygee.php prepare
php artisan config:cache
php scripts/rebrand-mygee.php verify
php artisan route:cache
php artisan view:cache
for image in mygee-merchant-hero-v1 mygee-conversation-sculpture-v1 mygee-tote-brand-v1; do
    [[ -s public/assets/brand/nextgen/$image.webp ]]
done
[[ -s public/css/mygee-marketing.css ]]
[[ -s public/js/mygee-marketing.js ]]
trap - ERR INT TERM
printf 'APPLIED MyGee marketing pages at %s\n' "$target"
printf 'Private page backup: %s\n' "$backup"
printf 'To restore these pages later: bash %q\n' "$backup/restore-pages.sh"
printf 'Next: verify the public website and trusted HTTPS certificate.\n'
