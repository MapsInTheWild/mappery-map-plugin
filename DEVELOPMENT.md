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

- **Stage 1 (geocoding):** edit any post → "Location" box in the sidebar.
  Search a place name (needs OpenCage key) or type lat/lng manually, save,
  and check the Location column on the posts list. Keys live under
  Settings → Mappery.
- **Stage 2 (map):** visit `/map/`. Click clusters to zoom, pins for the
  popup (featured image + excerpt + link). Shortcode accepts
  `[mappery_map height="500px" lat="48.85" lng="2.35" zoom="4"]`.
- Markers are stored in the `wp_mappery_marker` table:
  `docker compose run --rm wpcli wp db query "SELECT * FROM wp_mappery_marker"`

## Notes

- MapLibre GL JS is bundled at [mappery/assets/vendor/](mappery/assets/vendor/)
  (v5.x from unpkg) — no CDN at runtime, which WordPress.org requires.
- The Thunderforest key appears in tile URLs client-side (inherent to raster
  tiles); restrict it by domain in their dashboard. Stage 4 moves it behind a
  proxy. The OpenCage key never leaves the server.
- Cluster-count labels load glyphs from demotiles.maplibre.org for now —
  bundle fonts with the plugin in Stage 4.
