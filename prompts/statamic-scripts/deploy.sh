#!/usr/bin/env bash
set -euo pipefail

# DONT CHANGE ANYTHING IN THIS DOCUMENT CHANGE IT IN THE STARTER AND UPDATE IT HERE

# === Autodetect paths ===
RELEASE_PATH="${1:-$(pwd)}"

# Resolve symlinks to get the real release dir (e.g. /srv/.../releases/2025xxxx)
RELEASE_REAL="$(cd "$RELEASE_PATH" && pwd -P)"

# BASE_DIR is two levels up from a standard Envoyer release (/releases/<id>/.. = /releases, .. = base)
BASE_DIR_DEFAULT="$(cd "$RELEASE_REAL/../.." && pwd -P)"
BASE_DIR="${BASE_DIR:-${2:-$BASE_DIR_DEFAULT}}"

# === Config ===
# STORAGE_MODE: "hybrid" (current/storage -> $BASE_DIR/storage) of "shared" ($BASE_DIR/shared/storage)
STORAGE_MODE="${STORAGE_MODE:-hybrid}"

# OWNER/GROUP: always enforce nettt:nettt
OWNER="nettt"
GROUP="nettt"

SHARED_DIR="$BASE_DIR/shared"

SHARE_THESE=(
    "content"
    "public/assets"
    "resources/blueprints/forms"
    "resources/forms"
    "users" # alleen als je file-based users gebruikt
)

log()   { printf "\033[1;32m[OK]\033[0m %s\n" "$*"; }
info()  { printf "\033[1;34m[...]\033[0m %s\n" "$*"; }
warn()  { printf "\033[1;33m[WARN]\033[0m %s\n" "$*"; }
err()   { printf "\033[1;31m[ERR]\033[0m %s\n" "$*"; }

if [ -f ".env" ]; then
    set -a
    . ./.env
    set +a
fi

if [ "${APP_ENV:-}" != "production" ]; then
    if [ -z "${APP_ENV:-}" ]; then
        err "APP_ENV is not set. This script may only run when APP_ENV=production."; exit 1
    fi
    err "Refusing to run: APP_ENV must be 'production' (current: '$APP_ENV')."; exit 1
fi

ensure_dir() {
    local dir="$1"
    mkdir -p "$dir"
    chown -R "$OWNER:$GROUP" "$dir" || true
}

rsync_all() {
    # rsync ALL files from src to dst (first-time migration)
    local src="$1" dst="$2"
    if [ -d "$src" ]; then
        rsync -a "$src"/ "$dst"/ || true
        chown -R "$OWNER:$GROUP" "$dst" || true
    fi
}

link_to_shared() {
    local relpath="$1"
    local shared_target="$SHARED_DIR/$relpath"
    local release_src="$RELEASE_REAL/$relpath"

    # If shared directory already exists
    if [ -d "$shared_target" ]; then
        # First-time scenario where shared dir exists but is empty: copy once
        if [ -z "$(ls -A "$shared_target" 2>/dev/null)" ] && [ -d "$release_src" ] && [ ! -L "$release_src" ]; then
            rsync_all "$release_src" "$shared_target"
        fi

        # Remove Git/release copy and link
        if [ -e "$release_src" ]; then
            rm -rf "$release_src"
        fi
        ensure_dir "$(dirname "$release_src")"
        ln -s "$shared_target" "$release_src" || true
        chown -h "$OWNER:$GROUP" "$release_src" || true
        log "Linked $relpath to existing shared dir"
        return
    fi

    # Shared directory does not exist yet: initialize from release (first-time)
    ensure_dir "$shared_target"
    if [ -d "$release_src" ] && [ ! -L "$release_src" ]; then
        rsync_all "$release_src" "$shared_target"
        rm -rf "$release_src"
    fi

    ensure_dir "$(dirname "$release_src")"
    ln -s "$shared_target" "$release_src" || true
    chown -h "$OWNER:$GROUP" "$release_src" || true

    log "Initialized shared and linked $relpath -> $shared_target"
}

fix_perms() {
    chown -R "$OWNER:$GROUP" "$SHARED_DIR" || true
    find "$SHARED_DIR" -type d -exec chmod 775 {} \; || true
    find "$SHARED_DIR" -type f -exec chmod 664 {} \; || true
}

info "BASE_DIR=$BASE_DIR"
info "RELEASE_PATH=$RELEASE_REAL"
info "STORAGE_MODE=$STORAGE_MODE"

ensure_dir "$SHARED_DIR"

# 1) Shared paths
for rel in "${SHARE_THESE[@]}"; do
    link_to_shared "$rel"
done

# 2) Permissies
fix_perms

log "Shared setup complete."

# 3) Ensure root public -> current/public symlink
ROOT_PUBLIC="$BASE_DIR/public"
CURRENT_PUBLIC="$BASE_DIR/current/public"

# If root public is not a symlink to current/public, replace it with the correct symlink
if [ ! -L "$ROOT_PUBLIC" ] || [ "$(readlink -f "$ROOT_PUBLIC" 2>/dev/null || true)" != "$CURRENT_PUBLIC" ]; then
    warn "Root public is not correctly symlinked. Replacing with symlink to current/public."
    rm -rf "$ROOT_PUBLIC"
    if [ -d "$CURRENT_PUBLIC" ]; then
        ln -s "$CURRENT_PUBLIC" "$ROOT_PUBLIC"
        chown -h "$OWNER:$GROUP" "$ROOT_PUBLIC" || true
        log "Created symlink: $ROOT_PUBLIC -> $CURRENT_PUBLIC"
    else
        warn "Cannot create symlink: $CURRENT_PUBLIC does not exist."
    fi
else
    info "Root public already correctly symlinked to current/public."
fi

# 4) NPM
npm install
npm run build
chown -R "$OWNER:$GROUP" "$RELEASE_REAL/node_modules" || true
chown -R "$OWNER:$GROUP" "$RELEASE_REAL/public/build" || true
log "NPM run and build completed";

# 5) Database
#php artisan migrate --force
#log "PHP artisan migrate completed";

# 6) Run test scripts
php artisan test --group=deploy --stop-on-failure
log "Run automated tests before launch";

# 7) Final permissions fix on entire release
chown -R "$OWNER:$GROUP" "$RELEASE_REAL" || true
find "$RELEASE_REAL" -type d -exec chmod 775 {} \; || true
find "$RELEASE_REAL" -type f -exec chmod 664 {} \; || true
chmod +x "$RELEASE_REAL/artisan" || true
log "Final permissions set to $OWNER:$GROUP"
