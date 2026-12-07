# Review: BLUE-2815 plugin 1.9.0, Google Search Console verification tag
Implemented-By: implementer-subagent (claude-opus-5-5)
Independent-Reviewer: security-auditor-subagent (claude-sonnet-5-5)
Review-Status: INDEPENDENT

Reviewed: branch `BLUE-2815-search-console-verification-tag` at `6cb95b5` (diff `origin/main...HEAD`), the implementer's proof file `REVIEW-BLUE-2815-wordpress-proof.md` (read in full), the ticket review on `origin/BLUE-0-google-ai-visitors-ticket-reviews` (first 55 lines read, which holds the PM review, its claims table and acceptance test). Run by me this session: `php tests/test-search-console-verification.php` (0 failures) and `php bin/boot-test.php` (OK), both on PHP 8.6 CLI. I did not re-run the docker harness; every "real WordPress" statement below is the implementer's evidence, read, not reproduced.

## Lens Coverage

| Lens | Verdict | Why |
|---|---|---|
| Tech | APPLIES | New PHP module that prints into every hotel's public HTML, makes outbound calls with a secret key, and purges caches. |
| Product Manager | APPLIES | Decision to use a plugin-printed tag at all; the 1 h / 5 min / 7 day numbers; the rollout gate (endpoint must reach prod before 1.9.0 is tagged). |
| Product Designer | SKIP | No screen. The hotel sees nothing change; the staff page is a separate PR. |
| Persona | APPLIES | Two people meet this change without asking for it: the hotel's web agency (sees an unknown verification code in the head, may delete it) and the hotelier whose cached homepage either does or does not carry the tag. Covered in F4, F9 and the "agency" note under Decision. |

## Decision: does this solve the live problem, and does it win?

Problem on the live system: connecting a hotel's Search Console needs a live WordPress sign-in, which had expired at 2 of 3 hotels on 7 Dec. The ticket's live-problem line is sound for "login needed". Checked: the PM claims table in the ticket review (`inputs/07 line 70`) and the PR body.

Approaches a senior would weigh:

| Option | Verdict |
|---|---|
| A. Plugin prints the meta tag from a server switch (this PR) | Wins for the ~18 plugin sites: no hotel step, staff-controlled, offboarding is a server flip. Cost: it changes live HTML and depends on page caches. |
| B. Google's HTML-file method, the plugin serves `/google<token>.html` itself | Not weighed by the ticket beyond "some hosts serve special paths outside WordPress". Closest real alternative: it adds nothing to any page, so no page-cache purge, no SEO-plugin duplicate, no theme or `wp_head` variance, and nothing lingers on cached pages when switched off. The plugin already serves its own files from WordPress (the agent door, 1.8.0), so whether those paths reach WordPress on real hosts is already known from that release. Not checked by me. Recommend recording B as the fallback for hotels behind a CDN page cache that A cannot purge (README says CDNs are not purged). |
| C. DNS TXT (Domain property) | Needs the hotel or its registrar. Fits the "no technical work by hotels" rule only if Bluerails holds DNS. Not for this population. |
| D. Existing owner (usually the agency) adds the Bluerails account as delegated owner | Lowest surprise where an agency already owns Search Console (Favorite has an agency tag). Needs an agency email, so it does not meet the founder's "do it for all". Right as fallback, as the ticket review says. |

Conclusion: A is a defensible winner. Do not block on the decision. Two corrections of the design (not of the idea) are F1 and F2 below.

The real risk the ticket names, a wrong well-formed code making someone else's Google account an owner: the plugin cannot defend against it. It prints whatever the server says, as long as it matches `[A-Za-z0-9_-]{20,100}`. The defence is entirely server and staff side (staff-only page, audit rows, the key-to-site binding on the endpoint). Those are not in this diff, so I did not review them. One plugin-side thought: Google's meta tokens are 43 characters, so `{43}` would shrink the typo space, but it would break if Google ever changes the format. I do not recommend it; I list it so nobody wonders.

Blast radius to state plainly: one wrong code stored for one site is one hotel. A compromised or buggy Discovery server answering for all keys is every hotel running 1.9.0 within an hour, and an attacker-verified owner can use Search Console's Removals tool against the hotel. That is the reason the endpoint's key-to-site binding and the audit log are the real control, and why the walk in F3 must include the server.

## Threat table

