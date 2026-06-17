#!/usr/bin/env bash
set -Eeuo pipefail

# git-deploy.sh
# Kopieer ALLE gewijzigde bestanden sinds BASE naar OUTDIR, mapstructuur behouden.
# Gebruik:
#   ./git-deploy.sh <BASE> [OUTDIR]
# Voorbeelden:
#   ./git-deploy.sh abc1234
#   ./git-deploy.sh origin/production deploy-2025-08-15
#
# Let op:
# - Verwijderde of hernoemde (oude pad) bestanden worden NIET automatisch op de server verwijderd.
#   We schrijven die paden weg in OUTDIR/deleted.txt zodat je ze handmatig via FTP kunt verwijderen.

BASE="${1:-}"
OUTDIR="${2:-deploy}"
DIFF_FILTER="ACMRTUXB"  # Add, Copy, Modify, Rename, Type, Unmerged, Unknown, Broken

# Frontend build: lokaal `npm run build` draaien en de output meenemen in de bundel.
# vm05 heeft moeite met recente npm-versies, daarom bouwen we lokaal en uploaden
# we de gecompileerde assets mee. Build-output staat doorgaans in .gitignore en
# komt dus niet via `git diff` mee — daarom wordt die hieronder apart verzameld.
#   GITDEPLOY_BUILD=0   → build volledig overslaan
RUN_BUILD="${GITDEPLOY_BUILD:-1}"
# Mappen die ALTIJD volledig worden meegenomen (Vite). Compleet kopiëren is nodig
# omdat Vite gehashte bestandsnamen gebruikt: ongewijzigde chunks worden niet
# opnieuw weggeschreven, maar de manifest verwijst er wél naar.
BUILD_OUTPUT_DIRS=(
  "public/build"
)
# Map die na de build wordt gescand op verse output (bv. Laravel Mix: public/css,
# public/js, public/mix-manifest.json). Leeg laten ("") om dit over te slaan.
BUILD_SCAN_DIR="public"

# Excludes: AI/editor/tooling-bestanden die nooit naar productie moeten.
# Pas deze lijsten aan om de default exclude-set te veranderen.
EXCLUDE_DIRS=(
  ".ai"
  ".claude"
  ".gemini"
  ".cursor"
  ".idea"
  ".vscode"
  "prompts"
  "tests"
)
EXCLUDE_FILES=(
  "CLAUDE.md"
  "GEMINI.md"
  "AGENTS.md"
  "boost.json"
  ".mcp.json"
  ".repomixignore"
  ".repomix-output.txt"
  "repomix.config.json"
  ".editorconfig"
  "phpunit.xml"
  "pint.json"
)

should_exclude() {
  local file="$1"
  local dir f
  for dir in "${EXCLUDE_DIRS[@]}"; do
    if [[ "$file" == "$dir/"* ]]; then
      return 0
    fi
  done
  for f in "${EXCLUDE_FILES[@]}"; do
    if [[ "$file" == "$f" ]]; then
      return 0
    fi
  done
  return 1
}

# Draai lokaal de frontend build, mits zinvol. Slaat netjes over als er geen
# package.json of geen "build"-script is, of als GITDEPLOY_BUILD=0 is gezet.
maybe_run_build() {
  if [[ "$RUN_BUILD" != "1" ]]; then
    echo "➤ Frontend build overgeslagen (GITDEPLOY_BUILD=0)."
    return 0
  fi

  if [[ ! -f package.json ]]; then
    echo "➤ Geen package.json gevonden; frontend build overgeslagen."
    RUN_BUILD=0
    return 0
  fi

  if ! node -e "process.exit((require('./package.json').scripts||{}).build?0:1)" >/dev/null 2>&1; then
    echo "➤ Geen \"build\"-script in package.json; frontend build overgeslagen."
    RUN_BUILD=0
    return 0
  fi

  echo "➤ Lokale frontend build draaien (npm)…"
  if [[ -f package-lock.json ]]; then
    npm ci
  else
    npm install
  fi

  if ! npm run build; then
    echo "Error: 'npm run build' is mislukt. Bundel afgebroken zodat er geen onvolledige assets worden geüpload." >&2
    exit 1
  fi
  echo "➤ Frontend build klaar."
}

# Neem de build-output mee in de bundel. Volledige build-mappen (Vite) worden
# compleet gekopieerd; daarnaast wordt BUILD_SCAN_DIR gescand op bestanden die
# verser zijn dan BUILD_MARKER (verse output van bv. Laravel Mix).
copy_build_outputs() {
  if [[ "$RUN_BUILD" != "1" ]]; then
    return 0
  fi

  local copied=0 d n

  for d in "${BUILD_OUTPUT_DIRS[@]}"; do
    if [[ -d "$d" ]]; then
      install -d "${OUTDIR}/${d}"
      cp -pR "$d/." "${OUTDIR}/${d}/"
      n=$(find "$d" -type f | wc -l | tr -d '[:space:]')
      copied=$((copied + n))
      echo "➤ Build-map volledig meegenomen: ${d}/ (${n} bestand(en))."
    fi
  done

  if [[ -n "$BUILD_SCAN_DIR" && -d "$BUILD_SCAN_DIR" && -f "$BUILD_MARKER" ]]; then
    while IFS= read -r -d '' FILE; do
      FILE="${FILE#./}"
      should_exclude "$FILE" && continue

      # Sla bestanden over die al via een volledige build-map zijn gekopieerd.
      local skip=0 bd
      for bd in "${BUILD_OUTPUT_DIRS[@]}"; do
        if [[ "$FILE" == "$bd/"* ]]; then
          skip=1
          break
        fi
      done
      [[ "$skip" == 1 ]] && continue

      if [[ -f "$FILE" ]]; then
        install -d "${OUTDIR}/$(dirname "$FILE")"
        cp -p "$FILE" "${OUTDIR}/${FILE}"
        copied=$((copied + 1))
      fi
    done < <(find "$BUILD_SCAN_DIR" -type f -newer "$BUILD_MARKER" -print0)
  fi

  echo "➤ Build-output toegevoegd aan bundel: ${copied} bestand(en)."
}

