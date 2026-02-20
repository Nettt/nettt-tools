#!/usr/bin/env bash
set -euo pipefail

# DONT CHANGE ANYTHING IN THIS DOCUMENT CHANGE IT IN THE STARTER AND UPDATE IT HERE

# Load .env variables
if [ -f ".env" ]; then
    set -a
    . ./.env
    set +a
fi

# SECURITY: Prevent execution on production
APP_ENV="${APP_ENV:-local}"
if [ "$APP_ENV" = "production" ]; then
    echo ""
    echo "═══════════════════════════════════════════════════"
    echo "ERROR: Release script must NOT run on production!"
    echo "═══════════════════════════════════════════════════"
    echo ""
    echo "Use your local development environment for releases."
    echo "Release management must always happen locally."
    echo ""
    exit 1
fi

BRANCH_MAIN="main"
BRANCH_DEV="develop"

DRY_RUN="0"
if [ "${1-}" = "--dry-run" ]; then
  DRY_RUN="1"
  shift
fi

export ALLOW_MAIN_RELEASE=1

RED="\033[0;31m"
GREEN="\033[0;32m"
YELLOW="\033[1;33m"
CYAN="\033[0;36m"
NC="\033[0m"

info() {
  printf "${GREEN}%s${NC}\n" "$1"
}

warn() {
  printf "${YELLOW}%s${NC}\n" "$1"
}

error() {
  printf "${RED}%s${NC}\n" "$1"
}

note() {
  printf "${CYAN}%s${NC}\n" "$1"
}

cmd() {
  if [ "$DRY_RUN" = "1" ]; then
    printf "${CYAN}DRY RUN${NC}  %s\n" "$*"
    return 0
  else
    printf "${CYAN}RUN     ${NC} %s\n" "$*"
    "$@"
  fi
}

ensure_clean() {
  if [ -n "$(git status --porcelain)" ]; then
    error "Working directory is not clean. Commit or stash your changes first."
    exit 1
  fi
}

ensure_branch() {
  local branch="$1"
  if ! git show-ref --verify --quiet "refs/heads/${branch}"; then
    error "Branch ${branch} does not exist locally."
    exit 1
  fi
}

choose_bump() {
  echo >&2
  echo "Which version type do you want to create?" >&2
  echo "1 patch    small bugfix" >&2
  echo "2 minor    new features without breaking changes" >&2
  echo "3 major    breaking changes" >&2

  printf "Choice 1, 2 or 3: " >&2
  read -r choice

  case "${choice}" in
    1 | patch | PATCH)
      echo "patch"
      ;;
    2 | minor | MINOR)
      echo "minor"
      ;;
    3 | major | MAJOR)
      echo "major"
      ;;
    *)
      echo >&2
      echo "Invalid choice, use 1, 2 or 3" >&2
      exit 1
      ;;
  esac
}

bump() {
  local version="$1"
  local type="$2"

  local clean="${version#v}"
  IFS='.' read -r major minor patch <<< "${clean}"

  case "${type}" in
    major)
      major=$((major + 1))
      minor=0
      patch=0
      ;;
    minor)
      minor=$((minor + 1))
      patch=0
      ;;
    patch)
      patch=$((patch + 1))
      ;;
    *)
      error "Unknown version type: ${type}"
      exit 1
      ;;
  esac

  echo "v${major}.${minor}.${patch}"
}

get_last_tag() {
  if git describe --tags --abbrev=0 >/dev/null 2>&1; then
    git describe --tags --abbrev=0
  else
    echo "v0.0.0"
  fi
}

confirm() {
  echo
  read -rp "Continue with this release?  y/N: " answer
  answer="${answer:-N}"
  answer="$(printf "%s" "$answer" | tr '[:upper:]' '[:lower:]')"

  if [ "$answer" != "y" ] && [ "$answer" != "yes" ]; then
    warn "Release cancelled by user."
    exit 0
  fi
}

main() {
  echo
  info "Release script started"
  if [ "$DRY_RUN" = "1" ]; then
    warn "Dry run mode, no git changes will be made."
  fi
  echo

  ensure_clean
  ensure_branch "${BRANCH_MAIN}"
  ensure_branch "${BRANCH_DEV}"

  local last_tag
  last_tag="$(get_last_tag)"
  info "Latest version tag: ${last_tag}"

  local bump_type
  bump_type="$(choose_bump)"
  info "Chosen type: ${bump_type}"

  local new_tag
  new_tag="$(bump "${last_tag}" "${bump_type}")"
  info "New version will be: ${new_tag}"

  echo
  note "Summary of steps"
  echo "  source branch       ${BRANCH_DEV}"
  echo "  target branch       ${BRANCH_MAIN}"
  echo "  current version     ${last_tag}"
  echo "  new version         ${new_tag}"
  if [ "$DRY_RUN" = "1" ]; then
    echo "  mode                dry run"
  else
    echo "  mode                normal"
  fi

  confirm

  echo
  info "Updating and merging branches"

  cmd git checkout "${BRANCH_DEV}"
  cmd git pull origin "${BRANCH_DEV}"

  cmd git checkout "${BRANCH_MAIN}"
  cmd git pull origin "${BRANCH_MAIN}"

  if ! cmd git merge --no-ff --no-edit "${BRANCH_DEV}"; then
    error "Merge conflict when merging ${BRANCH_DEV} into ${BRANCH_MAIN}."
    exit 1
  fi

  echo
  info "Creating and pushing new tag"

  cmd git tag -a "${new_tag}" -m "Release ${new_tag}"
  cmd git push origin "${BRANCH_MAIN}"
  cmd git push origin "${new_tag}"

  echo
  info "Updating branch ${BRANCH_DEV} with latest from ${BRANCH_MAIN}"

  cmd git checkout "${BRANCH_DEV}"
  if ! cmd git merge --no-ff --no-edit "${BRANCH_MAIN}"; then
    warn "Merge conflict in ${BRANCH_DEV}. Resolve this manually."
  fi

  cmd git push origin "${BRANCH_DEV}"

  echo
  info "Release ${new_tag} completed"
}

main "$@"
