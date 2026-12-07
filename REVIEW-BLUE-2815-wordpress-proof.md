# Evidence: BLUE-2815 plugin 1.9.0 on real WordPress (Search Console verification tag)

Implemented-By: implementer subagent (claude-opus-5-5)
Review-Status: NOT INDEPENDENT. This is the implementer's own evidence, recorded so a reviewer can rerun it. The independent reviews belong to the orchestrator.
Ticket review (PM + engineering, Verdict READY): bluerails402 branch `BLUE-0-google-ai-visitors-ticket-reviews`, `.claude/ticket-reviews/BLUE-2815.md`.

The question this answers: once the release zip is installed on a real WordPress with a page cache and an SEO plugin that already prints its own Google code, does the homepage a signed-out visitor (and Google) gets carry exactly what Bluerails' server says, and only that, in every case the ticket names?

## Result

Pre-review code (`1168dc6`): every check below passed on WordPress 7.1.5 on **PHP 7.4.33** (53 checks, 0 failing) and on **PHP 8.3.37** (53 checks, 0 failing). Post-review code (`727bdc9`), PHP 7.4.33: 82 checks, 0 failing; see the next section, which supersedes row 3's non-JSON case. The full output of each run is under "Runs" below.

| # | Check (from the brief) | What the homepage a signed-out visitor got | 7.4 | 8.3 |
|---|---|---|---|---|
| 1 | On: exactly one tag of ours; the SEO plugin's tag byte-identical | One `<meta name="google-site-verification" content="BluerailsTestCodeA_…" />` at line 7 of `<head>`. Yoast's `AgencyYoastCode_…` tag is unchanged. Diffed against the homepage cached before the plugin was installed, with only WP Super Cache's footer lines dropped, the single difference is our line | PASS | PASS |
| 2 | Switched off: our tag leaves the cached homepage with no manual purge | Right after the refresh, `index.html` had become `index.html.needs-rebuild` (the plugin's purge). The next two fetches had no tag of ours, a new cache stamp, and the second came from the cache | PASS | PASS |
| 3 | Garbage code, `"><script>`: nothing printed | For `"><script>alert(1)</script>` and `tooShort123` in a valid JSON answer: no tag of ours, no `alert(1)`, Yoast's tag the only verification tag. (Pre-review, an HTML 200 also removed the tag. Since F1 it keeps the last good code: see the next section) | PASS | PASS |
| 4 | 500 (post-review also: non-JSON 200, JSON cut short, 403, 404): last good code still printed | The cached homepage still printed code A with an unchanged stamp (no purge). A freshly rendered page also printed A. A retry was due 297 s later | PASS | PASS |
| 5 | 401: nothing printed | Tag gone and the homepage rebuilt. Also covered: replacing the key purges at once, and the wrong key gets 401 and prints nothing | PASS | PASS |
| 6 | No PHP warnings or notices | `debug.log` was empty after the whole run. A canary notice raised in a web request did reach it, so the log was recording | PASS | PASS |
| | Also checked | The request carried `site=<home_url('/')>`, `X-Bluerails-Plugin-Version: 1.9.0`, the Bearer key and `Accept: application/json` (mock log). Six page views with a fresh config made no request. No tag in `/feed/` or `/wp-json/`. The same code again caused no purge (same stamp, `index.html` untouched). Code A to B was purged and printed B. Deactivation removed the scheduled refresh | PASS | PASS |


## After the security review (F1, F2): re-run on PHP 7.4, commit `727bdc9`

The independent security review (`REVIEW-BLUE-2815.md`) found two ways an error could switch the tag off. The first was a 200 whose body is not JSON (F1): the pre-review runs below show it, `c3-notjson-after` with no tag of ours. The second was a 403 or 404 (F2). Both now keep the last good code. The zip was rebuilt from `727bdc9` (sha256 `3b3d1e37a6cdcbb2e8d1727c5f29d134c5b6a7d39e9d5210f52817c979383f0c`) and installed on a freshly built PHP 7.4 site, then the whole suite ran again: **82 checks, 0 failing**. After the run, one paragraph of `readme.txt` was re-wrapped (no words changed). `diff -rq` of that zip against the final branch, both unpacked, shows only `readme.txt` differs; every PHP and JS file is identical. Check 4 now covers five cases that are not answers from Bluerails, each starting from code A on the cached homepage:

| Mock answer | Cached homepage after the refresh | Purged? | Fresh render | Retry |
|---|---|---|---|---|
| 500 | code A | no (same stamp) | code A only | 297 s |
| 200 with an HTML body | code A | no (same stamp) | code A only | 297 s |
| 200 with JSON cut short | code A | no (same stamp) | code A only | 298 s |
| 403 HTML (firewall) | code A | no (same stamp) | code A only | 297 s |
| 404 HTML | code A | no (same stamp) | code A only | 297 s |

The two cases where Bluerails itself says no still remove the tag in this run. `{"enabled": false}` (check 2) and a 401 (checks 5, 5b) leave no tag of ours, and the homepage is rebuilt. Bad codes in a valid JSON object (`"><script>`, too short; check 3) print nothing. The first two runs below were made on the pre-review code; everything they show still holds except the `notjson` case, which this run supersedes.

## Cost on an ordinary page view

Measured on the PHP 8.3 site with `SAVEQUERIES` on and a throwaway must-use plugin that logged `$wpdb->queries` at `shutdown`, on renders that missed the page cache, with the module's config cached:

```
plugin active:      total=29  SELECT option_name, option_value FROM wp_options WHERE option_name IN ('_transient_bluerails_oai_ads_config','_transient_timeout_bluerails_oai_ads_config')
                              SELECT option_name, option_value FROM wp_options WHERE option_name IN ('_transient_bluerails_gsc_verification','_transient_timeout_bluerails_gsc_verification')
plugin deactivated: total=27
```

This module adds one primary-key `SELECT` per render that reaches WordPress, the same as the OpenAI Ads module already does. A page-cache hit runs no PHP, so it costs nothing. No network request is made on any page view (checked above). The measuring plugin and `SAVEQUERIES` were removed afterwards.

## Set-up

- **Zip:** built from this branch exactly as README "Cutting a release" does (same `rsync` excludes, then `zip -r`), after `php bin/boot-test.php` passed. `unzip -l` (the 129 `includes/plugin-update-checker/` entries left out of this listing):

```
  Length      Date    Time    Name
---------  ---------- -----   ----
        0  12-07-2026 19:07   bluerails-agent-traffic/
    17984  12-07-2026 18:56   bluerails-agent-traffic/LICENSE
        0  12-07-2026 19:05   bluerails-agent-traffic/includes/
     9898  12-07-2026 18:56   bluerails-agent-traffic/includes/class-bluerails-openai-ads-measurement.php
    18763  12-07-2026 18:56   bluerails-agent-traffic/includes/class-bluerails-bot-detector.php
     7599  12-07-2026 18:56   bluerails-agent-traffic/includes/class-bluerails-agent-door.php
    14104  12-07-2026 18:56   bluerails-agent-traffic/includes/class-bluerails-settings.php
    10418  12-07-2026 18:56   bluerails-agent-traffic/includes/class-bluerails-behavioral-beacon.php
     9590  12-07-2026 19:05   bluerails-agent-traffic/includes/class-bluerails-search-console-verification.php
     5393  12-07-2026 19:07   bluerails-agent-traffic/bluerails-agent-traffic.php
    32030  12-07-2026 19:08   bluerails-agent-traffic/readme.txt
        0  12-07-2026 18:56   bluerails-agent-traffic/assets/
        0  12-07-2026 18:56   bluerails-agent-traffic/assets/js/
     8136  12-07-2026 18:56   bluerails-agent-traffic/assets/js/bluerails-openai-ads-measurement.js
     8674  12-07-2026 18:56   bluerails-agent-traffic/assets/js/bluerails-behavioral-beacon.js
---------                     -------
   511243                     144 files
sha256 46cb2d8e6c7e459583de76dddffca46f9622e26781b1c222e406f960931f2bb3  bluerails-agent-traffic.zip (as installed on both sites)
```

  No `tests/`, `bin/`, `REVIEW-*` or `README.md` in it, so the mock server and this file never reach a hotel site.
  After the runs, two lines were added to `readme.txt` (the `DISABLE_WP_CRON` note). A zip built from the final commit was diffed against the installed one (`diff -rq` on both unpacked trees): `readme.txt` is the only file that differs, and every PHP and JS file is byte-identical.

- **WordPress:** official images `wordpress:php7.4-apache` (PHP 7.4.33, core updated in place to 7.1.5) and `wordpress:php8.3-apache` (PHP 8.3.37, WordPress 7.1.5), `mysql:8.0`, `wordpress:cli-php7.4` / `cli-php8.3`. `WP_DEBUG` and `WP_DEBUG_LOG` on, `WP_DEBUG_DISPLAY` off (so notices go to the log, never into cached HTML). Apache listens on the same port inside the container as outside, so WordPress's own WP-cron loopback request works unmodified.
- **Page cache:** WP Super Cache 3.1.5, switched on through its own settings form ("Caching On", Easy tab, posted with an admin login and the form's nonce): `cache_enabled=true super_cache_enabled=true rebuild_files=true WP_CACHE=true`.
- **Other owner's tag:** Yoast SEO 29.0 with its Google verification field set to `AgencyYoastCode_tUv0123456789wxyzABCDEF`. Yoast prints it on the homepage.
- **Bluerails server:** `tests/wp-docker/mock_server.py` in `python:3.12-alpine`, answering `/api/search-console-verification` per the contract in the brief (`200 {"enabled": false}`, `200 {"enabled": true, "code": …}`, 401 for any key but `bak_test_2815`), switchable to a bad code, a non-JSON body, 500 or 401, and logging every request the plugin made.
- **Plugin settings:** endpoint `http://bt2815-mock:8080/api/agent-traffic-ingest` (http allowed only because `WP_DEBUG` is on), key `bak_test_2815`, set with `wp option update` after installing the zip with `wp plugin install <zip> --activate`.

## How each check was made

- Every homepage fetch is `curl` with no cookies: what a signed-out visitor, and Google, gets. WP Super Cache serves it from its cache when it has it.
- **Cache stamp:** WP Super Cache's footer line `Cached page generated by WP-Super-Cache on <time>`. The same stamp means the page came from the cache; a new stamp means WordPress rendered it again. **Cache files:** the homepage's folder in `wp-content/cache/supercache/localhost/`. The plugin's purge turns `index.html` into `index.html.needs-rebuild` (WP Super Cache's rebuild mode).
- **Refresh:** the one shortcut is deleting the plugin's one-hour transient, standing in for the hour passing. Everything after it is the live path. Page views that miss the page cache (a fresh query string) reach `wp_head`, which schedules the refresh. WordPress 7.1.5 then spawns WP-cron at `shutdown` over its own loopback request, and that request fetches from the mock and purges. Each refresh counts as done only when the mock's log shows the new request; that is itself a check in the script, so no case can pass without a fetch. On a new site the first refresh waits up to about a minute: WP-cron runs one job batch at a time (lock `WP_CRON_LOCK_TIMEOUT`, 60 s), and the site's first batch calls WordPress.org, Yoast and GitHub. The warm-up step waits that out.
- **debug.log:** emptied at the start of each run and read at the end. A canary must-use plugin then raises one `E_USER_NOTICE` in a web request, which proves the log records notices from web requests, so an empty log means none happened. The canary is removed afterwards.

Reproduce (docker running, from the repo root):

```bash
# build the zip as README "Cutting a release" does, into $ZIPDIR, then:
bash tests/wp-docker/setup-site.sh 74 "$ZIPDIR/bluerails-agent-traffic.zip"
bash tests/wp-docker/scenarios.sh 74
bash tests/wp-docker/setup-site.sh 83 "$ZIPDIR/bluerails-agent-traffic.zip"
bash tests/wp-docker/scenarios.sh 83
# clean up: docker rm -f bt2815-wp74 bt2815-wp83 bt2815-db bt2815-mock; docker volume rm bt2815-wp74-html bt2815-wp83-html; docker network rm bt2815
```

## Runs

### PHP 7.4, after the security review (commit `727bdc9`)

End of `setup-site.sh 74`:

```
== bt2815-wp74 ready at http://localhost:8074
PHP 7.4.33
WordPress version: 7.1.5
name	status	version
akismet	inactive	5.0.1
bluerails-agent-traffic	active	1.9.0
hello	inactive	1.7.2
wp-super-cache	active	3.1.5
wordpress-seo	active	29.0
advanced-cache.php	dropin	
WP Super Cache: cache_enabled=true super_cache_enabled=true rebuild_files=true WP_CACHE=true
```

`scenarios.sh 74`:

```
######## WordPress 7.1.5 on PHP 7.4.33, plugin 1.9.0
== Warm-up: wait until WP-cron serves a refresh (Bluerails still says off)
  mock mode -> off
  refresh: mock got 1 request(s) after 27 cache-miss page view(s); last: {"at": "18:45:09", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "off", "status": 200}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
== Check 1: on -> exactly one tag of ours; Yoast's own tag byte-identical
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:11", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c1-first): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:14 --] cache files=[index.html ]
  homepage (c1-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:14 --] cache files=[index.html ]
  PASS: exactly one tag of ours, code A
  PASS: Yoast's tag byte-identical to before the plugin was installed
  PASS: served from the page cache (second fetch, stamp present)
  PASS: the request carried site=<home_url('/')> and the plugin version 1.9.0
  <head> lines around our tag:
    6-<meta name='robots' content='index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' />
    7:<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
    8-
  diff of the cached homepage before the plugin vs now (WP Super Cache footer lines dropped):
    6a7
    > <meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
  PASS: nothing else added to the page
== Page views never fetch: 3 cached + 3 cache-miss page views with a fresh config
  PASS: precondition: the config is cached (transient present)
  PASS: no request to Bluerails from page views
== Not printed in feeds or the REST API
  PASS: feed has no verification tag of ours
  PASS: REST API has no verification tag of ours
== Same code again -> no purge
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:17", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (same-code): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:14 --] cache files=[index.html ]
  PASS: cached homepage untouched (same stamp, index.html still there)
== Code A -> B -> purged, B printed
  mock mode -> on-b
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:20", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-b", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (ab-first): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:45:22 --] cache files=[index.html ]
  homepage (ab-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:45:22 --] cache files=[index.html ]
  PASS: only code B
  PASS: homepage was rebuilt (new stamp)
== Check 2: switched off -> tag gone from the cached homepage, no manual purge
  homepage (c2-cached-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:45:22 --] cache files=[index.html ]
  mock mode -> off
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:23", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "off", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c2-first-after): our tags=0 [] cache stamp=[2026-12-07 18:45:25 --] cache files=[index.html ]
  homepage (c2-second-after): our tags=0 [] cache stamp=[2026-12-07 18:45:25 --] cache files=[index.html ]
  PASS: no tag of ours
  PASS: homepage rebuilt by the purge (stamp changed from 2026-12-07 18:45:22 --)
  PASS: Yoast's tag still byte-identical
== Check 3: Bluerails answers with a malformed code -> nothing printed
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:26", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-xss-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:28 --] cache files=[index.html ]
  mock mode -> xss
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:29", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "xss", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-xss-after): our tags=0 [] cache stamp=[2026-12-07 18:45:31 --] cache files=[index.html ]
  PASS: xss: no tag of ours
  PASS: xss: no injected markup
  PASS: xss: Yoast's tag the only verification tag
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:32", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-short-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:34 --] cache files=[index.html ]
  mock mode -> short
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:34", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "short", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-short-after): our tags=0 [] cache stamp=[2026-12-07 18:45:37 --] cache files=[index.html ]
  PASS: short: no tag of ours
  PASS: short: no injected markup
  PASS: short: Yoast's tag the only verification tag
== Check 4: not an answer from Bluerails (500, non-JSON 200, JSON cut short, 403, 404) -> last good code still printed
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:37", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-500-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: 500: precondition, code A on the cached homepage
  mock mode -> 500
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:40", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "500", "status": 500}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-500-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: 500: cached homepage still prints code A
  PASS: 500: no purge (same stamp)
  PASS: 500: a freshly rendered page also prints code A, nothing else of ours
  PASS: 500: no error page text on the site
  retry scheduled in 297 s (transient timeout)
  PASS: 500: retry within five minutes
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:44", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-notjson-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: notjson: precondition, code A on the cached homepage
  mock mode -> notjson
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:48", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "notjson", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-notjson-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: notjson: cached homepage still prints code A
  PASS: notjson: no purge (same stamp)
  PASS: notjson: a freshly rendered page also prints code A, nothing else of ours
  PASS: notjson: no error page text on the site
  retry scheduled in 297 s (transient timeout)
  PASS: notjson: retry within five minutes
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:52", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-truncated-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: truncated: precondition, code A on the cached homepage
  mock mode -> truncated
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:55", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "truncated", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-truncated-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: truncated: cached homepage still prints code A
  PASS: truncated: no purge (same stamp)
  PASS: truncated: a freshly rendered page also prints code A, nothing else of ours
  PASS: truncated: no error page text on the site
  retry scheduled in 298 s (transient timeout)
  PASS: truncated: retry within five minutes
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:45:58", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-403-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: 403: precondition, code A on the cached homepage
  mock mode -> 403
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:46:01", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "403", "status": 403}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-403-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: 403: cached homepage still prints code A
  PASS: 403: no purge (same stamp)
  PASS: 403: a freshly rendered page also prints code A, nothing else of ours
  PASS: 403: no error page text on the site
  retry scheduled in 297 s (transient timeout)
  PASS: 403: retry within five minutes
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:46:04", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-404-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: 404: precondition, code A on the cached homepage
  mock mode -> 404
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:46:07", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "404", "status": 404}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-404-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:45:40 --] cache files=[index.html ]
  PASS: 404: cached homepage still prints code A
  PASS: 404: no purge (same stamp)
  PASS: 404: a freshly rendered page also prints code A, nothing else of ours
  PASS: 404: no error page text on the site
  retry scheduled in 297 s (transient timeout)
  PASS: 404: retry within five minutes
== Check 5: 401 -> nothing printed
  mock mode -> 401
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:46:10", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "401", "status": 401}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5-after): our tags=0 [] cache stamp=[2026-12-07 18:46:13 --] cache files=[index.html ]
  PASS: no tag of ours after a 401
  PASS: homepage rebuilt (stamp changed)
== Check 5b: the site's key revoked or replaced (mock refuses any other key)
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:46:13", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5b-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:46:15 --] cache files=[index.html ]
  homepage (c5b-before-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:46:15 --] cache files=[index.html ]
  PASS: precondition: the cached homepage carries the tag
  homepage (c5b-after-key-change): our tags=0 [] cache stamp=[2026-12-07 18:46:17 --] cache files=[]
  PASS: key change alone purged the cached homepage: the page served next has no tag
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:46:18", "site": "http://localhost:8074/", "authorization_ok": false, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 401}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5b-after-refresh): our tags=0 [] cache stamp=[2026-12-07 18:46:20 --] cache files=[index.html ]
  PASS: refresh with the wrong key got 401, nothing printed
== Deactivation clears the scheduled refresh
  scheduled before deactivation: 1, after: 0
  PASS: deactivation removed the scheduled refresh
== Mock request log (every fetch the plugin made in this run)
    18:45:09 off 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:11 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:17 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:20 on-b 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:23 off 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:26 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:29 xss 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:32 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:34 short 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:37 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:40 500 500 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:44 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:48 notjson 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:52 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:55 truncated 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:45:58 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:46:01 403 403 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:46:04 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:46:07 404 404 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:46:10 401 401 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:46:13 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:46:17 on-a 401 site=http://localhost:8074/ version=1.9.0 auth_ok=False ua=WordPress/7.1.5; http://localhost:8074
    18:46:18 on-a 401 site=http://localhost:8074/ version=1.9.0 auth_ok=False ua=WordPress/7.1.5; http://localhost:8074
== Check 6: debug.log (WP_DEBUG and WP_DEBUG_LOG on for the whole run)
  lines in debug.log: 0
    
  PASS: no line from our plugin
  PASS: no PHP warning, notice or deprecation at all
== Log canary: a notice raised in a web request does reach debug.log (so 0 lines above means none)
  canary lines found: 1 (canary removed, log emptied again)
  PASS: debug.log records notices from web requests
######## PHP 7.4: 0 failing check(s)
```

### Pre-review runs (commit `1168dc6`)

#### Homepage source excerpts (PHP 8.3 run): every `google-site-verification` line and the cache stamp

```
c1-cached.html
  7: <meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
  68: <meta name="google-site-verification" content="AgencyYoastCode_tUv0123456789wxyzABCDEF" />
  <!-- Cached page generated by WP-Super-Cache on 2026-12-07 18:30:13 -->
c2-second-after.html
  67: <meta name="google-site-verification" content="AgencyYoastCode_tUv0123456789wxyzABCDEF" />
  <!-- Cached page generated by WP-Super-Cache on 2026-12-07 18:30:28 -->
c3-xss-after.html
  67: <meta name="google-site-verification" content="AgencyYoastCode_tUv0123456789wxyzABCDEF" />
  <!-- Cached page generated by WP-Super-Cache on 2026-12-07 18:30:34 -->
c4-after-cached.html
  7: <meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
  68: <meta name="google-site-verification" content="AgencyYoastCode_tUv0123456789wxyzABCDEF" />
  <!-- Cached page generated by WP-Super-Cache on 2026-12-07 18:30:49 -->
c5-after.html
  67: <meta name="google-site-verification" content="AgencyYoastCode_tUv0123456789wxyzABCDEF" />
  <!-- Cached page generated by WP-Super-Cache on 2026-12-07 18:30:56 -->
```

#### PHP 7.4

End of `setup-site.sh 74`:

```
== bt2815-wp74 ready at http://localhost:8074
PHP 7.4.33
WordPress version: 7.1.5
name	status	version
akismet	inactive	5.0.1
bluerails-agent-traffic	active	1.9.0
hello	inactive	1.7.2
wp-super-cache	active	3.1.5
wordpress-seo	active	29.0
advanced-cache.php	dropin	
WP Super Cache: cache_enabled=true super_cache_enabled=true rebuild_files=true WP_CACHE=true
```

`scenarios.sh 74` (the `path` and `user_agent` fields of the mock log lines are dropped here; the user agent was `WordPress/7.1.5; http://localhost:8074` on every request, as the full log at the end of each run shows):

```
######## WordPress 7.1.5 on PHP 7.4.33, plugin 1.9.0
== Warm-up: wait until WP-cron serves a refresh (Bluerails still says off)
  mock mode -> off
  refresh: mock got 1 request(s) after 17 cache-miss page view(s); last: {"at": "18:27:05", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "off", "status": 200}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
== Check 1: on -> exactly one tag of ours; Yoast's own tag byte-identical
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:08", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c1-first): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:27:10 --] cache files=[index.html ]
  homepage (c1-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:27:10 --] cache files=[index.html ]
  PASS: exactly one tag of ours, code A
  PASS: Yoast's tag byte-identical to before the plugin was installed
  PASS: served from the page cache (second fetch, stamp present)
  PASS: the request carried site=<home_url('/')> and the plugin version 1.9.0
  <head> lines around our tag:
    6-<meta name='robots' content='index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' />
    7:<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
    8-
  diff of the cached homepage before the plugin vs now (WP Super Cache footer lines dropped):
    6a7
    > <meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
  PASS: nothing else added to the page
== Page views never fetch: 3 cached + 3 cache-miss page views with a fresh config
  PASS: precondition: the config is cached (transient present)
  PASS: no request to Bluerails from page views
== Not printed in feeds or the REST API
  PASS: feed has no verification tag of ours
  PASS: REST API has no verification tag of ours
== Same code again -> no purge
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:15", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (same-code): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:27:10 --] cache files=[index.html ]
  PASS: cached homepage untouched (same stamp, index.html still there)
== Code A -> B -> purged, B printed
  mock mode -> on-b
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:18", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-b", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (ab-first): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:27:20 --] cache files=[index.html ]
  homepage (ab-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:27:20 --] cache files=[index.html ]
  PASS: only code B
  PASS: homepage was rebuilt (new stamp)
== Check 2: switched off -> tag gone from the cached homepage, no manual purge
  homepage (c2-cached-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:27:20 --] cache files=[index.html ]
  mock mode -> off
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:21", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "off", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c2-first-after): our tags=0 [] cache stamp=[2026-12-07 18:27:23 --] cache files=[index.html ]
  homepage (c2-second-after): our tags=0 [] cache stamp=[2026-12-07 18:27:23 --] cache files=[index.html ]
  PASS: no tag of ours
  PASS: homepage rebuilt by the purge (stamp changed from 2026-12-07 18:27:20 --)
  PASS: Yoast's tag still byte-identical
== Check 3: malformed codes -> nothing printed
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:24", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-xss-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:27:26 --] cache files=[index.html ]
  mock mode -> xss
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:27", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "xss", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-xss-after): our tags=0 [] cache stamp=[2026-12-07 18:27:29 --] cache files=[index.html ]
  PASS: xss: no tag of ours
  PASS: xss: no injected markup
  PASS: xss: Yoast's tag the only verification tag
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:30", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-short-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:27:32 --] cache files=[index.html ]
  mock mode -> short
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:33", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "short", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-short-after): our tags=0 [] cache stamp=[2026-12-07 18:27:35 --] cache files=[index.html ]
  PASS: short: no tag of ours
  PASS: short: no injected markup
  PASS: short: Yoast's tag the only verification tag
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:27:36", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-notjson-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:27:38 --] cache files=[index.html ]
  mock mode -> notjson
  refresh: mock got 1 request(s) after 55 cache-miss page view(s); last: {"at": "18:28:39", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "notjson", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-notjson-after): our tags=0 [] cache stamp=[2026-12-07 18:28:41 --] cache files=[index.html ]
  PASS: notjson: no tag of ours
  PASS: notjson: no injected markup
  PASS: notjson: Yoast's tag the only verification tag
== Check 4: server error -> last good code still printed
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:28:42", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:28:45 --] cache files=[index.html ]
  mock mode -> 500
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:28:45", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "500", "status": 500}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:28:45 --] cache files=[index.html ]
  PASS: cached homepage still prints code A
  PASS: no purge on a kept config (same stamp)
  PASS: a freshly rendered page also prints code A
  retry scheduled in 297 s (transient timeout)
  PASS: retry within five minutes
== Check 5: 401 -> nothing printed
  mock mode -> 401
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:28:49", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "401", "status": 401}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5-after): our tags=0 [] cache stamp=[2026-12-07 18:28:51 --] cache files=[index.html ]
  PASS: no tag of ours after a 401
  PASS: homepage rebuilt (stamp changed)
== Check 5b: the site's key revoked or replaced (mock refuses any other key)
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:28:52", "site": "http://localhost:8074/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5b-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:28:55 --] cache files=[index.html ]
  homepage (c5b-before-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:28:55 --] cache files=[index.html ]
  PASS: precondition: the cached homepage carries the tag
  homepage (c5b-after-key-change): our tags=0 [] cache stamp=[2026-12-07 18:28:57 --] cache files=[index.html ]
  PASS: key change alone purged the cached homepage: the page served next has no tag
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:28:57", "site": "http://localhost:8074/", "authorization_ok": false, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 401}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5b-after-refresh): our tags=0 [] cache stamp=[2026-12-07 18:28:57 --] cache files=[index.html ]
  PASS: refresh with the wrong key got 401, nothing printed
== Deactivation clears the scheduled refresh
  scheduled before deactivation: 1, after: 0
  PASS: deactivation removed the scheduled refresh
== Mock request log (every fetch the plugin made in this run)
    18:27:05 off 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:08 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:15 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:18 on-b 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:21 off 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:24 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:27 xss 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:30 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:33 short 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:27:36 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:28:39 notjson 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:28:42 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:28:45 500 500 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:28:49 401 401 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:28:52 on-a 200 site=http://localhost:8074/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8074
    18:28:57 on-a 401 site=http://localhost:8074/ version=1.9.0 auth_ok=False ua=WordPress/7.1.5; http://localhost:8074
    18:28:57 on-a 401 site=http://localhost:8074/ version=1.9.0 auth_ok=False ua=WordPress/7.1.5; http://localhost:8074
== Check 6: debug.log (WP_DEBUG and WP_DEBUG_LOG on for the whole run)
  lines in debug.log: 0
    
  PASS: no line from our plugin
  PASS: no PHP warning, notice or deprecation at all
== Log canary: a notice raised in a web request does reach debug.log (so 0 lines above means none)
  canary lines found: 1 (canary removed, log emptied again)
  PASS: debug.log records notices from web requests
######## PHP 7.4: 0 failing check(s)
```

#### PHP 8.3

End of `setup-site.sh 83`:

```
== bt2815-wp83 ready at http://localhost:8083
PHP 8.3.37
WordPress version: 7.1.5
name	status	version
akismet	inactive	5.7.2
bluerails-agent-traffic	active	1.9.0
hello	inactive	1.7.2
wp-super-cache	active	3.1.5
wordpress-seo	active	29.0
advanced-cache.php	dropin	
WP Super Cache: cache_enabled=true super_cache_enabled=true rebuild_files=true WP_CACHE=true
```

`scenarios.sh 83` (the `path` and `user_agent` fields of the mock log lines are dropped here; the user agent was `WordPress/7.1.5; http://localhost:8083` on every request, as the full log at the end of each run shows):

```
######## WordPress 7.1.5 on PHP 8.3.37, plugin 1.9.0
== Warm-up: wait until WP-cron serves a refresh (Bluerails still says off)
  mock mode -> off
  refresh: mock got 1 request(s) after 37 cache-miss page view(s); last: {"at": "18:30:08", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "off", "status": 200}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
== Check 1: on -> exactly one tag of ours; Yoast's own tag byte-identical
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:11", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c1-first): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:13 --] cache files=[index.html ]
  homepage (c1-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:13 --] cache files=[index.html ]
  PASS: exactly one tag of ours, code A
  PASS: Yoast's tag byte-identical to before the plugin was installed
  PASS: served from the page cache (second fetch, stamp present)
  PASS: the request carried site=<home_url('/')> and the plugin version 1.9.0
  <head> lines around our tag:
    6-<meta name='robots' content='index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' />
    7:<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
    8-
  diff of the cached homepage before the plugin vs now (WP Super Cache footer lines dropped):
    6a7
    > <meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" />
  PASS: nothing else added to the page
== Page views never fetch: 3 cached + 3 cache-miss page views with a fresh config
  PASS: precondition: the config is cached (transient present)
  PASS: no request to Bluerails from page views
== Not printed in feeds or the REST API
  PASS: feed has no verification tag of ours
  PASS: REST API has no verification tag of ours
== Same code again -> no purge
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:19", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (same-code): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:13 --] cache files=[index.html ]
  PASS: cached homepage untouched (same stamp, index.html still there)
== Code A -> B -> purged, B printed
  mock mode -> on-b
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:22", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-b", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (ab-first): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:30:24 --] cache files=[index.html ]
  homepage (ab-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:30:24 --] cache files=[index.html ]
  PASS: only code B
  PASS: homepage was rebuilt (new stamp)
== Check 2: switched off -> tag gone from the cached homepage, no manual purge
  homepage (c2-cached-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeB-9876543210zyxwvuABC" /> ] cache stamp=[2026-12-07 18:30:24 --] cache files=[index.html ]
  mock mode -> off
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:26", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "off", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c2-first-after): our tags=0 [] cache stamp=[2026-12-07 18:30:28 --] cache files=[index.html ]
  homepage (c2-second-after): our tags=0 [] cache stamp=[2026-12-07 18:30:28 --] cache files=[index.html ]
  PASS: no tag of ours
  PASS: homepage rebuilt by the purge (stamp changed from 2026-12-07 18:30:24 --)
  PASS: Yoast's tag still byte-identical
== Check 3: malformed codes -> nothing printed
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:29", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-xss-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:31 --] cache files=[index.html ]
  mock mode -> xss
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:32", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "xss", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-xss-after): our tags=0 [] cache stamp=[2026-12-07 18:30:34 --] cache files=[index.html ]
  PASS: xss: no tag of ours
  PASS: xss: no injected markup
  PASS: xss: Yoast's tag the only verification tag
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:35", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-short-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:37 --] cache files=[index.html ]
  mock mode -> short
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:38", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "short", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-short-after): our tags=0 [] cache stamp=[2026-12-07 18:30:40 --] cache files=[index.html ]
  PASS: short: no tag of ours
  PASS: short: no injected markup
  PASS: short: Yoast's tag the only verification tag
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:41", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-notjson-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:43 --] cache files=[index.html ]
  mock mode -> notjson
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:44", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "notjson", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c3-notjson-after): our tags=0 [] cache stamp=[2026-12-07 18:30:46 --] cache files=[index.html ]
  PASS: notjson: no tag of ours
  PASS: notjson: no injected markup
  PASS: notjson: Yoast's tag the only verification tag
== Check 4: server error -> last good code still printed
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:47", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:49 --] cache files=[index.html ]
  mock mode -> 500
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:50", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "500", "status": 500}
  cache files right after the refresh: [index.html ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c4-after-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:49 --] cache files=[index.html ]
  PASS: cached homepage still prints code A
  PASS: no purge on a kept config (same stamp)
  PASS: a freshly rendered page also prints code A
  retry scheduled in 297 s (transient timeout)
  PASS: retry within five minutes
== Check 5: 401 -> nothing printed
  mock mode -> 401
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:54", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "401", "status": 401}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5-after): our tags=0 [] cache stamp=[2026-12-07 18:30:56 --] cache files=[index.html ]
  PASS: no tag of ours after a 401
  PASS: homepage rebuilt (stamp changed)
== Check 5b: the site's key revoked or replaced (mock refuses any other key)
  mock mode -> on-a
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:30:57", "site": "http://localhost:8083/", "authorization_ok": true, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 200}
  cache files right after the refresh: [index.html.needs-rebuild ]
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5b-before): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:59 --] cache files=[index.html ]
  homepage (c5b-before-cached): our tags=1 [<meta name="google-site-verification" content="BluerailsTestCodeA_0123456789abcdefXYZ" /> ] cache stamp=[2026-12-07 18:30:59 --] cache files=[index.html ]
  PASS: precondition: the cached homepage carries the tag
  homepage (c5b-after-key-change): our tags=0 [] cache stamp=[2026-12-07 18:31:01 --] cache files=[]
  PASS: key change alone purged the cached homepage: the page served next has no tag
  refresh: mock got 1 request(s) after 1 cache-miss page view(s); last: {"at": "18:31:02", "site": "http://localhost:8083/", "authorization_ok": false, "accept": "application/json", "plugin_version": "1.9.0", "mode": "on-a", "status": 401}
  cache files right after the refresh: []
  PASS: the refresh reached Bluerails (mock logged it)
  homepage (c5b-after-refresh): our tags=0 [] cache stamp=[2026-12-07 18:31:04 --] cache files=[index.html ]
  PASS: refresh with the wrong key got 401, nothing printed
== Deactivation clears the scheduled refresh
  scheduled before deactivation: 1, after: 0
  PASS: deactivation removed the scheduled refresh
== Mock request log (every fetch the plugin made in this run)
    18:30:08 off 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:11 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:19 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:22 on-b 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:26 off 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:29 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:32 xss 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:35 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:38 short 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:41 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:44 notjson 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:47 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:50 500 500 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:54 401 401 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:30:57 on-a 200 site=http://localhost:8083/ version=1.9.0 auth_ok=True ua=WordPress/7.1.5; http://localhost:8083
    18:31:01 on-a 401 site=http://localhost:8083/ version=1.9.0 auth_ok=False ua=WordPress/7.1.5; http://localhost:8083
    18:31:02 on-a 401 site=http://localhost:8083/ version=1.9.0 auth_ok=False ua=WordPress/7.1.5; http://localhost:8083
== Check 6: debug.log (WP_DEBUG and WP_DEBUG_LOG on for the whole run)
  lines in debug.log: 0
    
  PASS: no line from our plugin
  PASS: no PHP warning, notice or deprecation at all
== Log canary: a notice raised in a web request does reach debug.log (so 0 lines above means none)
  canary lines found: 1 (canary removed, log emptied again)
  PASS: debug.log records notices from web requests
######## PHP 8.3: 0 failing check(s)
```


## Unit tests and mutation check (on the post-review code, commit `727bdc9`)

- `php tests/test-search-console-verification.php`: 102 checks, 0 failures, on PHP 7.4.33 (`php:7.4-cli`, CI's version) and PHP 8.6.0. Every other `tests/test-*.php` and `php bin/boot-test.php` also pass on both. That includes `tests/test-bot-signature-ordering.php` after the 7.4 fix; it also fataled on 7.4 on `main`.
- F1 and F2 added 15 checks and replaced 3 old ones (90 - 3 + 15 = 102). On the pre-fix module (`git show 1168dc6:includes/...`), 11 of the 15 fail. These are all the cases where a 403, a 404 or a non-JSON 200 must keep the last good code without a purge. The other 4 ("a 200 JSON object with … is Bluerails speaking: stores off") pass on both versions, as they should. All 15 pass on the fix.
- 23 one-line mutations of the module, each run against the test file. Two of them put back the pre-review F1 and F2 behaviour:

| Mutation | Failing checks | First failing check |
|---|---|---|
| regex `\z` back to `$` | 1 | refuses: valid code plus a trailing newline |
| minimum length 20 to 19 | 1 | refuses: 19 characters |
| maximum length 100 to 101 | 1 | refuses: 101 characters |
| `enabled` compared loosely (`!=`) | 3 | refuses: enabled is the string "true" |
| purge always (change check removed) | 2 | on -> same code: no purge |
| purge never | 7 | off -> on: the homepage is purged once in each of the five page caches |
| print-once flag removed | 1 | on: a second wp_head in the same page prints nothing more |
| 401 keeps the last good code | 2 | a 401 stores off (transient and last good) |
| F2 undone: 403/404 switch off again | 4 | a 403 keeps the last good code and retries in five minutes |
| F1 undone: a non-JSON 200 stores off again | 7 | a 200 with an HTML page (not a JSON object) keeps the last good code and retries in five minutes |
| version header removed | 1 | refresh sends the bearer key, Accept JSON and the plugin version header |
| `site` parameter removed | 5 | config URL sits on the ingest host and carries the site address, URL-encoded |
| `site` not URL-encoded | 3 | config URL sits on the ingest host and carries the site address, URL-encoded |
| redirects allowed | 1 | refresh follows no redirect, reads at most 4 KB, waits at most 5 s, verifies TLS |
| feeds not skipped | 1 | not printed in feed requests |
| REST not skipped | 1 | not printed in REST requests |
| seven days to eight | 3 | a code fetched more than seven days ago reads as off |
| retry 300 s to 3600 s | 16 | a 403 keeps the last good code and retries in five minutes |
| fetch during the page view | 3 | first page view: nothing printed, one refresh scheduled, no request while the visitor waits |
| `try`/`catch` around each purge removed | fatal | uncaught exception from the throwing cache plugin |
| code not re-validated when printed | 1 | a malformed code already in the cache is never printed |
| key change never purges | 1 | changing the key or endpoint clears both caches and purges, since the tag stops printing |
| purge URL without the trailing slash | 6 | off -> on: the homepage is purged once in each of the five page caches |

23 of 23 caught

## Cache purge calls: what was confirmed and how

| Plugin | Call | Confirmed by |
|---|---|---|
| WP Super Cache 3.1.5 | `wpsc_delete_url_cache( trailingslashit( get_option( 'home' ) ) )` | source `wp-cache-phase2.php:1626`, and **run live here** (checks 2, 4 to 5b: `index.html.needs-rebuild` right after each change, a new stamp after, the same stamp when nothing changed) |
| WP Rocket | `rocket_clean_home()` | source only, `inc/functions/files.php:719` on wp-media/wp-rocket `develop` (GitHub, not a release build; WP Rocket is paid) |
| LiteSpeed Cache 7.9.4 | `do_action( 'litespeed_purge_url', $home )` if `has_action` | source only, `src/api.cls.php:113`, `src/purge.cls.php:1006` (path only), `:732` (WP-cron: header plus stored queue). Needs a LiteSpeed server to run |
| W3 Total Cache 2.11.1 | `w3tc_flush_url( $home )` | source only, `w3-total-cache-api.php:326` |
| SiteGround Optimizer 7.8.6 | `sg_cachepress_purge_cache( $home )` | source only, `helpers/helpers.php:17`, `core/Supercacher/Supercacher.php:214` (home address with child paths: the whole site's SiteGround cache). Needs SiteGround hosting to run |

Each call sits in its own `try`/`catch ( \Throwable )`. The unit test "one cache plugin throwing" shows the other four still run and the code is still stored.

## Not checked

- The real Discovery endpoint (built in parallel; not on any pushed branch when this ran). The mock follows the contract in the brief.
- A real Google "Verify" click with the real endpoint. That is the 1.9.0 release gate (security review F3; README "Cutting a release"): the Favorite walk, BLUE-2816 steps 3-5.
- WP Rocket, LiteSpeed, W3 Total Cache and SiteGround purges running live (source only, above); CDNs.
- WordPress older than 7.1.5. The 7.4 image ships 6.1.1 and was updated to 7.1.5 so both runs use the current release. WordPress 5.8 (the plugin's floor) was not run.
- Multilingual homepages (`/` redirecting to `/de/`) and multisite.
- Which page caches the hotels running the plugin actually use. Their sites were not fetched.
