#!/usr/bin/env bash
#
# Build the PDF documentation of the module, one file per language:
#   documentation/lapostesuivi-<fr|en|es|de>.pdf
#
#   documentation/src/build.sh            # all languages
#   documentation/src/build.sh fr en      # some languages
#
# Needs a LaTeX distribution with latexmk and the babel languages (on Debian/Ubuntu: latexmk,
# texlive-latex-recommended, texlive-latex-extra, texlive-fonts-recommended, texlive-lang-french,
# texlive-lang-german, texlive-lang-spanish).
set -euo pipefail

SRC_DIR="$(cd "$(dirname "$0")" && pwd)"
DOC_DIR="$(dirname "$SRC_DIR")"
MODULE_DIR="$(dirname "$DOC_DIR")"
BUILD_DIR="${LPS_DOC_BUILD_DIR:-$SRC_DIR/build}"

VERSION="$(sed -n "s/.*\$this->version = '\([^']*\)'.*/\1/p" "$MODULE_DIR/lapostesuivi.php" | head -n1)"
if [ -z "$VERSION" ]; then
    echo "Unable to read the module version in lapostesuivi.php" >&2
    exit 1
fi

if [ "$#" -gt 0 ]; then
    LANGUAGES=("$@")
else
    LANGUAGES=(fr en es de)
fi

mkdir -p "$BUILD_DIR"
cd "$SRC_DIR"
for LANG_ISO in "${LANGUAGES[@]}"; do
    echo "Building the documentation ($LANG_ISO, version $VERSION)"
    latexmk -pdf -interaction=nonstopmode -halt-on-error -quiet \
        -usepretex="\\def\\lpsversion{$VERSION}" \
        -outdir="$BUILD_DIR" "lapostesuivi-$LANG_ISO.tex"
    cp "$BUILD_DIR/lapostesuivi-$LANG_ISO.pdf" "$DOC_DIR/lapostesuivi-$LANG_ISO.pdf"
done
