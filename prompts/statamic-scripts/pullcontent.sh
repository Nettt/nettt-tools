#!/usr/bin/env bash
set -euo pipefail

# DONT CHANGE ANYTHING IN THIS DOCUMENT CHANGE IT IN THE STARTER AND UPDATE IT HERE

# Usage:
#   ./pullcontent.sh      # mirrors remote shared + storage/form_data to local (REMOTE IS AUTHORITATIVE; deletes local diffs)

load_env() {
  # Load .env if present
  if [ -f ".env" ]; then
    set -a
    . ./.env
    set +a
  fi
}
load_env

# SERVER VARS
REMOTE_HOST="vm06.nettt.nl"
REMOTE_USER="nettt"
REMOTE_PORT="22222"
SSH_CMD="ssh -p $REMOTE_PORT $REMOTE_USER@$REMOTE_HOST"
REMOTE_BASE="/srv/www/sites"

# What to sync from the server's shared dir
SYNC_PATHS_SHARED=(
  "content"
  "public/assets"
  "resources/blueprints/forms"
  "resources/forms"
  "users"
)

SYNC_PATHS_STORAGE=(
  "storage/form_data"
  "storage/forms"
)

# ---------- helpers ----------

msg()  { printf "\033[1;34m[dev]\033[0m %s\n" "$*"; }
ok()   { printf "\033[1;32m[ok]\033[0m %s\n" "$*"; }
warn() { printf "\033[1;33m[warn]\033[0m %s\n" "$*"; }
err()  { printf "\033[1;31m[err]\033[0m %s\n" "$*"; }

has_cmd() { command -v "$1" >/dev/null 2>&1; }

# Ensure we only run locally and with explicit REMOTE_SITE_FOLDER
assert_env_local_and_folder() {
  if [ -z "${REMOTE_SITE_FOLDER:-}" ]; then
    err "REMOTE_SITE_FOLDER is not set. Please set it in your environment or .env and retry."; exit 1
  fi
  if [ -z "${APP_ENV:-}" ]; then
    warn "APP_ENV is not set; assuming 'production'."
    APP_ENV="production"
  fi
  if [ "$APP_ENV" != "local" ]; then
    err "Refusing to run: APP_ENV must be 'local' (current: '$APP_ENV')."; exit 1
  fi
}
assert_env_local_and_folder

# Backup local copies of SYNC_PATHS into ./backups
backup_locals() {
  local stamp
  stamp="$(date +%Y%m%d-%H%M%S)"
  mkdir -p backups
  local backup_file="backups/devsync-${stamp}.tar.gz"
  local any=0
  local paths_to_backup=("${SYNC_PATHS_SHARED[@]}" "${SYNC_PATHS_STORAGE[@]}")
  for rel in "${SYNC_PATHS_SHARED[@]}"; do
    if [ -e "$rel" ]; then any=1; fi
  done
  if [ "$any" -eq 1 ]; then
    msg "Creating local backup: $backup_file"
    tar -czf "$backup_file" ${paths_to_backup[@]} 2>/dev/null || true
    ok "Backup created: $backup_file"
  else
    warn "No local directories to backup; skipping."
  fi
}

#
# Pull shared data from remote to local
sync_shared_from_remote() {
  msg "Pulling shared data for $REMOTE_SITE_FOLDER from $REMOTE_HOST"

  read -p "Are you sure you want to download ALL content from the live server? (y/N): " confirm_download
  if [[ ! "$confirm_download" =~ ^[Yy]$ ]]; then
    warn "Aborted by user. Nothing downloaded."
    exit 0
  fi

  read -p "Do you want to make a backup of your local content before syncing? (y/N): " confirm_backup
  if [[ "$confirm_backup" =~ ^[Yy]$ ]]; then
    backup_locals
  else
    warn "Skipped local backup."
  fi

  for rel in "${SYNC_PATHS_SHARED[@]}"; do
    pull_path "$REMOTE_SITE_FOLDER" "$rel"
  done

  for rel in "${SYNC_PATHS_STORAGE[@]}"; do
    pull_storage_path "$REMOTE_SITE_FOLDER" "$rel"
  done

  ok "Shared folders synced from $REMOTE_HOST for $REMOTE_SITE_FOLDER"
}

pull_path() {
  local rel="$2"
  local remote_shared="$REMOTE_BASE/$REMOTE_SITE_FOLDER/shared/$rel"
  local local_target="$rel"

  # Require rsync locally and remotely
  if ! has_cmd rsync; then
    err "rsync is required locally. Install rsync and try again."; exit 1
  fi
  if ! $SSH_CMD "command -v rsync >/dev/null 2>&1"; then
    err "rsync is not available on $REMOTE_HOST. Please install rsync on the server."; exit 1
  fi

  mkdir -p "$(dirname "$local_target")"

  msg "rsync (remote authoritative): $REMOTE_HOST:$remote_shared -> $local_target"
  # -a: archive (perms, times, links)
  # -z: compress over network
  # --delete: mirror remote; delete local files not present remotely
  # --itemize-changes: show what changed
  rsync -az --delete --itemize-changes --human-readable --progress --exclude '.gitignore' --exclude '.gitkeep' \
    -e "ssh -p $REMOTE_PORT" "$REMOTE_USER@$REMOTE_HOST:$remote_shared/" "$local_target/"
}

pull_storage_path() {
  local rel="$2"
  local remote_sf="$REMOTE_BASE/$REMOTE_SITE_FOLDER/$rel"
  local local_sf="$rel"

  # Require rsync locally and remotely
  if ! has_cmd rsync; then
    err "rsync is required locally. Install rsync and try again."; exit 1
  fi
  if ! $SSH_CMD "command -v rsync >/dev/null 2>&1"; then
    err "rsync is not available on $REMOTE_HOST. Please install rsync on the server."; exit 1
  fi

  mkdir -p "$local_sf"

  msg "rsync (remote authoritative): $REMOTE_HOST:$remote_sf -> $local_sf"
  rsync -az --delete --itemize-changes --human-readable --progress --exclude '.gitignore' --exclude '.gitkeep' \
    -e "ssh -p $REMOTE_PORT" "$REMOTE_USER@$REMOTE_HOST:$remote_sf/" "$local_sf/"
}

# Run immediately (no args needed)
sync_shared_from_remote

# Laravel command to remove cache
msg "Invalidate Laravel and Statamic cache";
php artisan nettt:invalidate-cache

ok "Local setup complete. Use: ./pullcontent.sh pull to fetch production shared content."
