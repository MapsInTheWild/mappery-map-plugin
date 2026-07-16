#!/usr/bin/env bash
#
# One-shot dev environment setup: starts the stack, installs WordPress,
# activates the plugin, creates the map page and seeds sample geotagged posts.
# Safe to re-run.
set -euo pipefail
cd "$(dirname "$0")/.."

SITE_URL="http://localhost:8080"

if [ -f .env ]; then
  set -a
  # shellcheck disable=SC1091
  . ./.env
  set +a
fi

wp() {
  docker compose run --rm --no-deps wpcli wp "$@"
}

echo "==> Starting containers..."
docker compose up -d

echo "==> Waiting for WordPress core files..."
for _ in $(seq 1 30); do
  if wp core version >/dev/null 2>&1; then
    break
  fi
  sleep 2
done

if ! wp core is-installed >/dev/null 2>&1; then
  echo "==> Installing WordPress..."
  wp core install \
    --url="$SITE_URL" \
    --title="Mappery Dev" \
    --admin_user=admin \
    --admin_password=admin \
    --admin_email=dev@example.com \
    --skip-email
  wp rewrite structure '/%postname%/'
fi

echo "==> Activating plugin..."
wp plugin activate mappery

if [ -n "${OPENCAGE_API_KEY:-}" ]; then
  echo "==> Setting OpenCage API key..."
  wp option update mappery_opencage_api_key "$OPENCAGE_API_KEY"
fi
if [ -n "${THUNDERFOREST_API_KEY:-}" ]; then
  echo "==> Setting Thunderforest API key..."
  wp option update mappery_thunderforest_api_key "$THUNDERFOREST_API_KEY"
fi

if ! wp post list --post_type=page --name=map --field=ID | grep -q .; then
  echo "==> Creating map page..."
  wp post create --post_type=page --post_status=publish \
    --post_title="Map" --post_name=map --post_content='[mappery_map]' >/dev/null
fi

echo "==> Seeding sample geotagged posts..."
wp eval-file wp-content/plugins/mappery/bin/seed.php

echo
echo "Done."
echo "  Site:  $SITE_URL"
echo "  Map:   $SITE_URL/map/"
echo "  Admin: $SITE_URL/wp-admin/  (admin / admin)"
