#!/usr/bin/env bash
set -euo pipefail

# DONT CHANGE ANYTHING IN THIS DOCUMENT CHANGE IT IN THE STARTER AND UPDATE IT HERE

# Usage:
#   ./pushcontent.sh      # mirrors local shared + storage/form_data to remote (LOCAL IS AUTHORITATIVE; deletes remote diffs)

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

# What to sync from the local project to the server
SYNC_PATHS_SHARED=(
  "content"
  "public/assets"
  "resources/blueprints/forms"
  "resources/forms"
  "users"
)

# Storage paths (outside shared) to sync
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
  for rel in "${SYNC_PATHS_SHARED[@]}" "${SYNC_PATHS_STORAGE[@]}"; do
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

remote_backup() {
  local ts
  ts="$(date +%Y%m%d-%H%M%S)"
  local backup_dir="$REMOTE_BASE/$REMOTE_SITE_FOLDER/backups"
  msg "Creating remote backup at $REMOTE_HOST:$backup_dir"
  $SSH_CMD "mkdir -p '$backup_dir' && cd '$REMOTE_BASE/$REMOTE_SITE_FOLDER' && tar -czf '$backup_dir/pushbackup-$ts.tgz' shared storage/form_data 2>/dev/null || true"
  ok "Remote backup created: $REMOTE_HOST:$backup_dir/pushbackup-$ts.tgz"
}

#
# Push shared data from local to remote
sync_shared_to_remote() {
  msg "Pushing local shared data to $REMOTE_HOST for $REMOTE_SITE_FOLDER"

  read -p "Are you sure you want to UPLOAD ALL LOCAL CONTENT to the live server (and delete remote differences)? (y/N): " confirm_upload
  if [[ ! "$confirm_upload" =~ ^[Yy]$ ]]; then
    warn "Aborted by user. Nothing uploaded."
    exit 0
  fi

  read -p "Do you want to make a BACKUP of the REMOTE content before syncing? (y/N): " confirm_remote_backup
  if [[ "$confirm_remote_backup" =~ ^[Yy]$ ]]; then
    remote_backup
  else
    warn "Skipped remote backup."
  fi

  for rel in "${SYNC_PATHS_SHARED[@]}"; do
    push_path "$REMOTE_SITE_FOLDER" "$rel"
  done
  for rel in "${SYNC_PATHS_STORAGE[@]}"; do
    push_storage_path "$REMOTE_SITE_FOLDER" "$rel"
  done
  ok "Shared folders synced to $REMOTE_HOST for $REMOTE_SITE_FOLDER"
}

push_path() {
  local rel="$2"
  local remote_shared="$REMOTE_BASE/$REMOTE_SITE_FOLDER/shared/$rel"
  local local_src="$rel"

  # Require rsync locally and remotely
  if ! has_cmd rsync; then
    err "rsync is required locally. Install rsync and try again."; exit 1
  fi
  if ! $SSH_CMD "command -v rsync >/dev/null 2>&1"; then
    err "rsync is not available on $REMOTE_HOST. Please install rsync on the server."; exit 1
  fi

  $SSH_CMD "mkdir -p '$(dirname "$remote_shared")' '$remote_shared'"

  msg "rsync (local authoritative): $local_src -> $REMOTE_HOST:$remote_shared"
  # -a: archive (perms, times, links)
  # -z: compress over network
  # --delete: mirror local; delete remote files not present locally
  # --itemize-changes: show what changed
  rsync -az --delete --itemize-changes --human-readable --progress --exclude '.gitignore' --exclude '.gitkeep' \
    -e "ssh -p $REMOTE_PORT" "$local_src/" "$REMOTE_USER@$REMOTE_HOST:$remote_shared/"
}

push_storage_path() {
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

  if [ ! -d "$local_sf" ]; then
    warn "Local $local_sf does not exist; skipping."
    return 0
  fi

  $SSH_CMD "mkdir -p '$remote_sf'"

  msg "rsync (local authoritative): $local_sf -> $REMOTE_HOST:$remote_sf"
  rsync -az --delete --itemize-changes --human-readable --progress --exclude '.gitignore' --exclude '.gitkeep' \
    -e "ssh -p $REMOTE_PORT" "$local_sf/" "$REMOTE_USER@$REMOTE_HOST:$remote_sf/"
}

# Run immediately (no args needed)
sync_shared_to_remote

# Remote Statamic refresh (recommended)
msg "Refreshing Statamic stache on remote";
$SSH_CMD "cd '$REMOTE_BASE/$REMOTE_SITE_FOLDER/current' && php artisan nettt:invalidate-cache"

ok "Push complete. Remote is now mirrored from local shared + storage/form_data."