if [[ -z "$BASE" ]]; then
  echo "Usage: $0 <BASE-commit|tag|branch> [OUTDIR]" >&2
  exit 1
fi

# 1) Controleer of we in een git repo staan en of BASE bestaat
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || {
  echo "Error: Dit is geen git repository." >&2
  exit 1
}
git rev-parse --verify "${BASE}^{commit}" >/dev/null 2>&1 || {
  echo "Error: BASE '${BASE}' is geen geldige commit/tag/branch." >&2
  exit 1
}

# Als map bestaat: volledig verwijderen (incl. hidden files zoals .ai/.claude van vorige runs)
if [ -d "$OUTDIR" ]; then
  rm -rf "$OUTDIR"
fi

# 2) Maak outputmap
mkdir -p "$OUTDIR"

# Markeerpunt vóór de build, zodat we verse build-output kunnen herkennen.
# Buiten OUTDIR plaatsen zodat het niet mee de bundel in gaat.
BUILD_MARKER="$(mktemp)"
trap 'rm -f "$BUILD_MARKER"' EXIT

# 2b) Lokale frontend build draaien (vóór het verzamelen, zodat de assets bestaan)
maybe_run_build

echo "➤ Verzamelen van gewijzigde bestanden sinds '${BASE}' → HEAD…"

# 3) Kopieer gewijzigde bestanden (null-terminated voor paden met spaties)
#    We gebruiken 'install -d' i.p.v. 'mkdir -p' per bestand, dat is portable.
CHANGED_COUNT=0
SKIPPED_COUNT=0
# Gebruik -z zodat we veilig door bestandsnamen met spaties/nieuwe regels lopen.
while IFS= read -r -d '' FILE; do
  # Filter AI/editor/tooling-bestanden uit
  if should_exclude "$FILE"; then
    ((SKIPPED_COUNT++)) || true
    continue
  fi
  # Sla alleen reguliere bestanden over die *bestaan* in de werkdirectory
  if [[ -f "$FILE" ]]; then
    install -d "${OUTDIR}/$(dirname "$FILE")"
    # -p behoudt timestamps/permissions voor zover mogelijk
    cp -p "$FILE" "${OUTDIR}/${FILE}"
    ((CHANGED_COUNT++)) || true
  fi
done < <(git diff --name-only -z --diff-filter="$DIFF_FILTER" "${BASE}..HEAD")

echo "➤ Gekopieerd: ${CHANGED_COUNT} bestand(en) naar '${OUTDIR}/'."
echo "➤ Overgeslagen (excluded): ${SKIPPED_COUNT} bestand(en)."

# 3b) Build-output (Vite/Mix) meenemen — staat vaak in .gitignore en mist dus in de diff.
copy_build_outputs

# 4) Verzamelen van verwijderde paden (handmatig verwijderen op server)
: > "${OUTDIR}/deleted.txt"
while IFS= read -r -d '' DELETED; do
  if should_exclude "$DELETED"; then
    continue
  fi
  printf "%s\n" "$DELETED" >> "${OUTDIR}/deleted.txt"
done < <(git diff --name-only -z --diff-filter=D "${BASE}..HEAD")

DELETED_COUNT=0
if [[ -s "${OUTDIR}/deleted.txt" ]]; then
  DELETED_COUNT=$(wc -l < "${OUTDIR}/deleted.txt" | tr -d '[:space:]')
  echo "➤ Aantal verwijderde paden sinds '${BASE}': ${DELETED_COUNT}"
  echo "   Zie: ${OUTDIR}/deleted.txt  (handmatig verwijderen via FTP)"
else
  echo "➤ Geen verwijderde paden gevonden."
  rm -f "${OUTDIR}/deleted.txt"
fi

# 5) Extra: toon renames (alleen informatief; oude pad blijft op server bestaan)
#    We schrijven een klein overzicht weg (old -> new).
RENAMES_FILE="${OUTDIR}/renames.txt"
: > "$RENAMES_FILE"
# name-status -M toont Rxxx  old<TAB>new
while IFS= read -r LINE; do
  STATUS="${LINE%%$'\t'*}"
  REST="${LINE#*$'\t'}"
  if [[ "$STATUS" == R* ]]; then
    OLD="${REST%%$'\t'*}"
    NEW="${REST#*$'\t'}"
    if should_exclude "$OLD" || should_exclude "$NEW"; then
      continue
    fi
    printf "%s -> %s\n" "$OLD" "$NEW" >> "$RENAMES_FILE"
  fi
done < <(git diff --name-status -M "${BASE}..HEAD")

if [[ -s "$RENAMES_FILE" ]]; then
  echo "➤ Renames gedetecteerd. Overzicht: ${RENAMES_FILE}"
  echo "   Let op: het OUDE pad blijft op de server staan; verwijder zo nodig handmatig."
else
  rm -f "$RENAMES_FILE"
fi

echo "✔ Klaar. Upload nu de INHOUD van '${OUTDIR}/' naar je server via FTP."
