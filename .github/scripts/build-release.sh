#!/usr/bin/env bash
#
# Build the installable zip of the module, with the PDF documentation in every language.
#
#   .github/scripts/build-release.sh [output dir]     # default: dist/
#
# Outputs lapostesuivi-v<version>.zip (folder lapostesuivi/ inside, as PrestaShop expects) and
# lapostesuivi-<iso>.pdf. The zip holds the committed files of HEAD, without the development files
# (export-ignore in .gitattributes), plus the generated documentation in documentation/.
set -euo pipefail

MODULE_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
OUT_DIR="$(mkdir -p "${1:-$MODULE_DIR/dist}" && cd "${1:-$MODULE_DIR/dist}" && pwd)"
VERSION="$(sed -n "s/.*\$this->version = '\([^']*\)'.*/\1/p" "$MODULE_DIR/lapostesuivi.php" | head -n1)"

STAGING="$(mktemp -d)"
trap 'rm -rf "$STAGING"' EXIT

"$MODULE_DIR/documentation/src/build.sh"

git -C "$MODULE_DIR" archive --format=tar --prefix=lapostesuivi/ HEAD | tar -x -C "$STAGING"
LANGUAGES=(fr en es de)
for LANG_ISO in "${LANGUAGES[@]}"; do
    cp "$MODULE_DIR/documentation/lapostesuivi-$LANG_ISO.pdf" "$STAGING/lapostesuivi/documentation/"
    cp "$MODULE_DIR/documentation/lapostesuivi-$LANG_ISO.pdf" "$OUT_DIR/"
done

ZIP="$OUT_DIR/lapostesuivi-v$VERSION.zip"
(cd "$STAGING" && zip -q -r -X "$ZIP" lapostesuivi)

# The zip must contain the module and its documentation, and no development file.
LISTING="$(unzip -Z1 "$ZIP")"
for FILE in lapostesuivi/lapostesuivi.php lapostesuivi/documentation/lapostesuivi-fr.pdf \
    lapostesuivi/documentation/lapostesuivi-en.pdf lapostesuivi/documentation/lapostesuivi-es.pdf \
    lapostesuivi/documentation/lapostesuivi-de.pdf; do
    grep -qx "$FILE" <<<"$LISTING" || { echo "Missing in the zip: $FILE" >&2; exit 1; }
done
if grep -E '^lapostesuivi/(tests|\.github|documentation/src)/' <<<"$LISTING"; then
    echo "Development files in the zip" >&2
    exit 1
fi

echo "$ZIP"
