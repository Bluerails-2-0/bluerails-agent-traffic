## What

Hotels running our WordPress plugin can be connected to Google Search Console without anyone signing in to their website. When Bluerails switches it on for a site, the plugin prints the one short code Google gave us in the site's page header, where Google looks for it. Hotels and their guests see nothing change.

1. Release 1.9.0 of the plugin with a new module, `includes/class-bluerails-search-console-verification.php`: in the background it asks Discovery (`GET /api/search-console-verification?site=<home address>`, with the site's key and the plugin version) whether this site is on, caches the answer like the OpenAI Ads module does, and prints exactly one `<meta name="google-site-verification" content="…" />` in `wp_head` on front-end pages.
2. When what it prints changes (on, off, or a new code), it asks WP Rocket, LiteSpeed Cache, W3 Total Cache, SiteGround Optimizer and WP Super Cache, when installed, to rebuild the cached homepage. Nothing is purged when nothing changed.
3. Unit tests (`tests/test-search-console-verification.php`, 102 checks), and CI now runs every `tests/*.php` on PHP 7.4, not only the boot test.
4. A real-WordPress proof on PHP 7.4 and 8.3 with WP Super Cache and Yoast SEO: `REVIEW-BLUE-2815-wordpress-proof.md`, harness in `tests/wp-docker/` (neither is in the release zip).

## Why

Today, connecting a hotel's Search Console needs a live sign-in to its website, and those sign-ins expire. On 7 Dec two of the three hotels we tried could not be connected for that reason, so Google's AI clicks and views stay invisible for them.

Live problem: 2 customer hotel sites (named in BLUE-2815; this repo is public) failed to connect to Search Console on 2026-12-07 because their WordPress sign-in had expired, source: connection attempts in Chrome, 2026-12-07, wiki inputs/07-search-console-ai-data-facts-2026-12-07.md lines 48 and 70

Founder asked: "in theory what is stopping us from doing this for all our partner hotels?"

- The plugin already runs on the hotels' sites with a key Bluerails issued, so once a site runs 1.9.0, a code Bluerails stores for it reaches Google with no hotel step. This PR is the plugin half of BLUE-2815; the Discovery endpoint, table and staff-only page are built separately in visibility-web and must reach prod before 1.9.0 is tagged.
- Reaching 1.9.0 is the open part: sites with WordPress auto-updates on take it unattended, the others stay on 1.8.0 until someone signs in once to update. Which sites auto-update is not known today; it becomes visible when the endpoint records the plugin version this release sends.

## How

- **Same shape as the OpenAI Ads module**: config fetched by WP-cron, never while a visitor waits; transient for one hour plus the last good copy in an option; `https` only (http only with `WP_DEBUG`), no redirects, 4 KB cap, 5 s timeout; a code fetched more than 7 days ago prints nothing.
- **Only Bluerails' own answers switch the tag off** (security review F1, F2): a 200 whose body is a JSON object (parsed strictly, so a bad code is off), a 400 or a 401. Everything else keeps the last good code and retries in 5 minutes: network errors, a 200 that is not a JSON object (a proxy's HTML page, a body cut at the cap), 403 (a WAF rule), 404 (a deploy without the route), 3xx, 429, 5xx. Unlike the Ads module, dropping the tag is the costly direction here: one bad deploy or WAF rule would otherwise switch every hotel off within an hour. Changing the key or endpoint clears the cache (and purges if a tag was printed). Deactivation clears the scheduled refresh.
- **Strict code check**: only a string matching `\A[A-Za-z0-9_-]{20,100}\z`, with `enabled` exactly `true`, the same rule as the endpoint and its database check. `\z`, not `$`: PHP's `$` lets a trailing newline through. The code is checked again when printed and escaped with `esc_attr`. Nothing else is printed (the reviewers' optional HTML comment was declined in the ticket review).
- **Cache purge signatures read from each plugin's own source** (table in README "Search Console verification"): WP Rocket `rocket_clean_home()` (GitHub `develop`, not a release build), LiteSpeed Cache 7.9.4 `do_action( 'litespeed_purge_url', $url )`, W3 Total Cache 2.11.1 `w3tc_flush_url( $url )`, SiteGround Optimizer 7.8.6 `sg_cachepress_purge_cache( $url )` (for the home address it empties the whole SiteGround cache once), WP Super Cache 3.1.5 `wpsc_delete_url_cache( $url )`. The URL is `trailingslashit( get_option( 'home' ) )`, because WP Super Cache strips exactly that prefix; `home_url()` without the slash would purge nothing. Each call is guarded and wrapped so a failing cache plugin cannot stop the others or the refresh.
- **Cost on an ordinary page view**: one primary-key `SELECT` of the module's transient per render that reaches WordPress (measured with `SAVEQUERIES`: 29 queries with the plugin active, 27 deactivated, the other being the OpenAI Ads module's existing read). No network request on any page view; a page-cache hit runs no PHP.
- **Pre-existing test fixed in passing**: `tests/test-bot-signature-ordering.php` fataled on PHP 7.4 (reflection on a private method needs `setAccessible` before 8.1); nobody saw it because CI ran only the boot test.
- **Deliberately not done**: no purge for CDNs or other cache plugins (the rollout ticket retries Verify the next day); no settings-screen status; no fix to the Ads module's `$`-anchored Pixel ID regex (same trailing-newline quirk, harmless there because the server validates the ID; noted only).

**Release gate (security review F3).** Do not tag 1.9.0 until the Favorite walk: 1.9.0 zip installed on favorite-mainz.de, staff page code switched on, our tag printed alongside the agency's (byte-identical), and Google's Verify passing under productops@ with the tag coming only from the plugin (BLUE-2816 step 3-5). Also in README "Cutting a release".

**Review.** Independent security review: `REVIEW-BLUE-2815.md` (security-auditor, Verdict FIX-FIRST), with the author response appended. F1 and F2 were fixed in this PR. F3 became the release gate above. F8 and F9 were accepted, F4 disputed with the ticket review's ADD-10, and F5, F6, F7 and F10 declined.

Walk: none — no user flow changes: the hotel sees no screen and nothing visible on its site; the change is a background fetch plus one invisible meta tag. In place of a walk, the release zip built by the README's steps was installed on real WordPress 7.1.5 (PHP 7.4.33 and 8.3.37) with WP Super Cache on and Yoast SEO printing its own Google code, against a local mock of the Discovery endpoint, and every case was checked from the homepage source a signed-out visitor gets: `REVIEW-BLUE-2815-wordpress-proof.md`. After the review fixes, the full suite was re-run on PHP 7.4 with the fixed zip, including 403, 404, a non-JSON 200 and a JSON body cut short. The real end state is the gated Favorite walk above.

**Release is a founder step, after the endpoint is in prod.** Sites with WordPress auto-updates on take 1.9.0 unattended once it is tagged.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