| Threat | Verdict | Evidence |
|---|---|---|
| Markup injection from the server answer, cached option or transient | Safe | `printed_code()` re-validates with `\A[A-Za-z0-9_-]{20,100}\z` on every print (class file lines 177-185), after `parse_config` validated it once (89-102); output is `esc_attr` inside a fixed tag (204). `\z` not `$`: correct, PHP's `$` accepts a trailing newline. Types: `is_string` first; `enabled` must be `=== true` (91). A JSON number, array or object in `code` reads as off. Proof run checked `"><script>`, too short, HTML 200: none printed. Unit tests pass. |
| Filter or other plugin changing the output | Safe in practice | The only filter in the path is `attribute_escape` inside `esc_attr`. The value reaching it is already restricted to the safe set. |
| Another site's code printed | Low, see F6 and F7 | The cached config is not bound to the address it was fetched for. A staging clone of the database prints the live site's code until its first refresh. Harmless to ownership (public token, and Google checks the property's own address). |
| Key on the wire | Safe | HTTPS only unless `WP_DEBUG` (72-86), `sslverify => true`, `redirection => 0` (123-129): a redirect to another host cannot take the bearer key. Key is sent in a header, never in the URL, never logged (only the purge error line logs, and it logs a cache plugin's exception message). Same pattern as the Ads module. |
| `site` parameter | Safe on the plugin side | `rawurlencode( home_url('/') )`; a public value, no secret. The server must treat it as untrusted and never fetch it (README says it does not). Not checked, server not in diff. |
| SSRF through the endpoint option | Safe | The host comes from an option only a WordPress admin can set (`esc_url_raw`), the response is only parsed as JSON and reduced to a 20-100 character string, and an admin could already do worse. Not a path for a visitor. |
| A visitor makes the site call us (amplification) | Safe | An uncached view schedules one single event only when none is scheduled (168-169, WordPress also dedupes within 10 minutes), and the transient limits it to one per hour (5 minutes after a failure). No request is made inside a page view. Proof file checks 6 views with a fresh config made 0 requests. |
| Page view blocks on our server | Safe | Fetch runs from WP-cron only. WordPress spawns cron as a non-blocking loopback. Not tested: `ALTERNATE_WP_CRON` (runs cron inside a visitor's redirected request, up to the 5 s timeout). Same as the Ads module; rare. |
| Fatal on a hotel page | Safe on what I could see | `\Throwable` closures isolate each purge (241-247); every cache call is behind `function_exists` / `has_action`; no PHP 8-only syntax; proof: PHP 7.4.33 and 8.3.37, `debug.log` empty with a canary showing the log works. Boot test and unit test pass. |
| Hooks in admin, feeds, REST, AJAX, cron, previews | Safe | Early return at 191; proof checks `/feed/` and `/wp-json/`. `wp_head` does not fire on `wp-login.php` or embeds anyway. |
| Duplicate verification tags from an SEO plugin | Safe | Proof: Yoast 29.0's own tag is byte-identical and both are in the head. Google accepts any matching tag. |
| Cache purge calls | Mostly safe, see "Cache purge" below | |

## Findings

### F1. MEDIUM. A 200 answer that is not valid JSON removes the last good tag

- Where: class file lines 139-142 (`json_decode` null goes to `parse_config( null )`, which returns off, which is stored and purged); README table row "200 (parsed as above)".
- Evidence: the proof run shows it. Mode `notjson` after `on-a`: "homepage (c3-notjson-after): our tags=0" and the homepage was purged. The ticket's own acceptance line (PM review, acceptance test 4) says garbage or a 500 must leave "nothing printed except the last good tag", and the brief says a network error keeps the last good code. A 200 that is not JSON is a network problem, not a Bluerails decision. It happens when a hotel host's outbound proxy, a security plugin or a CDN challenge page answers 200 with HTML, and when the body is cut at 4096 bytes (`limit_response_size`) so the JSON is incomplete.
- Cost: the tag leaves the hotel's homepage and the cache is purged on a transient fault on the hotel's side. Google then starts its unpublished grace period for our ownership. Recovery is automatic only if the next answer is good; if the host's filter is persistent, the hotel loses ownership with no signal except our "3 days without a fetch" flag, which would not fire because the fetch did arrive.
- Smallest fix: in `refresh_config`, treat `json_decode` returning anything but an array with the key `enabled` present as a failure (same branch as 5xx: keep last good, retry in 5 minutes). Keep "valid JSON, enabled true, bad code means off" as is, since that is Bluerails speaking. Add a unit test and a docker scenario that start from `on-a` and expect the tag to stay. Change the README table row.

### F2. MEDIUM. 403 and 404 are treated as Bluerails refusing the site, but they are the codes a proxy or a bad deploy returns

- Where: line 144 `array( 400, 401, 403, 404 )`; README table. The server contract in the brief lists only 400 (bad site), 401 (bad key), 405 (non-GET) and 200. 403 and 404 are not in it.
- Evidence: Discovery sits behind CloudFront and a WAF (the repo orientation says so); a WAF rate or geo rule answers 403, and a deploy that is rolled back or not yet live answers 404 for the route. This copies the Ads module, where an inert answer is the safe one. Here the safe answer is the opposite: dropping a verification tag is the loss, keeping it for a day costs nothing (the code is public and not secret).
- Cost: one bad Discovery deploy, or a WAF rule, switches the tag off on every 1.9.0 site within an hour, purges every homepage, and starts Google's grace period for all hotels at once. This is the single largest "all sites at once" failure in the design. Release order (endpoint before tag) is stated in the PR body, but a later rollback is not covered.
- Smallest fix: only 400 and 401 (plus a 200 with `enabled:false`) switch off. 403, 404, 405, 429, 5xx, redirects and everything else keep the last good config and retry. The seven-day limit still ends a permanent failure. If the founder wants "404 means route gone, off", say so; I would not.

### F3. HIGH (release gate, not a code change). The flow has not been walked to its end state, and the walk used a stub where a real Google account was reachable

- Evidence: the PR body says `Walk: none` and offers the docker proof instead. That proof used `tests/wp-docker/mock_server.py` standing in for Discovery (the endpoint is not built; `git grep search-console-verification origin/main -- visibility-web` in bluerails402 returned nothing) on `localhost`. So three things are unproven: (1) that Google's own Verify button accepts the tag as this plugin prints it on a public site, with the real cache and CDN a host puts in front; (2) that the real endpoint and the plugin agree on the `site` string (see F6) and the key-to-site binding; (3) the end state the founder cares about, Google AI visits showing in the hotel's dashboard.
- Why it matters: the next step after merge is a tag that auto-updates onto paying hotels' public pages unattended.
- Smallest fix: before 1.9.0 is tagged, on sandbox with the real endpoint, install the release zip on one public WordPress site we control (not a hotel), set a real key, store a real Google-issued code through the staff page, and press Verify in Search Console with the real Google account. Record it in the PR. That is a Google account and a public test site, both reachable. The docker proof stays as the regression harness.
- Verdict consequence: with this open, the flow verdict cannot be SHIP.

### F4. MEDIUM. The tag prints on every front-end page, not only the homepage

- Where: `print_tag()` lines 187-205 have no front-page check. Google reads only the property's homepage (the ticket's own reading of Google answer 9008080: "must stay on the homepage").
- Cost: the stated core risk is "anything the plugin prints lands in a hotel's live HTML"; this triples the footprint for no gain. It also breaks the purge promise: only the homepage is purged (213-249), so when a site is switched off, every other cached page keeps the tag until its cache expires, and an agency auditing the site finds an unknown owner code on every page.
- Smallest fix: `if ( ! is_front_page() && ! is_home() ) return;` (a site whose posts page is its homepage is `is_home()`; a static front page is `is_front_page()`). Add one docker check that a normal page has no tag. Cost: none; `wp_head` runs after the main query is parsed, so both functions are valid at priority 1.

### F5. LOW. A clock set in the future makes the 7-day limit never fire

- Where: line 181 `( time() - $config['fetched_at'] ) > self::MAX_AGE`. If the host clock was ahead when `fetched_at` was stored and is later corrected, the difference is negative for as long as the skew was, so a config older than seven days still prints. The ticket asks for time to be considered (clock skew).
- Cost: low; it only delays "off". The staleness limit matters when we cannot reach the site, which is exactly when a wrong clock would be unnoticed.
- Smallest fix: treat `fetched_at > time() + 300` as stale: `$age = time() - $fetched_at; if ( $age > MAX_AGE || $age < -300 ) return '';`. Add a test.

### F6. LOW. The request uses `home_url( '/' )`, the purge uses `get_option( 'home' )`

- Where: line 117 vs line 214. `home_url()` is filtered by multilingual plugins (WPML, Polylang) and some multisite and CDN plugins, and the answer can differ between a front-end request and a cron request.
- Cost: on such a site cron might send `.../de/` and get 400 (bad site), which with F2 as written stores off; a site that fails only in cron looks healthy in the browser. The proof used a plain site.
- Smallest fix: send `trailingslashit( get_option( 'home' ) )`, which is unfiltered and the same value the purge already uses, and say so in the README contract so the server's comparison matches. Needs the server author to know the exact string: confirm in F3's walk.

### F7. LOW. Changing the API key or endpoint drops the tag until the next refresh

- Where: lines 59-66. `clear_cache()` deletes the transient and the last good option and purges; nothing schedules a refresh, and `current_config()` then returns null. The tag stays off until a front-end view reaches WordPress and cron runs.
- Cost: a hotel or an agent saving the settings page (even with the same key re-entered with a trailing space) causes a gap of unknown length, on a cached site possibly hours. Proof check 5b shows the purge but not the time to reappear.
- Smallest fix: after clearing, call `wp_schedule_single_event( time(), self::CRON_HOOK )` if none is scheduled. Do not keep the old code: it was fetched with the old key.

### F8. LOW. First fetch after the auto-update depends on an uncached front-end view and on cron running

- Where: the only scheduler is `current_config()` inside `wp_head` (168-169). README and readme.txt already say: a heavily cached site refreshes late, and with `DISABLE_WP_CRON` and no system cron nothing is ever fetched.
- Evidence: the README states it; the proof's warm-up needed 17 cache-miss page views before the first fetch on a quiet test site, and 55 views for one scenario.
- Cost: on a hotel behind full-page cache the connection could wait many hours or never (cron-less host). The founder's question "what stops us for all hotels" is partly answered by this: the number of 1.9.0 sites that never fetch is unknown until the server records the version, which the PR body acknowledges.
- Smallest fix: also schedule from `init` when running in admin or cron context (any request that is not cached), or store a version option on upgrade and schedule once. Do not add a recurring job without the same guards. For `DISABLE_WP_CRON` hosts, say in the staff page that "no fetch seen" is the signal, which the 3-day flag already is.

### F9. LOW. Time-based expiry does not purge the cached homepage

- Where: `printed_code()` returns '' after 7 days with no call to `purge_home()`; only `store()` and `clear_cache()` purge.
- Cost: on a cached site a tag that "should be gone after 7 days" stays in the cached HTML until the cache expires. This is the safe direction for ownership (the tag stays longer) and the unsafe one for the stated offboarding promise only when the server is unreachable, which is rare. Document it; no code change needed.

### F10. LOW. The agency and the "unknown code" in the head

- Persona lens. The ticket review declined an HTML comment naming Bluerails (LOW). I agree with declining it for public pages, but the cost remains: an agency that removes the tag loses nothing visible, the plugin prints it again at the next refresh, and Google ownership continues. Accept, as the ticket did. Put one sentence in readme.txt (plugin description shown on the site's admin page) saying the module prints a Google verification tag when Bluerails switches it on.

## Cache purge (specific questions)

- Signatures: `rocket_clean_home()` (home and its pages, not the site), `litespeed_purge_url` action with a URL, `w3tc_flush_url( $url )`, `wpsc_delete_url_cache( $url )`, `sg_cachepress_purge_cache( $url )`. They match the README's table, which cites plugin source line numbers. I did not open those plugin sources myself (not installed here), so "right signature" is the implementer's reading plus the Super Cache proof only: the real WP Super Cache run is the only one actually exercised. The other four are source-read, not run. WP Rocket was read from the GitHub `develop` branch, not a release.
- Guarded: each call is behind `function_exists` / `has_action` and wrapped in `\Throwable`. A fatal inside a cache plugin that is not an exception (an `exit`) cannot be caught; no evidence of that.
- Harm: SiteGround Optimizer's call empties the whole SiteGround cache once per change (README line 448). Acceptable: it happens only when the printed value changes (rare, staff-driven), the cache refills on demand, and the hotel keeps serving pages. Not acceptable if the code flaps. F1 and F2 (a bad answer flipping the tag on and off) are what could make it flap, so fixing them also bounds this harm. Also bounded: nothing purges when the value is unchanged, and page views never purge.
- Purge runs from cron or the settings save, never from a visitor request.

## The numbers

| Value | Plugin | Verdict | Reason |
|---|---|---|---|
| Refresh 1 h | transient 3600 | Right | An off switch reaches the site within about an hour plus the cache lifetime, a trivial request load (18 sites, one small JSON). Site Kit and Yoast, from my memory and not re-fetched this session (UNVERIFIED), store the token once and never poll; there is no standard to match. Polling is only there so offboarding works. Slower (6 h) would also work; do not go faster. One side effect: each refresh writes the option (autoload off), hourly per site, fine. |
| Retry 5 min | 300 | Right for a short fault; one to improve | A fixed 5 min against our own outage is 12 requests per hour per site; at hundreds of sites that is a retry storm against a server already failing. Use 5, then 15, then 60 minutes, or add a small random delay. LOW, not blocking at 18 sites. |
| Stale 7 days | 604800 | Defensible, with the F1 and F2 fixes | Best-in-class plugins print a stored token until a person removes it; Google can also drop ownership if the tag vanishes. The ticket chose "7 days with no fetch prints nothing" so a site we lost contact with does not keep us as an owner indefinitely, and the PM accepted it with a 3-day flag. That is a policy call and I leave it. It is only safe if the off cases are rare, which is why F1 and F2 matter more than the number itself. Note the failure mode on cron-less hosts: the tag disappears after 7 days because nothing refreshed. |
| Timeout 5 s, body cap 4096 B | | Right | A real answer is under 200 bytes. `limit_response_size` needs a recent WordPress (plugin supports 5.8); on an older one it is ignored. Not checked which version added it. |

## Positive observations

- Printed value is re-validated at print time, not only at fetch time; the cached option cannot become an injection vector.
- `\z` and the type checks, with a test for the trailing newline.
- No request inside a page view; proof shows 0 requests from 6 page views.
- `redirection => 0` and HTTPS-only protect the bearer key, with the WP_DEBUG exception stated.
- Purge isolates each cache plugin and does nothing when the value did not change.
- Real-WordPress proof on PHP 7.4 and 8.3 with a real page cache and Yoast printing its own tag, with a canary proving `debug.log` records. That is better evidence than most plugin PRs; the flow gap is what it could not reach, not how it was done.
- The pre-existing PHP 7.4 test failure was found and fixed, and CI now runs all tests.

## Verdict

Verdict: FIX-FIRST

Fix before the release is tagged: F1, F2 (two small edits in one function and the README table, plus tests), F4 (one line plus a check). Run F3's walk with the real endpoint and a real Google Verify before tagging 1.9.0. F5 to F10 can go in the same PR if cheap; none blocks.

## What I did not read or check

- The Discovery endpoint, staff page, database table, key-to-site binding, audit log, 3-day flag: not in this diff and not on `origin/main` of bluerails402. Everything about "who can set a code" rests on the ticket text.
- I did not re-run the docker harness; I read its output and scripts' names only (`scenarios.sh`, `setup-site.sh` and `mock_server.py` were not opened beyond the proof file).
- The ticket review file after its first 55 lines (the engineering round, ADD items, dependencies) and the rest of the proof file's later sections (set-up details past what I quote).
- The cache plugins' own source (WP Rocket, LiteSpeed, W3TC, SiteGround, Super Cache): signatures judged from the README's citations only.
- `class-bluerails-settings.php` beyond the option names and the `esc_url_raw` sanitizer; whether the endpoint option can be edited by a non-administrator role.
- Best-in-class behaviour of Site Kit and Yoast: from memory, not fetched.
- WordPress versions 5.8 to 5.9 (`limit_response_size`), `ALTERNATE_WP_CRON`, multisite, WPML and Polylang, Cloudflare and other CDNs, real host outbound proxies: not tested.
- Google's actual Verify against the printed tag: not run (F3).
- Whether the plugin zip's other files (`readme.txt`, `README.md`) have wording problems beyond the sections quoted.

## Author response

By the implementer (claude-opus-5-5), after the coordinator's triage of this review. The reviewer's text above is unchanged. Line numbers are on commit `727bdc9`. For each finding: what it costs the hotel if left, from a check I ran, then one label.

- **F1. FIX.** Cost if left: the tag leaves the hotel's homepage, and the homepage is purged, whenever something between the hotel and Bluerails answers 200 with a non-JSON body. My own pre-fix docker run shows it: mock mode `notjson` after `on-a` removed the tag and rebuilt the cached homepage (proof file, PHP 7.4 and 8.3 pre-review runs, `c3-notjson-after`). Change: `includes/class-bluerails-search-console-verification.php:142-147`. A 200 now changes the config only when its body decodes to a JSON object (`is_array( $body )`, line 144). An HTML page, an empty body, JSON cut at the 4 KB cap, or a bare JSON scalar (`null`, a string, a number) falls through to the keep-last-good branch, retried in 5 minutes (line 153). A JSON object with `enabled` not `true`, or with a missing or bad code, still parses to off (`parse_config`, line 91). The scalar case goes slightly beyond "not valid JSON": the server always answers with an object, so a bare scalar is a proxy artefact too. Doc comment at lines 109-115. README table row at `README.md:421`. `readme.txt:312`. Tests: `tests/test-search-console-verification.php:227-248` and `:366-370`. All 11 new checks failed against the pre-fix module and pass now.
- **F2. FIX.** Cost if left: one WAF rule (403) or one deploy without the route (404) at Discovery switches the tag off on every 1.9.0 site within an hour and purges every homepage. That starts Google's grace period for all hotels at once. Change: `includes/class-bluerails-search-console-verification.php:148`. Only 400 or 401 store off, alongside a 200 JSON object that says off. 403, 404, 405, 429, 3xx, 5xx and network errors keep the last good code and retry in 5 minutes. README table and paragraph at `README.md:421-429`, `readme.txt:310-314`. Tests: `tests/test-search-console-verification.php:199-213` and `:358-364`. Docker: mock modes `403`, `404` and `truncated` (`tests/wp-docker/mock_server.py:27-30`), and check 4 now loops over `500 notjson truncated 403 404` (`tests/wp-docker/scenarios.sh:145`). Re-run on PHP 7.4 with the fixed zip: see the proof file, section "After the security review".
- **F3. ACCEPT, as a release gate with no code change.** The flow's end state (Google's Verify under our account on a real site, with the real endpoint) is not reached by the docker proof. The gate is written in `README.md:545-548` and in the PR body: "Do not tag 1.9.0 until the Favorite walk: 1.9.0 zip installed on favorite-mainz.de, staff page code switched on, our tag printed alongside the agency's (byte-identical), and Google's Verify passing under productops@ with the tag coming only from the plugin (BLUE-2816 step 3-5)."
- **F4. DISPUTE.** The ticket's pre-build engineering review chose every front-end page on purpose. Ticket review `.claude/ticket-reviews/BLUE-2815.md` on bluerails402 `BLUE-0-google-ai-visitors-ticket-reviews`, ADD-10: "A site whose root redirects to a language page passes only if that page is `is_front_page()`. Printing the tag on every front-end HTML page costs nothing (the token is public) and covers the redirect case." Round 2 marks it RESOLVED by What item 1 ("the head of the site's front-end pages"), and the Linear ticket's What item 1 says the same. `is_front_page() || is_home()` would print nothing on a `/de/` landing page that is a normal page, which is the case ADD-10 exists for. The stale tag on inner cached pages after a switch-off has no effect on verification, since Google reads only the property's address and its redirect target. It lasts until each page's cache expires. No change.
- **F5. DECLINE.** Cost: a host clock that was ahead and is later corrected delays "off after 7 days" by the size of the skew. That only matters when Bluerails has been unreachable for a week, and it keeps ownership, the safe direction. No change.
- **F6. DECLINE.** Cost: on a multilingual site whose `home_url()` differs in cron, the request would name a different address. The server normalizes the host (ticket Agent notes: `shared/net/website-domain.ts`), and the tag still prints wherever the stored code answers. The F3 walk on Favorite will show the exact string the server receives. No change.
- **F7. DECLINE.** Cost: after the key or endpoint is saved, the tag is gone until the next page view that reaches WordPress runs the refresh. Check 5b shows this: the refresh with the new key ran on the very next cache-miss view. On a quiet, fully cached site the gap could be hours, and a key change is a rare admin action. No change.
- **F8. ACCEPT.** Cost: the first fetch after the auto-update waits for a page view that reaches WordPress and for WP-cron. With `DISABLE_WP_CRON` and no system cron, it never comes. This is already documented at `README.md:462-465` and `readme.txt:322-323`, and the server-side last-fetch record and 3-day flag are what show it. No change.
- **F9. ACCEPT.** Cost: after the 7-day limit, pages already cached keep the tag until their cache expires, which is the direction that keeps ownership. Documented at `README.md:437-439`. No code change.
- **F10. DECLINE.** The persona cost (an agency sees an unknown code) was accepted in the ticket review, and the HTML comment there was declined. `readme.txt` "How it works" item 9 already tells the site owner that the plugin prints one Google Search Console verification tag when Bluerails switches it on. No change.
