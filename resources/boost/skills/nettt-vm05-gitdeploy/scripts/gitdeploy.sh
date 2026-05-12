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
