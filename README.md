# MAPPERY PLUGIN — PROJECT PLANNING

## STATUS (updated 2026-08-16)

**Stages 1 and 2 are built and working**, plus a feature refinement (v0.3.0): multiple locations per post, multiple maps, and deployment packaging. See [DEVELOPMENT.md](DEVELOPMENT.md) for how to run and test locally (`./bin/setup.sh`, then http://localhost:8080/map/).

| Stage | Status |
| -- | -- |
| 1 — Core geocoding plugin | ✅ Done |
| 2 — Map display | ✅ Done (+ multi-map/multi-marker refinement) |
| 3 — Location parsing | Not started |
| 4 — Publish-ready version | In progress (packaging script and optional Thunderforest tile proxy exist) |

### v0.7.0 Tile proxy (2026-08-16)
- Added an optional server-side tile proxy for Thunderforest: a "Tile proxy" checkbox under Settings → Mappery routes tiles through `GET /wp-json/mappery/v1/tiles/{z}/{x}/{y}` (`Mappery_Proxy_Tiles`) instead of calling Thunderforest directly from the browser, so the API key never reaches visitors. Off by default.
- The route is gated by a same-site Referer/Origin check plus a per-IP rate limit rather than a time-limited token, since the map's HTML can sit behind a page cache (this site runs behind Cloudflare) for longer than a token would stay valid.

### v0.6.0 MapLibre v6  (2026-08-10)
- Upgraded the bundled MapLibre GL JS from v5 to v6. The library now ships as ES modules only (no more UMD/global build), so map.js loads as a module and imports it directly instead of relying on a `maplibregl` global.
- **Note:** some hosts don't serve `.mjs` files with the `application/javascript` MIME type by default, which breaks the module import. On Hostinger, fix it by adding to `.htaccess`:
  ```
  <IfModule mod_mime.c>
      AddType application/javascript .mjs
  </IfModule>
  ```

### v0.5.0
- Added a mobile bottom sheet: on phone-width screens, tapping a pin or small cluster now opens a slide-up sheet from the bottom of the screen (with Prev/Next stepping, same as desktop) instead of a map popup. Body scroll is locked while it's open.
- On phone-width screens, the zoom and fullscreen buttons are now hidden (pinch-to-zoom replaces them); the home button remains.
- Fixed pinch-to-zoom not working on touch devices: disabling pinch-to-rotate via touchZoomRotate.disableRotation() was also breaking pinch-to-zoom in this MapLibre version, despite matching the library's own documented example. Pinch-to-rotate is now left enabled as a trade-off for reliable pinch-to-zoom.

### v0.4.1
- Fixed the map failing to load entirely on sites running Cloudflare's Rocket Loader: it was executing scripts out of order, so map.js sometimes ran before maplibre-gl.js had defined the library it depends on. Both scripts are now excluded from Rocket Loader.
- Removed a second, related script-ordering dependency: map configuration (tile URLs, attribution, glyphs) is now passed via a data-config attribute on the map's own element instead of a separately-injected inline script.

### v0.4.0 Map changes (2026-07-19)

- Basemap: use the `atlas-canvas` grey style and the `api.` instead of `tile.`
- Maps: prevent map rotation and hide the compass

### v0.3.0 refinement (2026-07-17)

- **Multiple locations per post** — the metabox is now a repeatable list of location rows (DB schema v2 drops the one-marker-per-post constraint; migration runs automatically on upgrade).
- **Multiple maps** — a "Maps" custom post type in the admin: each map shows all geotagged posts, a category (including sub-categories) or a single post, with optional initial view and height. The list table shows each map's shortcode.
- **Shortcode** — `[mappery_map id="42"]` for saved maps, or ad hoc: `[mappery_map category="street-art"]`, `[mappery_map post="123"]`, `[mappery_map post="current"]` (a post's own markers, for use in post content/templates). Filtered maps auto-zoom to their markers unless lat/lng/zoom is set.
- **REST** — `GET /wp-json/mappery/v1/markers` accepts `category` (ID or slug) and `post` filters.
- **Uninstall setting** — data is kept on uninstall by default; Settings → Mappery has an opt-in "remove all data" checkbox.
- **Packaging** — `./bin/package.sh` builds `dist/mappery-<version>.zip` for deployment (excludes the dev seed script); plugin now ships `readme.txt` (WordPress.org format), `LICENSE` (GPL-2.0) and `Requires at least/Requires PHP` headers. Tested on WordPress 7.0.1 / PHP 8.3.

What exists so far:

- **Plugin** ([mappery/](mappery/)) — activation creates the `wp_mappery_marker` custom table (schema below, plus `id` primary key and `created_at`/`updated_at` timestamps).
- **Stage 1 — geocoding:**
  - "Location" metabox on the post edit screen: free-text place search against OpenCage (pick from up to 5 candidates, stores place name + coordinates + confidence) or manual lat/lng entry; explicit "remove location" checkbox.
  - Editing coordinates by hand resets `geocode_source` to `manual` and clears confidence.
  - Settings → Mappery page for the OpenCage and Thunderforest API keys.
  - "Location" column on the admin posts list (place name + source).
  - OpenCage is called server-side via `GET /wp-json/mappery/v1/geocode` (requires `edit_posts`); the key never reaches the browser.
- **Stage 2 — map:**
  - `[mappery_map]` shortcode (attributes: `height`, `lat`, `lng`, `zoom`) rendering a MapLibre GL map with clustered pins; click a cluster to zoom, click a pin for a popup with featured image, excerpt and link.
  - Public `GET /wp-json/mappery/v1/markers` endpoint returning all geotagged published posts as GeoJSON.
  - Thunderforest Atlas tiles when a key is set, plain OpenStreetMap tiles otherwise (dev fallback). Optional server-side tile proxy (Settings → Mappery) keeps the Thunderforest key out of the browser.
  - MapLibre GL JS v6 bundled in the plugin (no CDN — required for WordPress.org in Stage 4).
- **Dev environment** — Docker Compose stack (nginx + PHP-FPM 8.3 + MariaDB 11 + WP-CLI); `./bin/setup.sh` installs WordPress, activates the plugin, creates the Map page and seeds 10 sample geotagged posts with placeholder featured images. Uninstalling the plugin drops the table and options.

Known deferrals to Stage 4: the Thunderforest tile proxy (v0.7.0) is opt-in — direct tile URLs remain the default and expose the key client-side unless "Tile proxy" is enabled under Settings → Mappery (restrict the key by domain in that case). Cluster-count label fonts still load from demotiles.maplibre.org instead of being bundled.

## PROJECT OVERVIEW
**Site:** mappery.org **What the site does:** A daily-published blog where each post features a photograph of a map found in the real world — on street furniture, clothing, food, drink, art, and other objects. There are currently approximately 2,200 posts of which 1,400 posts have geographic coordinates attached.

**What the plugin does:** A WordPress plugin that:
- Displays all geotagged posts as clustered pins on an interactive map (MapLibre GL + OpenStreetMap tiles via Thunderforest)
- When a pin is clicked, shows the post's featured image and text (or an excerpt)
- On the post edition, it provides a geocoding workflow so editors can tag posts with coordinates — either via automated location parsing or manual input

**Why we're building it:** To give readers a way to explore posts geographically, and to build an internal tool for tagging the existing and future post archive with coordinates.

**Long-term goal:** Publish the plugin so other WordPress sites can use it. This requires abstracting API keys through a proxy so users can supply their own keys securely.

## BUILD STAGES

### Stage 1 — Core geocoding plugin (no parsing)
- WordPress plugin that connects to the OpenCage geocoder API
- Stores coordinates in a custom table in the WordPress database
- Allows manual input of coordinates per post
- Editor interface within WordPress admin

### Stage 2 — Map display
- MapLibre GL JS map page/shortcode
- Loads geotagged posts as clustered pins
- OpenStreetMap tiles served via Thunderforest (Atlas Canvas style)
- Click a pin → popup showing featured image + post text or excerpt
 
### Stage 3 — Location parsing
- Parse post text to extract location references
- Prompt the editor with the detected location for confirmation or correction
- On approval, send to OpenCage and store returned coordinates
- Option to manually override at any point

### Stage 4 — Publish-ready version
- Abstract all API keys through a server-side proxy
- Settings page for users to enter their own API keys
- Documentation and packaging for WordPress plugin directory

## TECHNICAL DECISIONS

- **Mapping library:** MapLibre GL JS 
- **Tile provider:** Thunderforest (Atlas Canvas style) via OpenStreetMap 
- **Geocoder:** OpenCage Geocoding API 
- **Platform:** WordPress plugin (self-hosted) 
- **Database:** Custom table in WordPress DB for coordinate storage, preferred over WordPress post meta for flexibility. Proposed fields: post_id, place_name, latitude, longitude, geocode_source (e.g. manual, opencage, import), geocode_confidence (OpenCage's 1–10 rating). Arnaud to check existing table structure before finalising.
- **API key security (Stage 4):** Proxy approach (server-side) — no keys exposed in client code
- **Parsing posts (Stage 3):** spaCy ruled out due to Python/PHP incompatibility. Approach for Stage 2: use a cloud NER API callable from PHP (Google Natural Language API or AWS Comprehend), or rely on OpenCage's own fuzzy text search as a simpler alternative. Arnaud to investigate options before Stage 3 begins.

### Suggested table structure

**mappery_marker**

| Field | Description |
| -- | -- |
| post_id | Links the coordinates to a WordPress post| 
| place_name | Human-readable location label (e.g. "Paris, France") |
| latitude | latitude in Decimal format |
| longitude | longitude in Decimal format |
| geocode_source | How the coordinates were obtained — e.g. manual, opencage, import |
| created_at | Creation date |
| updated_at | Updated date |


Splitting the flag into two fields — `geocode_source` and `geocode_confidence` — gives you much more useful information than a single flag. For example, you could later filter for "all posts that were auto-geocoded with a low confidence score" and manually review those.

## Notes

- **DB storage:** Revised again — custom table preferred over post meta, given existing separate table and need for flexibility. Proposed fields: post_id, place_name, latitude, longitude, geocode_source, geocode_confidence. Arnaud to check existing table structure before finalising.
- **Licensing:** Thunderforest and OpenCage both acceptable for a public plugin, provided users supply their own API keys. Check Thunderforest's terms before WordPress.org submission.
- **Map display:** Build as shortcode ([mappery_map]) for Stage 3. Add Gutenberg block as a Stage 4 enhancement.