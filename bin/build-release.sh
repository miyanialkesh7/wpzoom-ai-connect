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

# Listings go into variables first: `grep -q` closing a pipe early would fail the pipeline under pipefail.
SELF_LIST=$(unzip -l "$SELF"); WPORG_LIST=$(unzip -l "$WPORG"); WPORG_PHP=$(unzip -p "$WPORG" 'wpzoom-ai-connect/*.php')  # unzip's * also matches across folders
[[ "$SELF_LIST" == *wpzoom-ai-connect/updater/updater.php* ]] || { echo "self-hosted zip has no updater"; exit 1; }
[[ "$WPORG_LIST" != */updater/* ]] || { echo "WordPress.org zip still has the updater"; exit 1; }
[[ "$WPORG_PHP" != *PucFactory* && "$WPORG_PHP" != *update-info.json* ]] || { echo "WordPress.org zip references the updater"; exit 1; }

TMP=$(mktemp -d)
git archive "$TAG" readme.txt wpzoom-ai-connect.php | tar -x -C "$TMP"
python3 bin/update-info.py "$TMP" "$VERSION" "$OUT/update-info.json"
rm -rf "$TMP"

ls -la "$SELF" "$WPORG" "$OUT/update-info.json"
echo "Upload $SELF and $OUT/update-info.json to wp-content/uploads/wpzoom-ai-connect/ on wpzoom.com; submit $WPORG to WordPress.org."
