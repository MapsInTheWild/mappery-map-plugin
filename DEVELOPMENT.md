# Development environment

Local WordPress stack for developing the Mappery plugin: nginx + PHP-FPM 8.3 +
MariaDB 11 via Docker Compose. The [mappery/](mappery/) directory is
bind-mounted as `wp-content/plugins/mappery`, so PHP/JS/CSS edits apply on
browser refresh — no rebuild needed.

## Quick start

```sh
cp .env.example .env   # optional: add your OpenCage / Thunderforest keys
./bin/setup.sh
```

Then open:

| URL | What |
| -- | -- |
| http://localhost:8080/map/ | The map page (shortcode `[mappery_map]`) |
| http://localhost:8080/wp-admin/ | Admin — user `admin`, password `admin` |
| http://localhost:8080/wp-json/mappery/v1/markers | GeoJSON consumed by the map |

The setup script is idempotent — re-run it any time. It starts the containers,
installs WordPress, activates the plugin, creates the Map page, stores API keys
from `.env`, and seeds 10 sample geotagged posts (3 clustered in Paris to
demo clustering) with generated placeholder featured images.

Without API keys everything still works except geocode search: the map falls
back to plain openstreetmap.org tiles, and coordinates can be entered manually
in the post editor.

## Everyday commands

```sh
docker compose up -d                 # start
docker compose logs -f wordpress     # PHP logs (WP_DEBUG_LOG is on)
docker compose run --rm wpcli wp ... # any WP-CLI command
docker compose down                  # stop
docker compose down -v               # stop and DELETE all data (full reset)
```

## Testing the plugin

- **Geocoding:** edit any post → "Locations" box in the sidebar. Search a
  place name (needs OpenCage key) and click a result to add it as a location
  row, or "Add coordinates manually". A post can have several locations;
  remove every row to un-tag it. Keys live under Settings → Mappery.
- **Maps:** the "Maps" admin menu lists maps with their shortcodes. Each map
  shows all geotagged posts, a category (incl. sub-categories) or a single
  post. The seed creates map "Street Art Map" embedded at `/street-art-map/`;
  `/map/` shows everything via a bare `[mappery_map]`.
- **Shortcode:** `[mappery_map id="42"]`, or ad hoc filters
  `category="street-art"`, `post="123"`, `post="current"`; display attributes
  `height`, `lat`, `lng`, `zoom`. Filtered maps auto-zoom to their markers
  unless a view is given.
- **REST:** `/wp-json/mappery/v1/markers?category=street-art` or `?post=7`.
- Markers are stored in the `wp_mappery_marker` table:
  `docker compose run --rm wpcli wp db query "SELECT * FROM wp_mappery_marker"`

## Packaging for a test site

```sh
./bin/package.sh
```

Builds `dist/mappery-<version>.zip` (version read from `mappery.php`),
excluding the dev seed script. Install it on any WordPress site via
Plugins → Add New → Upload. On upgrade, overwrite the plugin folder or
upload the new zip — the DB migrates automatically on version change
(`Mappery_DB::maybe_upgrade()`). Uninstalling keeps all data unless
"Remove all Mappery data" is ticked under Settings → Mappery.

## Notes

- MapLibre GL JS is bundled at [mappery/assets/vendor/](mappery/assets/vendor/)
  (v6.x from unpkg, as ES modules — `maplibre-gl.mjs` plus its
  `maplibre-gl-shared.mjs`/`maplibre-gl-worker.mjs` dependencies) — no CDN at
  runtime, which WordPress.org requires. `assets/js/map.js` is loaded as an ES
  module too and imports `maplibre-gl.mjs` directly (v6 dropped the old
  global/UMD build). When re-vendoring, bump the `?ver=` on that import in
  map.js so caches don't keep serving the old file under the same URL.
- The Thunderforest key appears in tile URLs client-side by default (inherent
  to raster tiles); restrict it by domain in their dashboard. Settings →
  Mappery has a "Tile proxy" option that instead serves tiles through
  `GET /wp-json/mappery/v1/tiles/{z}/{x}/{y}` (`Mappery_Proxy_Tiles`),
  keeping the key server-side; that route is gated by a
  same-site Referer/Origin check and a per-IP rate limit rather than a
  token, since a token embedded in the page HTML would go stale under page
  caching. The OpenCage key never leaves the server.
- Cluster-count labels load glyphs from demotiles.maplibre.org for now
  (bundling them is on the WordPress.org checklist in RELEASING.md).
