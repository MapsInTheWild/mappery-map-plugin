#!/usr/bin/env bash
#
# Package the plugin for deployment: builds dist/mappery-<version>.zip
# containing only what a production site needs (no dev seed script, no
# docker/dev files — those live outside mappery/ anyway).
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION=$(grep -E '^\s*\*\s*Version:' mappery/mappery.php | head -1 | awk '{print $NF}')
if [ -z "$VERSION" ]; then
  echo "Could not read the version from mappery/mappery.php" >&2
  exit 1
fi

DIST=dist
STAGE="$DIST/mappery"
ZIP="mappery-$VERSION.zip"

rm -rf "$STAGE"
mkdir -p "$STAGE"

rsync -a mappery/ "$STAGE/" \
  --exclude 'bin/' \
  --exclude '.DS_Store'

(cd "$DIST" && rm -f "$ZIP" && zip -rq "$ZIP" mappery)
rm -rf "$STAGE"

echo "Built $DIST/$ZIP"
unzip -l "$DIST/$ZIP" | tail -1
