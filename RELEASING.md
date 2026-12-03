# Releasing Mappery

Mappery is distributed in two places:

1. **GitHub Releases**: a zip built by `bin/package.sh` and attached to a tag.
2. **WordPress.org plugin directory**: via the plugin's SVN repository, once the plugin has been accepted there.

The first part of this file covers the one-time steps to go public. The second covers what to do for every release after that.

---

## Part 1: First public release (one time)

### 1. Make the GitHub repository public

- [ ] Check that no secrets are in the git history. (Checked for 0.7.1: `.env` was never committed and no API keys appear in the history.)
- [ ] Note that once the repository is public, everyone can see the commit author names and email addresses. If anyone would rather not show theirs, they can switch to a GitHub `noreply` address for future commits. Hiding past emails means rewriting history, which is best done before going public, or not at all.
- [ ] On GitHub, add a repository description, website (`https://mappery.org`) and topics (`wordpress-plugin`, `maplibre`, `geocoding`, `openstreetmap`).
- [ ] Settings → General → Danger Zone → **Change visibility → Public**.
- [ ] Protect `main` (require pull requests) and turn on Issues.

### 2. Publish v0.7.1 on GitHub

Follow [Part 2](#part-2-every-release) using the version that is already set (0.7.1). The README's installation instructions link to `releases/latest`, so they only work once this release exists.

### 3. Submit to WordPress.org

Before submitting:

- [ ] **Bundle the cluster-label font.** At the moment it loads from `demotiles.maplibre.org`. Bundling it isn't strictly required, because the external call is disclosed in `readme.txt`, but reviewers often question font requests to a demo server. Bundling also removes a runtime dependency we don't control.
- [ ] **Check the Thunderforest terms** for use in a distributed plugin where each site supplies its own key.
- [ ] **Set `Contributors:`** in `readme.txt` to real WordPress.org usernames. At the moment it says `mappery`, which only works if an account with that name exists and belongs to us.
- [ ] **Run [Plugin Check](https://wordpress.org/plugins/plugin-check/)** on the packaged zip on a clean site, and fix every error and the important warnings: escaping, sanitization, nonces, and anything about `$_POST` access.
- [ ] Check the slug: the "Text Domain: mappery" header means we want the `mappery` slug. Search wordpress.org/plugins to make sure it isn't taken.
- [ ] Prepare the directory images (they go in SVN `assets/`, not in the zip):
  - `banner-772x250.png` and `banner-1544x500.png`
  - `icon-128x128.png` and `icon-256x256.png`
  - `screenshot-1.png` … with a matching `== Screenshots ==` section in `readme.txt`

Submitting:

1. Log in at wordpress.org with the account that will own the plugin, then upload the zip at <https://wordpress.org/plugins/developers/add/>.
2. Wait for the review. It usually takes a few weeks, and reviewers reply by email. Fix whatever they ask for, bump the version, and reply with a new zip.
3. Once the plugin is approved, you get SVN access at `https://plugins.svn.wordpress.org/mappery/`. Do the first SVN deploy using the SVN steps in Part 2.
4. Add any other maintainers under the plugin's **Advanced** tab.

---

## Part 2: Every release

### 1. Choose the version

Use semantic versioning: patch (`0.7.2`) for fixes, minor (`0.8.0`) for features, major (`1.0.0`) once the plugin is stable on WordPress.org.

### 2. Bump the version in all three places

| File | Line |
| -- | -- |
| `mappery/mappery.php` | `* Version: X.Y.Z` (header) |
| `mappery/mappery.php` | `define( 'MAPPERY_VERSION', 'X.Y.Z' );` |
| `mappery/readme.txt` | `Stable tag: X.Y.Z` |

`bin/package.sh` reads the version from the header. `MAPPERY_VERSION` sets asset cache-busting and triggers the database migration (`Mappery_DB::maybe_upgrade()`). WordPress.org reads `Stable tag`. Any mismatch between the three breaks something, so check them:

```sh
grep -nE "Version:|MAPPERY_VERSION'|Stable tag:" mappery/mappery.php mappery/readme.txt
```

Also:

- [ ] If you tested against a newer WordPress release, update `Tested up to:` in `readme.txt`.
- [ ] If you re-vendored MapLibre, bump the `?ver=` on the import in `assets/js/map.js`.

### 3. Update the changelog

Add a `= X.Y.Z =` entry at the top of `== Changelog ==` in `mappery/readme.txt`, written for site owners rather than developers. For user-facing changes, also update the README.

### 4. Test

```sh
./bin/setup.sh              # local stack, check /map/ and the post editor
./bin/package.sh            # builds dist/mappery-X.Y.Z.zip
```

- [ ] Install the zip on a clean WordPress site, as a fresh install and as an upgrade from the previous version (so the database migration runs).
- [ ] On the map: pins and clusters, popup Prev/Next, the mobile bottom sheet, and the tile proxy on and off.
- [ ] Geocode search in the post editor.
- [ ] Run Plugin Check on the zip (once the plugin is on WordPress.org).

### 5. Commit, tag, and create the GitHub release

```sh
git checkout -b release/X.Y.Z
git commit -am "Release X.Y.Z"
# open a pull request, merge it into main, then:
git checkout main && git pull
git tag -a vX.Y.Z -m "Mappery X.Y.Z"
git push origin vX.Y.Z
gh release create vX.Y.Z dist/mappery-X.Y.Z.zip \
  --title "Mappery X.Y.Z" --notes "<paste the changelog entry>"
```

Rebuild the zip from the tagged commit if anything changed after step 4.

### 6. Deploy to WordPress.org (once accepted)

```sh
svn checkout https://plugins.svn.wordpress.org/mappery mappery-svn
cd mappery-svn

# Replace trunk with the contents of the zip
rm -rf trunk/*
unzip -q ../dist/mappery-X.Y.Z.zip -d /tmp/mappery-X.Y.Z
cp -R /tmp/mappery-X.Y.Z/mappery/. trunk/

svn add --force trunk
svn status | awk '/^!/ {print $2}' | xargs -r svn rm   # removed files

# Tag it
svn cp trunk tags/X.Y.Z

svn commit -m "Release X.Y.Z" --username <wporg-user>
```

- `Stable tag` in `trunk/readme.txt` must name a folder that exists under `tags/`. WordPress.org serves the version from that folder.
- Banners, icons and screenshots go in the top-level `assets/` folder. Changing them doesn't need a release.
- To change only the readme (for example, a new `Tested up to`), edit `trunk/readme.txt` and `tags/X.Y.Z/readme.txt`, then commit.
- Sites can take up to a few hours to be offered the update.

Optional: later, the [10up WordPress.org deploy action](https://github.com/10up/action-wordpress-plugin-deploy) can run step 6 automatically on each GitHub release.

### 7. After the release

- [ ] Update mappery.org itself and check that the live map works.
- [ ] Keep an eye on GitHub issues and the WordPress.org support forum for the first few days.
