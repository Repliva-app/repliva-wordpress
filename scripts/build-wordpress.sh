#!/usr/bin/env bash
# Builds dist/repliva-wordpress.zip from repliva/.
# Lints every PHP file first (when php is installed) and compiles .po to .mo
# (when msgfmt is installed). The zip holds a single top-level "repliva/" folder,
# the layout WordPress expects for an upload.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
src="$root/repliva"
out="$root/dist"
zip_path="$out/repliva-wordpress.zip"

if command -v php >/dev/null 2>&1; then
  while IFS= read -r -d '' file; do
    php -l "$file" >/dev/null || { echo "PHP syntax error in $file" >&2; exit 1; }
  done < <(find "$src" -name '*.php' -print0)
  echo "php -l: ok"
else
  echo "php not found: skipping lint" >&2
fi

stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
cp -R "$src" "$stage/repliva"
find "$stage" \( -name '.DS_Store' -o -name '*.swp' \) -delete

if command -v msgfmt >/dev/null 2>&1; then
  for po in "$stage"/repliva/languages/*.po; do
    [ -e "$po" ] || continue
    msgfmt -o "${po%.po}.mo" "$po"
  done
fi

mkdir -p "$out"
rm -f "$zip_path"
(cd "$stage" && zip -qr -X "$zip_path" repliva)
echo "built $zip_path ($(du -h "$zip_path" | cut -f1))"
