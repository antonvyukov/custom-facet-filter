#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
TAG="${1:-}"
[[ "$TAG" =~ ^v[0-9]+(\.[0-9]+)+$ ]] || { echo 'Usage: bash scripts/build-release.sh vX.Y.Z' >&2; exit 1; }
VERSION="${TAG#v}"
grep -qxF " * Version: $VERSION" custom-facet-filter.php
grep -qxF "define('CFF_VERSION', '$VERSION');" custom-facet-filter.php
grep -qxF "Stable tag: $VERSION" readme.txt
grep -qF "custom-facet-filter-$VERSION.zip" README.md
find admin includes -name '*.php' -type f -print0 | xargs -0 -r -n1 php -l
php -l custom-facet-filter.php
php tests/updater-test.php
if command -v node >/dev/null; then find admin assets -name '*.js' -type f -print0 | xargs -0 -r -n1 node --check; fi
mkdir -p dist
WORK="$(mktemp -d)"
trap 'rm -rf -- "$WORK"' EXIT
mkdir "$WORK/custom-facet-filter"
cp -R admin assets includes custom-facet-filter.php README.md readme.txt LICENSE "$WORK/custom-facet-filter/"
if [[ -d languages ]]; then cp -R languages "$WORK/custom-facet-filter/"; fi
(cd "$WORK" && zip -qr "custom-facet-filter-$VERSION.zip" custom-facet-filter)
unzip -t "$WORK/custom-facet-filter-$VERSION.zip"
mv -- "$WORK/custom-facet-filter-$VERSION.zip" "dist/custom-facet-filter-$VERSION.zip"
echo "Built dist/custom-facet-filter-$VERSION.zip"
