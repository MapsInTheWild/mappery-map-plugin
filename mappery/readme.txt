=== Mappery ===
Contributors: mappery
Tags: map, geocoding, maplibre, openstreetmap, geolocation
Requires at least: 6.2
Tested up to: 7.1.5
Requires PHP: 7.4
Stable tag: 0.7.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Geocode posts with OpenCage and display them as clustered pins on interactive MapLibre maps.

== Description ==

Mappery lets editors attach one or more locations to posts and display them on interactive maps.

* **Geocoding workflow** — a Locations box on the post edit screen: search a place name (via the OpenCage API, server-side so your key is never exposed) or enter coordinates manually. Each location records how it was obtained (manual, OpenCage, import) and OpenCage's 1–10 confidence rating.
* **Multiple locations per post** and any number of maps.
* **Maps** — create maps in the admin showing all geotagged posts, posts in a category (including sub-categories), or a single post, then embed them with a shortcode.
* **Clustered pins** — powered by MapLibre GL JS (bundled). Clicking a pin shows the post's featured image, excerpt and a link. Map tiles from Thunderforest (Atlas style) with your API key, or plain OpenStreetMap tiles without one. An optional server-side tile proxy keeps your Thunderforest key out of the browser entirely.

= Shortcode =

* `[mappery_map id="42"]` — a map configured under Maps in the admin
* `[mappery_map]` — all geotagged posts
* `[mappery_map category="street-art"]` — posts in a category (slug or ID)
* `[mappery_map post="123"]` / `[mappery_map post="current"]` — markers of one post
* Optional attributes: `height`, `lat`, `lng`, `zoom`

== Installation ==

1. Upload the plugin zip via Plugins → Add New → Upload, or unzip into `wp-content/plugins/`.
2. Activate it.
3. Add your OpenCage and Thunderforest API keys under Settings → Mappery.
4. Edit a post and use the Locations box, then create a map under Maps and paste its shortcode into a page.

== Frequently Asked Questions ==

= Where are coordinates stored? =

In a dedicated `mappery_marker` database table (not post meta). By default the table is kept when the plugin is uninstalled; opt in to full data removal under Settings → Mappery.

= Do I need API keys? =

An OpenCage key is required for place-name search (manual coordinate entry works without it). A Thunderforest key is recommended for production tile serving; without one the map uses openstreetmap.org tiles, which are not suitable for busy production sites.

== External services ==

This plugin connects to the following third-party services:

* **OpenCage Geocoding API** (https://opencagedata.com/) — when an editor searches a place name in the Locations box, the search text and your API key are sent from your server to OpenCage. Nothing is sent to OpenCage from visitors' browsers. Terms: https://opencagedata.com/terms — Privacy: https://opencagedata.com/gdpr
* **Thunderforest** (https://www.thunderforest.com/) — when a Thunderforest API key is set, map tiles are requested from Thunderforest by the visitor's browser (tile coordinates and your API key), or by your server if the Tile proxy setting is enabled. Terms: https://www.thunderforest.com/terms/ — Privacy: https://www.thunderforest.com/privacy/
* **OpenStreetMap tile servers** (https://www.openstreetmap.org/) — when no Thunderforest key is set, map tiles are requested from tile.openstreetmap.org by the visitor's browser. Tile usage policy: https://operations.osmfoundation.org/policies/tiles/ — Privacy: https://osmfoundation.org/wiki/Privacy_Policy
* **MapLibre demo tiles** (https://demotiles.maplibre.org/) — the visitor's browser loads the font used for cluster-count labels from this server.

== Source code ==

The bundled MapLibre GL JS library (`assets/vendor/`, BSD-3-Clause) is the unmodified upstream build. Its source is at https://github.com/maplibre/maplibre-gl-js. Mappery's own source and development environment are at https://github.com/MapsInTheWild/mappery-map-plugin.

== Changelog ==

= 0.7.1 =
* Tile proxy hardening: requests without a Referer or Origin header are now rejected on live sites (still allowed in local/development environments), closing a way for scripted clients to bypass the same-site check.

= 0.7.0 =
* Added an optional server-side tile proxy for Thunderforest: a "Tile proxy" checkbox under Settings → Mappery routes tiles through `GET /wp-json/mappery/v1/tiles/{z}/{x}/{y}` on your own site instead of calling Thunderforest directly from the browser, so your API key never reaches visitors. The route is protected by a same-site Referer/Origin check and a per-visitor rate limit rather than a token, so it keeps working under page caching. Off by default; direct tile URLs (key visible client-side, as before) remain the default when unchecked.

= 0.6.0 =
* Upgraded the bundled MapLibre GL JS from v5 to v6. The library now ships as ES modules only (no more UMD/global build), so map.js loads as a module and imports it directly instead of relying on a `maplibregl` global.
* Note: some hosts don't serve `.mjs` files with the `application/javascript` MIME type by default, which breaks the module import. On Hostinger, fix it by adding to `.htaccess`:
  <IfModule mod_mime.c>
      AddType application/javascript .mjs
  </IfModule>

= 0.5.0 =
* Added a mobile bottom sheet: on phone-width screens, tapping a pin or small cluster now opens a slide-up sheet from the bottom of the screen (with Prev/Next stepping, same as desktop) instead of a map popup. Body scroll is locked while it's open.
* On phone-width screens, the zoom and fullscreen buttons are now hidden (pinch-to-zoom replaces them); the home button remains.
* Fixed pinch-to-zoom not working on touch devices: disabling pinch-to-rotate via touchZoomRotate.disableRotation() was also breaking pinch-to-zoom in this MapLibre version, despite matching the library's own documented example. Pinch-to-rotate is now left enabled as a trade-off for reliable pinch-to-zoom.

= 0.4.1 =
* Fixed the map failing to load entirely on sites running Cloudflare's Rocket Loader: it was executing scripts out of order, so map.js sometimes ran before maplibre-gl.js had defined the library it depends on. Both scripts are now excluded from Rocket Loader.
* Removed a second, related script-ordering dependency: map configuration (tile URLs, attribution, glyphs) is now passed via a data-config attribute on the map's own element instead of a separately-injected inline script.

= 0.4.0 =
* Map popups now step through multiple posts at (or very near) the same location with Prev/Next controls, ordered newest-first.
* Small clusters open directly as a steppable popup instead of requiring a zoom-in click first (threshold configurable in map.js).
* Added a home button to the map controls that returns to the shortcode's configured starting view.
* Fixed popup and zoom/fullscreen controls rendering off-canvas on some caching setups (map.css/map.js are now excluded from CSS/JS combine and minify where needed, and versioned by file-modified-time so edits are never served stale).
* Fixed map.css failing to load on some requests by enqueueing it during `wp_enqueue_scripts` instead of from within the shortcode callback.
* Fixed popup close button and Prev/Next button styling (invisible text, misaligned close icon) caused by inherited theme button styles.

= 0.3.0 =
* Multiple locations per post.
* Maps admin UI (custom post type): scope by all posts, category or single post, with view defaults and shortcode.
* Shortcode filters: `id`, `category`, `post` (including `post="current"`), auto-zoom to markers on filtered maps.
* REST `markers` endpoint accepts `category` and `post` filters.
* Setting to opt in to data removal on uninstall (data is kept by default).

= 0.2.0 =
* Map display: `[mappery_map]` shortcode, clustered pins, popups with featured image and excerpt.

= 0.1.0 =
* Geocoding metabox, OpenCage integration, custom marker table, settings page.
