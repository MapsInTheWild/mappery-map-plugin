# Mappery

A WordPress plugin that lets editors attach locations to posts and shows them as clustered pins on interactive maps.

Built for [mappery.org](https://mappery.org) — a daily blog of maps found in the wild, with over 1,400 geotagged posts — and released for any WordPress site that wants to put its posts on a map.

## Features

- **Geocoding in the post editor.** A Locations box lets editors search a place name (via [OpenCage](https://opencagedata.com/)) and pick from candidates, or type coordinates by hand. A post can have several locations.
- **Where each location came from.** Every location records how it was obtained (`manual`, `opencage`, `import`) and OpenCage's 1–10 confidence score, so low-confidence matches can be found and reviewed later.
- **As many maps as you need.** Create maps in the admin that show all geotagged posts, one category (with its sub-categories) or a single post, then embed them with a shortcode.
- **Clustered pins and popups.** Built on [MapLibre GL JS](https://maplibre.org/) v6, which ships inside the plugin (no CDN). Clicking a pin shows the post's featured image, excerpt and link. When several posts share a spot, Prev/Next buttons step through them.
- **Works on phones.** On small screens, posts open in a bottom sheet instead of a popup, and pinch-to-zoom works.
- **Your API keys stay private.** OpenCage is only called from the server. An optional tile proxy also serves Thunderforest tiles through your own site, so visitors never see that key either.
- **Plays well with caching.** The plugin works behind page caches and Cloudflare (Rocket Loader included).

## Requirements

- WordPress 6.2+ (tested up to 7.1.5)
- PHP 7.4+
- An [OpenCage](https://opencagedata.com/) API key for place-name search (optional: coordinates can always be entered by hand)
- A [Thunderforest](https://www.thunderforest.com/) API key for map tiles (recommended for production; without one the map uses openstreetmap.org tiles, which are fine for testing but not for busy sites)

## Installation

1. Download `mappery-<version>.zip` from the [latest release](https://github.com/MapsInTheWild/mappery-map-plugin/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the zip and activate it.
3. Enter your API keys under **Settings → Mappery**.
4. Edit a post and add a location in the **Locations** box.
5. Create a map under **Maps** and paste its shortcode into a page.

Upgrading: upload the new zip over the old one. Database changes are applied automatically.

## Usage

### Shortcode

| Shortcode | Shows |
| -- | -- |
| `[mappery_map id="42"]` | A map configured under **Maps** in the admin |
| `[mappery_map]` | All geotagged posts |
| `[mappery_map category="street-art"]` | Posts in a category (slug or ID), including sub-categories |
| `[mappery_map post="123"]` | The locations of one post |
| `[mappery_map post="current"]` | The locations of the post being viewed (for use in post content or templates) |

Display attributes, all optional: `height`, `lat`, `lng`, `zoom`. Maps filtered by category or post zoom to fit their markers unless you give a view.

### REST API

| Endpoint | Access | Description |
| -- | -- | -- |
| `GET /wp-json/mappery/v1/markers` | Public | Published geotagged posts as GeoJSON. Optional filters: `category` (ID or slug), `post` |
| `GET /wp-json/mappery/v1/geocode` | Editors (`edit_posts`) | Server-side OpenCage lookup used by the Locations box |
| `GET /wp-json/mappery/v1/tiles/{z}/{x}/{y}` | Same-site only | Thunderforest tile proxy, active only when **Tile proxy** is enabled |

### Settings (Settings → Mappery)

- **OpenCage API key**: used only on the server.
- **Thunderforest API key**: without the tile proxy, this key appears in tile URLs in visitors' browsers, so restrict it to your domain in the Thunderforest dashboard.
- **Tile proxy**: serves tiles through your site so the Thunderforest key stays on the server. The route only answers requests that come from your own site's pages and limits how many requests each visitor can make. Off by default.
- **Remove all data on uninstall**: off by default. When it is off, uninstalling the plugin keeps your locations.

### Filters

- `mappery_post_types`: the post types that get the Locations box. Defaults to `array( 'post' )`.

  ```php
  add_filter( 'mappery_post_types', fn( $types ) => array_merge( $types, array( 'page' ) ) );
  ```

## Data storage

Locations are stored in a dedicated `{prefix}mappery_marker` table rather than in post meta:

| Column | Description |
| -- | -- |
| `id` | Primary key |
| `post_id` | The WordPress post |
| `place_name` | Human-readable label, e.g. "Paris, France" |
| `latitude`, `longitude` | Decimal coordinates |
| `geocode_source` | `manual`, `opencage` or `import` |
| `geocode_confidence` | OpenCage's 1–10 rating (empty for manual entries) |
| `created_at`, `updated_at` | Timestamps |

## Troubleshooting

- **The map is blank, or its controls look broken.** A caching or page-speed plugin is usually the cause. See the [caching FAQ](caching-faq.md).
- **The map doesn't load and the browser console shows a MIME type error for a `.mjs` file.** MapLibre v6 is loaded as ES modules, and some hosts don't serve `.mjs` files as JavaScript. On Apache-based hosts, add this to `.htaccess`:
  ```apache
  <IfModule mod_mime.c>
      AddType application/javascript .mjs
  </IfModule>
  ```

## External services

Mappery connects to these third-party services. Each one is governed by its own terms:

| Service | When it is used | Data sent |
| -- | -- | -- |
| [OpenCage](https://opencagedata.com/) ([terms](https://opencagedata.com/terms), [privacy](https://opencagedata.com/gdpr)) | When an editor searches a place name | The search text and your API key, sent from your server |
| [Thunderforest](https://www.thunderforest.com/) ([terms](https://www.thunderforest.com/terms/), [privacy](https://www.thunderforest.com/privacy/)) | Map tiles, when a key is set | Tile coordinates and your key, sent from the visitor's browser, or from your server when the tile proxy is on |
| [OpenStreetMap tiles](https://operations.osmfoundation.org/policies/tiles/) ([privacy](https://osmfoundation.org/wiki/Privacy_Policy)) | Map tiles, when no Thunderforest key is set | Tile coordinates, sent from the visitor's browser |
| [MapLibre demo tiles](https://demotiles.maplibre.org/) | Font files for the numbers on clusters | Font file requests, sent from the visitor's browser |

## Development

A Docker Compose stack runs WordPress locally with the plugin mounted and sample posts already added:

```sh
cp .env.example .env   # optional: add API keys
./bin/setup.sh         # then open http://localhost:8080/map/
```

See [DEVELOPMENT.md](DEVELOPMENT.md) for details, and [RELEASING.md](RELEASING.md) for how releases are built and published.

## Contributing

Issues and pull requests are welcome. For anything larger than a small fix, please open an issue first to discuss it.

## License

[GPL-2.0-or-later](LICENSE). MapLibre GL JS, bundled in `mappery/assets/vendor/`, is distributed under its own [BSD-3-Clause license](https://github.com/maplibre/maplibre-gl-js/blob/main/LICENSE.txt).
