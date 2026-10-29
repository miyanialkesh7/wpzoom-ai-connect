#!/usr/bin/env bash
# Builds a release from a tag: the zip served from wpzoom.com (with the updater), the WordPress.org zip (without
# it, guideline 8), and update-info.json for the updater. Usage: bin/build-release.sh 0.4.1 [out dir]
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION=${1:?usage: bin/build-release.sh <version> [out dir]}
OUT=${2:-dist}
TAG="v$VERSION"

git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || { echo "no tag $TAG"; exit 1; }
HEADER_VERSION=$(git show "$TAG:wpzoom-ai-connect.php" | sed -n 's/^ \* Version: *//p')
[ "$HEADER_VERSION" = "$VERSION" ] || { echo "tag $TAG has Version: $HEADER_VERSION"; exit 1; }

mkdir -p "$OUT"
SELF="$OUT/wpzoom-ai-connect.zip"
WPORG="$OUT/wpzoom-ai-connect-$VERSION-wporg.zip"
rm -f "$SELF" "$WPORG"

git archive --format=zip --prefix=wpzoom-ai-connect/ -o "$SELF" "$TAG"
cp "$SELF" "$WPORG"
zip -q -d "$WPORG" 'wpzoom-ai-connect/updater/*' >/dev/null

unzip -l "$SELF" | grep -q 'wpzoom-ai-connect/updater/updater.php' || { echo "self-hosted zip has no updater"; exit 1; }
if unzip -l "$WPORG" | grep -q '/updater/'; then echo "WordPress.org zip still has the updater"; exit 1; fi
if unzip -p "$WPORG" 'wpzoom-ai-connect/*.php' 'wpzoom-ai-connect/includes/*.php' | grep -q 'PucFactory\|update-info.json'; then
  echo "WordPress.org zip references the updater"; exit 1
fi

TMP=$(mktemp -d)
git archive "$TAG" readme.txt wpzoom-ai-connect.php | tar -x -C "$TMP"
python3 bin/update-info.py "$TMP" "$VERSION" "$OUT/update-info.json"
rm -rf "$TMP"

ls -la "$SELF" "$WPORG" "$OUT/update-info.json"
echo "Upload $SELF and $OUT/update-info.json to wp-content/uploads/wpzoom-ai-connect/ on wpzoom.com; submit $WPORG to WordPress.org."
