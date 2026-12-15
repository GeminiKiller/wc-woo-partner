#!/usr/bin/env bash
# Builds an installable plugin zip: dist/wc-partner-program-<version>.zip
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION=$(grep -m1 "Version:" wc-partner-program.php | awk '{print $NF}')
OUT="dist/wc-partner-program-${VERSION}.zip"
rm -rf dist/build && mkdir -p dist/build/wc-partner-program
# rsync does not understand "!pattern" in an exclude file, so turn those lines
# into include rules that come before the excludes.
RULES=()
while IFS= read -r line || [ -n "$line" ]; do
  line="${line%$'\r'}"
  case "$line" in
    ''|'#'*) ;;
    '!'*) RULES=("--include=${line#!}" "${RULES[@]}") ;;
    *) RULES+=("--exclude=$line") ;;
  esac
done < .distignore
rsync -a "${RULES[@]}" ./ dist/build/wc-partner-program/
(cd dist/build && zip -qr "../wc-partner-program-${VERSION}.zip" wc-partner-program)
rm -rf dist/build
echo "$OUT"
