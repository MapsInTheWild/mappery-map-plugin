=== Mappery ===
Contributors: mappery
Tags: map, geocoding, maplibre, openstreetmap, geolocation
Requires at least: 6.2
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Geocode posts with OpenCage and display them as clustered pins on interactive MapLibre maps.

== Description ==

Mappery lets editors attach one or more locations to posts and display them on interactive maps.

* **Geocoding workflow** — a Locations box on the post edit screen: search a place name (via the OpenCage API, server-side so your key is never exposed) or enter coordinates manually. Each location records how it was obtained (manual, OpenCage, import) and OpenCage's 1–10 confidence rating.
* **Multiple locations per post** and any number of maps.
* **Maps** — create maps in the admin showing all geotagged posts, posts in a category (including sub-categories), or a single post, then embed them with a shortcode.
* **Clustered pins** — powered by MapLibre GL JS (bundled). Clicking a pin shows the post's featured image, excerpt and a link. Map tiles from Thunderforest (Atlas style) with your API key, or plain OpenStreetMap tiles without one.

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

== Changelog ==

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
