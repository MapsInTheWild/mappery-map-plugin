# FAQ: The map isn't showing correctly / at all

If the map controls or popups look unstyled, misplaced, or the map doesn't appear at all, the most common cause by far is a caching or "page speed" optimization plugin interfering with how the map's files load. This isn't unique to Mappery — it affects most interactive JavaScript map/widget plugins — but here's what to check.

### Quick fix checklist

Most caching/optimization plugins (LiteSpeed Cache, WP Rocket, Autoptimize, W3 Total Cache, and similar) offer settings to exclude specific files from their optimizations. Look for these, usually under a "CSS/JS Settings" or "File Optimization" section, and add the following two files:

```
map.js
map.css
```

Specifically, look for and adjust:

- **"Combine CSS/JS" or "Combine Files"** — exclude `map.js` and `map.css`. Combining merges many files into one; if that merge happens before the browser sees Mappery's own CSS classes (which only get added to the page dynamically, by JavaScript, once the map has loaded), the plugin may decide those styles are "unused" and strip them.
- **"Remove Unused CSS" / "Critical CSS"** — exclude `map.css` for the same reason as above.
- **"Delay JavaScript Execution" / "Defer until interaction"** — exclude `map.js`. The map should load with the rest of the page, not wait for a click or scroll.
- **Cloudflare's Rocket Loader** (if your host uses Cloudflare) — this can execute scripts in a different order than they appear on the page. Mappery already asks Rocket Loader to leave its own scripts alone, but if you're still seeing a blank map, double-check under Cloudflare's **Speed → Optimization** settings that Rocket Loader hasn't been re-enabled site-wide in a way that overrides this.
- **"Remove Query Strings"** — turn this **off**, or exclude Mappery's files. Mappery adds a version number to the end of its file URLs (like `map.js?ver=12345`) specifically so browsers and caches know when a file has changed. Stripping that off means every version of the file looks identical to any cache, which can cause visitors to keep seeing an old copy indefinitely.

### After changing any setting

Optimization plugins usually keep their own separate cache on top of your settings. After adjusting anything above:

1. Save the setting
2. Purge **all** layers of cache your plugin offers — page cache, CSS/JS cache, and object cache are often separate purge actions, not one single button
3. If your site sits behind a CDN (Cloudflare or similar), purge that separately too — plugin-side purges don't always reach it automatically
4. Test in a private/incognito browser window, which sidesteps your own browser's cache as well

### Still stuck?

Open your browser's developer tools (F12 or right-click → Inspect), go to the **Console** tab, and reload the page. Any red error text there is the fastest way to pin down what's actually happening — feel free to include a screenshot of it if you open a support thread.
