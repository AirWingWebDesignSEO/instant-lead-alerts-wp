#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PLUGIN_SLUG="instant-lead-alerts-wp"
OUT="$ROOT/${PLUGIN_SLUG}.zip"
STAGE="$ROOT/.release/${PLUGIN_SLUG}"

rm -rf "$ROOT/.release"
mkdir -p "$STAGE"

rsync -a \
  --exclude '.git' \
  --exclude '.release' \
  --exclude '*.zip' \
  --exclude '__MACOSX' \
  --exclude '.DS_Store' \
  "$ROOT/" "$STAGE/"

rm -f "$OUT"
(cd "$ROOT/.release" && zip -r "$OUT" "$PLUGIN_SLUG")
rm -rf "$ROOT/.release"

echo "Created $OUT"
