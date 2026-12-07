# Bluerails Agent Traffic Capture

WordPress plugin that detects AI-bot crawler traffic (GPTBot, ClaudeBot, PerplexityBot, etc.)
on a WordPress site and reports it into your Bluerails Discovery **Agent Traffic** dashboard —
an additional ingestion method for hotel customers who have no server or CDN log access
(Linear: BLUE-1346).

Install via wp-admin (Plugins → Add New → Upload Plugin, zip upload) or a WP.org listing.
No build step, no Composer, no npm — plain PHP, installable as-is.

## What it does

1. Hooks `wp_loaded` (not `template_redirect` — see "Why `wp_loaded`" below) on every
   front-end request.
2. Checks `$_SERVER['HTTP_USER_AGENT']` against a static, local list of known AI-crawler
   substrings (see `includes/class-bluerails-bot-detector.php`).
3. On a match, builds a small JSON payload (bot name, matched UA substring, page path/URL,
   timestamp, referer) and sends it to your configured ingest endpoint via `wp_remote_post()`
   with `blocking => false` — this never delays or blocks the page response for the visitor
   (or bot) that triggered it.
4. If the UA matches nothing but the request carries all three of `Signature`,
   `Signature-Input` and `Signature-Agent` (agents that sign their requests, such as
   ChatGPT's agent, which browses with an ordinary Chrome user agent), it is reported with
   those headers as received plus the requested host, scheme, HTTP method and raw request URI
   (see "Signed-request fields" below). The backend counts it only if the signature verifies
   against the signer's published key for this site's own host.
5. If none of the above matched, checks whether the visitor clicked through from an AI assistant:
   `$_SERVER['HTTP_REFERER']`'s host is on `AI_REFERER_DOMAINS` (ChatGPT, Perplexity, Claude,
   Gemini, Copilot), or the landing URL's `utm_source` is on `AI_UTM_SOURCES` — before
   giving up. A match still sends the same payload shape, with an empty `bot_name` and the full
   raw User-Agent as `matched_ua_string`. The backend counts it as a person an AI assistant sent
   to the site, not as an agent visit, and keeps only a daily count (see "Referer allow-list is a local
   copy too" below).
6. (BLUE-1474, OFF by default) If enabled on the settings screen AND the site runs Complianz
   with visitor "statistics" consent granted, enqueues a small JS beacon
   (`assets/js/bluerails-behavioral-beacon.js`) that observes mouse-movement timing/quantization
   client-side and POSTs a feature summary to this plugin's own REST route
   (`includes/class-bluerails-behavioral-beacon.php`), which forwards it server-side to the same
   ingest endpoint. See "Behavioral signal beacon" below for the full design.
7. (BLUE-2725, off until Bluerails switches it on) Loads OpenAI's Measurement Pixel for the
   hotel's ChatGPT ad campaigns after visitor consent, sending `page_viewed` and, on clicks to
   the hotel's booking links, `checkout_started`. Config comes from Bluerails, not from a
   setting here. See "OpenAI Ads measurement" below.
8. (BLUE-2656, off until a listing ID is set) Serves the hotel's agent door,
   `/.well-known/poppy.json` and `/.well-known/poppy-0.4.json`, by proxying Bluerails' documents
   for that listing, and reports every GET of them whatever the user agent. See "Agent door"
   below.
9. (BLUE-2815, off until Bluerails switches it on) Prints the Google Search Console verification
   tag Bluerails stored for this site, so Bluerails' Google account can be verified as an owner of
   the site's Search Console property without a WordPress sign-in. See "Search Console
   verification" below.

## Setup

1. Install and activate the plugin.
2. Go to **Settings → Bluerails Agent Traffic** in wp-admin.
3. Paste the **Ingest Endpoint URL** and **API Key** generated in your Bluerails dashboard
   (Settings → Agent Traffic).
4. Answer the **CDN** question honestly — see "CDN limitation" below.
5. If you run a full-page-cache plugin, follow the cache-exclusion instructions shown on the
   settings screen (WP Rocket specifically is called out there — see below).

## Auth convention (for the Bluerails backend team)

Every ingest POST carries the site's API key as a **Bearer token** in the `Authorization`
header:

```
Authorization: Bearer <api_key>
Content-Type: application/json
```

Example payload body:

```json
{
  "bot_name": "GPTBot",
  "matched_ua_string": "GPTBot",
  "page_path": "/rooms/deluxe-suite",
  "page_url": "https://example-hotel.com/rooms/deluxe-suite",
  "timestamp": "2026-08-23T14:05:00+00:00",
  "site_url": "https://example-hotel.com",
  "referer": "https://chatgpt.com/c/abc123"
}
```

`referer` (added, optional — empty string when absent) is the raw `Referer` header, sent
whenever a request is reported at all. On a UA-miss AI-assistant visitor report, `bot_name` is an
empty string and `matched_ua_string` carries the full raw User-Agent (there is no matched
substring to send) — the backend re-derives everything server-side either way; see the next
section.

The backend resolves `org_id` **server-side from the API key** — the plugin never sends an
`org_id`, and the backend must never trust a client-supplied one. The endpoint URL and API
key are both wp-admin-configurable settings (WordPress Options API), not hardcoded, so the
ingest path can change without a plugin update.

**BLUE-1474 behavioral payload** (only sent when the beacon is enabled + consent is granted;
`matched_ua_string` is server-derived from `$_SERVER`, not the browser's own claim):

```json
{
  "matched_ua_string": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
  "page_path": "/rooms/deluxe-suite",
  "timestamp": "2026-08-28T14:05:00+00:00",
  "site_url": "https://example-hotel.com",
  "behavioral": {
    "pointer_capable": true,
    "move_count": 47,
    "duration_ms": 4230,
    "avg_interval_ms": 52.1,
    "interval_stddev_ms": 1.3,
    "quantized_ratio": 0.91
  }
}
```

**Signed-request fields** (only on a UA miss carrying all three signature headers; the
values are unslashed but not sanitised, because the signature covers them byte for byte):

```json
{
  "bot_name": "",
  "matched_ua_string": "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 ...",
  "page_path": "/rooms/deluxe-suite",
  "signature": "sig1=:...:",
  "signature_input": "sig1=(\"@authority\" \"signature-agent\");created=...;keyid=\"...\";tag=\"web-bot-auth\"",
  "signature_agent": "\"https://chatgpt.com\"",
  "request_host": "www.example-hotel.com",
  "request_scheme": "https",
  "request_method": "GET",
  "request_uri": "/rooms/deluxe-suite?lang=en"
}
```

`accept` is added when the Accept header prefers markdown, so the backend can still count the
request on the markdown path if the signature does not verify.

Some hosts or proxies strip these headers before PHP sees them; on those sites nothing is
reported for signed agents. Test: `php tests/test-signed-request-forwarding.php`.

## Bot list is a local copy, not a live sync

`includes/class-bluerails-bot-detector.php` ships a static seed list of AI/LLM crawlers and
live-fetch/`*-User` agents in the public record. This plugin has no access to Bluerails'
canonical `agent_bot_registry` and does not sync with it — this list **will drift** over time.
That's expected and safe: the backend re-verifies every submitted bot name server-side, so a
stale local list can under- or over-match on this plugin's side, but it never corrupts what
actually lands in your dashboard.

Each `BOT_SIGNATURES` value is the token sent to the backend as `matched_ua_string`, and the
backend matches it case-sensitively against its registry, so every value must be spelled exactly
as the registry's `ua_pattern` (`match_bot()` itself ignores case). Doubaobot, QwenBot and
TongyiBot have no registry row yet, so the backend rejects them.

As of 1.3.0 (BLUE-1527), the list has two tiers, both in `BOT_SIGNATURES`:

* **Original set (training/broad crawlers):** GPTBot, ClaudeBot, PerplexityBot, Google-Extended,
  CCBot, Bytespider, Amazonbot, Applebot-Extended, Meta-ExternalAgent.
* **Tier 1 (vendor/Cloudflare-confirmed, incl. `*-User` live-fetch bots):** OAI-SearchBot,
  ChatGPT-User, Claude-User, Claude-SearchBot, Perplexity-User, Google-CloudVertexBot,
  Meta-ExternalFetcher, DuckAssistBot, MistralAI-User, Diffbot-User, Diffbot, Kagibot.
* **Tier 2 (multi-aggregator-corroborated, same evidentiary bar already applied to
  Bytespider/meta-externalagent):** Bravebot, YouBot, YiyanBot, YandexAdditionalBot, Doubaobot,
  QwenBot, TongyiBot, Timpibot, ImagesiftBot, Omgilibot, omgili, webzio-extended, webzio, Andibot.

1.4.0 adds AI assistants and agents named on the operator's own crawler page (Google-Agent,
GoogleOther, Google-GeminiNotebook, Amzn-User, Amzn-SearchBot, MistralAI-Index, ExaUser,
Liner-User), ones listed only in Mintlify's agent-traffic dataset (grok-agent, kagi-fetcher,
TavilyBot, AzureAI-SearchBot, Gemini-Deep-Research), and registry names the plugin lacked
(cohere-ai, AI2Bot, Kimi-User).

`match_bot()` is first-match-wins over `BOT_SIGNATURES` in array order. Three pairs in this
list have one token as a literal substring of another (`Diffbot`/`Diffbot-User`,
`omgili`/`Omgilibot`, `webzio`/`webzio-extended`) — each longer/more-specific token is ordered
first in the array, with an inline comment at each pair, so a live-fetch hit is never
misclassified as the generic crawler. Any future addition that is a substring of an existing
entry (or vice versa) must follow the same longer-first ordering rule.

## Markdown requests

When neither a bot signature nor an AI referrer matched and the request's `Accept` header
ranks `text/markdown` or `text/x-markdown` above `text/html` (by q-value, ties by order, q=0
dropped; `prefers_markdown()`, ported from Mintlify's MIT-licensed `classify.ts`), the plugin sends the usual payload with
`bot_name` empty, the full User-Agent as `matched_ua_string`, and the raw header as `accept`
(skipped above 1024 characters, the backend's limit). The backend never trusts that ranking: it
ranks the header again and records a row only when markdown wins, and only while its
`ACCEPT_HEURISTIC_ENABLED` flag is on. Pages served by a page-cache plugin never run PHP, so
those markdown hits are invisible here.

## Referer allow-list is a local copy too

`AI_REFERER_DOMAINS` (chatgpt.com, perplexity.ai, claude.ai, gemini.google.com,
copilot.microsoft.com) and `AI_UTM_SOURCES` (those hosts plus the bare names chatgpt,
perplexity, claude, gemini, copilot) mirror the backend's own lists (`AI_REFERER_ALLOWLIST` and
`AI_UTM_SOURCES` in `visibility-web/app/features/agent-traffic/ai-assistants.ts`) but are not
synced with them — same drift model as the bot-signature list above. The
backend independently re-classifies the submitted `referer` and the `utm_source` in `page_path`
against its own copy, so a stale list here can under- or over-fire the POST but never mislabels
what lands in the dashboard. The backend counts these visitors as people sent by AI assistants
(a daily count per assistant and page folder), never as agent rows, and stores no User-Agent,
referrer or page address for them. A known bot UA arriving from an assistant is still reported
and counted as that bot. Test: `php tests/test-ai-referral.php`.
Most AI-assistant traffic (browser-extension agentic sessions in particular — CORRECTED
2026-08-28: ChatGPT Atlas the standalone app was retired 2026-08-09; its successor is a Chrome
extension + Work desktop app on the same architecture, and Anthropic's Claude for Chrome is a
directly comparable live product) strips the Referer header entirely, so this only ever catches
a minority of that traffic — it is a cheap, additive signal, not the primary detection path.

## Behavioral signal beacon (opt-in, BLUE-1474)

A THIRD identification path, structurally different from the two above: it can only be
observed **client-side**, because it's mouse-movement behavior, not a request header. Ships
OFF by default (`bluerails_agent_traffic_behavioral_enabled`, a settings-screen checkbox
independent of the endpoint/API-key config) — closes the gap left by rendered-browser agentic
sessions (any browser-extension agent: ChatGPT's post-Atlas Chrome extension/Work app,
Anthropic's Claude for Chrome, and equivalents) that present as an ordinary Chrome UA with no
distinguishing header at all, confirmed against OpenAI's own OWL architecture writeup for Atlas
(`.claude/ticket-reviews/BLUE-1474.md` claim 2 — the same Chromium-extension architecture
applies to its successor and to Claude for Chrome) to actually execute page JS and dispatch real
pointer events — unlike a raw-fetch training crawler, which never runs this code path at all.

**Consent mechanism chosen: Complianz's documented public JS API**
(`cmplz_has_consent(category)` / `cmplz_enable_category` / `cmplz_status_change` — see
https://complianz.io/developers-guide-for-third-party-integrations/, fetched and verified this
session). Picked over a raw cookie read because Complianz's own developer docs explicitly
recommend the JS function/event API over reading its cookies directly, and because it's the
single most-installed WordPress consent plugin with a genuinely documented, stable contract —
the HALT criterion for this ticket was "a clean, single, well-documented way to read consent,"
and this is it. The beacon (`assets/js/bluerails-behavioral-beacon.js`) checks
`cmplz_has_consent('statistics')` before doing anything else; if Complianz isn't present on the
site at all, the beacon does nothing — fail closed, never assumes consent. Support for other
CMPs (CookieYes, Borlabs, a generic `window.__consentGranted` hook) is explicitly out of scope
for this version; nothing in `.claude/ticket-reviews/BLUE-1474.md` or the plugin's existing code
documented an equivalent contract for any of those, so extending coverage is future work, not a
silent gap papered over here.

**Why a REST proxy, not a direct POST to the Bluerails endpoint from the browser.** The
existing two signals run entirely in PHP and attach the API key server-side. This is the first
one whose DATA (mouse-movement timing) can only be collected in the browser — POSTing directly
from there to the Bluerails endpoint would require putting the Bearer API key in a
browser-visible JS variable, readable by any visitor via view-source or the network tab. Instead
the beacon POSTs to this SITE's own new REST route
(`bluerails-agent-traffic/v1/behavioral`, `includes/class-bluerails-behavioral-beacon.php`),
which re-derives the User-Agent from `$_SERVER` (never trusts the browser's own claim, same
discipline as the other two paths) and forwards server-side via `wp_remote_post` with the API
key attached, exactly like `report_hit()`. The API key never reaches the browser.

**Mobile/pointer gating.** The beacon reports `matchMedia('(pointer: fine)')` as
`pointer_capable`; the BACKEND (not this plugin) refuses to score pointer-absence as a bot
signal on a non-pointer-capable session, since real mobile/touch visitors commonly fire zero or
sparse `mousemove` events — the same shape this heuristic would otherwise flag. See
`visibility-web/app/features/agent-traffic/ingest.ts`'s `computeBehavioralScore` for the actual
gating logic; this plugin only reports the flag, it does not gate on it itself.

**Score, not verdict.** The beacon sends a raw feature summary (move count, timing
regularity, sub-pixel quantization ratio, pointer-capable flag) — never a confidence value or a
bot/human label. All scoring happens server-side, under the SAME discipline as the existing
bot-UA path (the plugin's own claims are never trusted for the label that lands in your
dashboard).

## OpenAI Ads measurement (BLUE-2725)

`includes/class-bluerails-openai-ads-measurement.php` + `assets/js/bluerails-openai-ads-measurement.js`.

**Config contract.** WP-cron calls `GET <ingest endpoint origin>/api/ads-measurement-config` with
`Authorization: Bearer <api_key>` (the same key and host as ingest; visibility-web
`app/routes/api.ads-measurement-config.ts`). Response:

```json
{ "enabled": true, "pixel_id": "WJiUXtEVpLN3BqnY3LKTx2", "booking_hosts": ["reservation.one.dirs21.de", "schwitzers.com/hotel-buchen"] }
```

or `{ "enabled": false }`. A `booking_hosts` entry is a host (subdomains match) or a host plus a
path prefix. `parse_config()` treats anything malformed as off. The answer is cached in the
`bluerails_oai_ads_config` transient for an hour and kept in the `bluerails_oai_ads_config_last`
option, stamped with `fetched_at`; a config without one or older than seven days reads as off. A
page view never makes the request: on an expired transient it uses the last good config and
schedules one `bluerails_oai_ads_refresh_config` single event. 401/403/404 switch measurement off;
network errors and 5xx keep the last good config and retry after five minutes. The request is
`https` only (http only with `WP_DEBUG`), `redirection => 0`, `limit_response_size => 16384`.
Saving a new API key or endpoint clears both. Nothing is enqueued in the Customizer or post
previews. Caveats: WP-cron needs traffic (or a system cron), and page caches keep serving the
old `bluerailsOaiAds` until purged.

**Browser.** Enqueued in the `<head>` with `window.bluerailsOaiAds = { pixelId, bookingHosts,
rcbService, assumeConsent }`. If `window.oaiq` exists when it runs or before consent arrives, it does nothing
(Favorite's Pixel is installed by its Real Cookie Banner "Codeless" service; do not switch
measurement on in Bluerails for such a site). The consent tool is chosen at `DOMContentLoaded`,
because Borlabs Cookie 3's core is an ES module (`borlabs-cookie.min.js`, `type="module"`) that sets
`window.BorlabsCookie` after parsing:

- Borlabs Cookie (`window.BorlabsCookie` or `window.borlabsCookieConfig`):
  `BorlabsCookie.Consents.hasConsentForServiceGroup('marketing')`, re-checked on the document
  events `borlabs-cookie-after-init`, `borlabs-cookie-handle-unblock` and
  `borlabs-cookie-consent-saved`. These names and the `marketing` group id were read from
  schwitzers.com's live Borlabs 3.5.1 bundle (`consents.*.min.js`, `borlabs-cookie-config-de.json.js`)
  on 2026-11-24.
  Borlabs dispatches on `document` (heard on `window` too); every signal goes through one
  `setConsent()`, so repeats change nothing.
- Real Cookie Banner (`window.consentApi`): `consentApi.consentSync(rcbService)` must return a
  `cookie` (the service exists) with `consentGiven` and `cookieOptIn`. Re-checked on `consentApi`
  (window, API ready) and `RCB/OptIn`, `RCB/OptOut`, `RCB/OptIn/All`, `RCB/OptOut/All` (document and
  window). Read from favorite-mainz.de's live RCB bundle (`dist/997063580.js`): module 4445 is
  `"RCB/OptIn"`, 2666 is `"RCB/OptOut"`, and RCB's own `consent()` listens for both on `document`.
  `consent()` itself is not used: for a name no service has, it resolves at once. RCB has no
  group-level call, so the hotel's banner needs a service with the unique name
  `openai-ads-measurement`.
- Neither, after waiting up to 3 s (250 ms polls) for one to appear: nothing loads (fail closed),
  unless `bluerails_oai_ads_assume_consent` returns exactly `true`.

On first consent it runs OpenAI's install snippet verbatim, then `consent`, `init`, and
`measure page_viewed {type:"contents"}`; withdrawal sends `oaiq("consent", false)` and consent
again `oaiq("consent", true)`. While consent stands, clicks and middle clicks on an `<a>` whose URL matches a
booking target send `measure checkout_started {type:"contents",contents:[]}` (one per second at
most). A booking widget that opens with `window.open` from a button rather than a link is not
counted.

Tests: `php tests/test-openai-ads-measurement.php` and `node tests/test-openai-ads-measurement-js.mjs`.
Live check against a real Borlabs banner (schwitzers.com, OpenAI requests aborted, fake Pixel ID):
`node bin/live-consent-check.cjs <dir containing node_modules/playwright> assets/js/bluerails-openai-ads-measurement.js`.

## Agent door (BLUE-2656)

`includes/class-bluerails-agent-door.php`; path recognition and fetch reporting in
`includes/class-bluerails-bot-detector.php` (`requested_door_document()`, `DOOR_DOCUMENTS`).

**Listing ID.** The option `bluerails_agent_door_listing_id` (settings screen, "Agent door", or
`wp option update bluerails_agent_door_listing_id <uuid>`), validated as a UUID. Nothing the
plugin already fetches carries it: the ingest key resolves a Discovery org, and Discovery has no
link to a 402 listing; 402 keeps the hotel's host in `listings.metadata.agent_door_host` but has
no lookup by host. A wrong ID cannot serve another hotel's document, because the document must
name this site's host (below).

**Upstream.** `GET https://402.bluerails.com/mcp/agent/v1/hotels/<id>/poppy.json` (and
`poppy-0.4.json`; blue402-web `mcp/agent/poppy-doc.ts`), fetched on the first request after the
cache expires: `timeout 3`, `redirection 0`, `limit_response_size 65536`. Cached per listing and
document in a transient:

| Upstream | Cached | Answer |
|---|---|---|
| 200 with `organization.domain` equal to the request host (lowercased, port dropped) | 300 s | 200, upstream body byte for byte |
| 200 naming another host | 300 s | 404, logged with both hosts via `error_log` (once per fetch) |
| 404 or 410 (switched off) | 300 s | 404 `{"error":"not_found"}` |
| network error, other status, no `organization.domain` | 60 s | 503 `{"error":"door_unavailable"}`, `Retry-After: 60`, logged |

Every answer is `Content-Type: application/json`, `Cache-Control: no-store, max-age=0`,
`Access-Control-Allow-Origin: *`, `X-Content-Type-Options: nosniff`, and defines `DONOTCACHEPAGE`,
so every fetch reaches PHP and is counted. HEAD gets the headers only and is not counted; other
methods are left to WordPress. Without a listing ID the
plugin does nothing on these paths and WordPress answers as before.

**Reporting.** `maybe_capture()` (priority 10 on `wp_loaded`) runs before `maybe_serve()`
(priority 20). On a GET of a door path, and only while a listing ID is set, it adds
`door_document` to whatever it reports, sends
`page_path` as `/.well-known/<document>`, and when no other path matched (no bot UA, signature,
AI referral or markdown) still reports the fetch with the full UA (`-` when absent).
**Backend:** visibility-web's ingest (`api.agent-traffic-ingest.ts`) currently answers 422
`unrecognized_bot` to a report that matches no registry bot, verified signature, AI referral or
markdown Accept header, and ignores `door_document`. Until it accepts `door_document`, only door
fetches by registry bots or verified signers (muse.ai is on the signer list in `verify-web-bot-auth.ts`) land in `agent_visit`.

**Hosts that do not route `/.well-known/` through WordPress.** The plugin runs on `wp_loaded`,
so it only answers when the request reaches WordPress. Check
`curl -sI https://<host>/.well-known/nonexistent-check.json`: WordPress's 404 (its theme, `text/html;
charset=UTF-8`) means it does; the host's own error page means it does not (schwitzers.com on
SiteGround, 2026-11-25). Then add, above `# BEGIN WordPress` and any other `.well-known` rule:

```apache
RewriteEngine On
RewriteRule ^\.well-known/(poppy(-0\.4)?\.json)$ /index.php?bluerails_agent_door=$1 [L,QSA]
```

or for nginx, in the `server` block (exact `location =` matches win over prefix and regex blocks
such as `location ^~ /.well-known/`):

```nginx
location = /.well-known/poppy.json     { rewrite ^ /index.php?bluerails_agent_door=poppy.json last; }
location = /.well-known/poppy-0.4.json { rewrite ^ /index.php?bluerails_agent_door=poppy-0.4.json last; }
```

The query argument is a fallback: with both rules `REQUEST_URI` stays the original path, which
`requested_door_document()` matches first. Whether SiteGround's nginx front end honours an
`.htaccess` rule for a `.json` path is not verified.

**Not served here.** No `/.well-known/oauth-protected-resource`, `/.well-known/mcp.json`,
`ai-catalog.json` or `llms.txt`: those pointers on hotel sites come from other plugins, static
files or Rank Math, and are repointed on each site.

Test: `php tests/test-agent-door.php`.

## Search Console verification (BLUE-2815)

`includes/class-bluerails-search-console-verification.php`.

**Why.** Google verifies an owner of a URL-prefix property by finding
`<meta name="google-site-verification" content="…">` in the `<head>` of the page a signed-out
visitor gets for the property's address (Google help 9008080). Bluerails stores one code per site
on its side (visibility-web; per BLUE-2815 only Bluerails staff can set it, and every change is
audited) and the plugin prints it, so a hotel is connected without anyone signing in to its
WordPress. Google re-checks the tag from time to time; when it is gone, Google ends the owner's
access after a grace period it does not publish.

**Config contract.** WP-cron calls
`GET <ingest endpoint origin>/api/search-console-verification?site=<rawurlencode(home_url('/'))>` with
`Authorization: Bearer <api_key>`, `Accept: application/json` and
`X-Bluerails-Plugin-Version: <plugin version>`. The server answers from the account the key belongs
to and the site address, never fetches that address, and records the version and fetch time.
Response:

```json
{ "enabled": true, "code": "Xq3vT9mW2pLr7sKd0fGh5jNc8bYa1eZu4iOw6tRs-_A" }
```

or `{ "enabled": false }`. `parse_config()` accepts only `enabled` exactly `true` and a string
`code` matching `\A[A-Za-z0-9_-]{20,100}\z`, the same rule as the endpoint and its database check
(`\z`, not `$`, because PHP's `$` also accepts a trailing newline). Anything else is off.

| Answer | Cached | Printed |
|---|---|---|
| 200 whose body is a JSON object (parsed as above) | transient 1 h, and kept as last good | the code, or nothing |
| 400 (bad site), 401 (bad or revoked key) | off, 1 h, and kept as last good | nothing |
| anything else: network error, a 200 that is not a JSON object (a proxy's or security plugin's HTML page, a body cut at the 4 KB cap), 403 (a WAF rule), 404 (a deploy without the route), 5xx, 3xx (no redirects followed), 429 | last good kept, retried after 5 min | last good |
| last good fetched more than 7 days ago | | nothing |

Only Bluerails' own answers switch the tag off. Dropping it is the costly direction (Google starts its
grace period for our ownership), keeping it for a while costs nothing (the code is public), so an
error on the way, on the hotel's host or at Bluerails' edge keeps the last good code. The seven-day
limit ends a failure that never clears.

Same mechanics as the OpenAI Ads module: transient `bluerails_gsc_verification`, last good in the
option `bluerails_gsc_verification_last` stamped with `fetched_at`, one
`bluerails_gsc_refresh_verification` single event scheduled from a page view when the transient has
expired, never a request while a visitor waits. `https` only (http only with `WP_DEBUG`),
`redirection => 0`, `limit_response_size => 4096`, `timeout => 5`. Saving a new API key or endpoint
clears both (and purges, below, if a tag was printed). Deactivation clears the scheduled event.
When a code passes the seven-day limit it stops printing on pages WordPress renders, but nothing purges
pages already cached with it; they keep the tag until the cache expires (the direction that keeps
ownership, and it only happens when Bluerails has been unreachable for a week).

**Output.** On `wp_head` (priority 1), exactly one
`<meta name="google-site-verification" content="<esc_attr(code)>" />` and nothing else, on front-end
HTML pages only: not in admin, feeds, REST, AJAX, cron, the Customizer or post previews. Printed once
even if a theme fires `wp_head` twice. The code is re-validated when printed. Other owners'
verification tags (an SEO plugin's, the theme's, an agency's) are untouched; Google accepts several.

**Page caches.** When a refresh changes what is printed (off to on, on to off, code A to B), the
homepage is purged from the page caches present, each call guarded and isolated so one failing
plugin does not stop the others. Signatures as read in each plugin's source on 2026-12-07:

| Plugin | Call | Source |
|---|---|---|
| WP Rocket | `rocket_clean_home()` (`$lang = ''`: the default language's home) | `inc/functions/files.php`, wp-media/wp-rocket `develop` on GitHub (not a release build) |
| LiteSpeed Cache 7.9.4 | `do_action( 'litespeed_purge_url', $home )`, if `has_action` | `src/api.cls.php:113`, `src/purge.cls.php:1006`; uses the URL's path; in WP-cron it also queues the purge for the next request (`purge.cls.php:732`) |
| W3 Total Cache 2.11.1 | `w3tc_flush_url( $home )` | `w3-total-cache-api.php:326` |
| SiteGround Optimizer 7.8.6 | `sg_cachepress_purge_cache( $home )` | `helpers/helpers.php:17`; for the home address it includes child paths, so the whole site's SiteGround cache is emptied once per switch |
| WP Super Cache 3.1.5 | `wpsc_delete_url_cache( $home )` | `wp-cache-phase2.php:1626`; strips `get_option( 'home' )` from the URL to find the folder, so `$home` is that option plus `/` |

`$home` is `trailingslashit( get_option( 'home' ) )`. Nothing is purged when nothing changed, and
page views never purge. Not covered: CDNs (Cloudflare and the like), host caches without one of
these plugins, other cache plugins, and language homepages other than the default; there the change
shows when the cached page expires. A heavily cached site also refreshes late: the refresh is
scheduled only by a page view that reaches WordPress (a cache miss), then runs on the next WP-cron
(WordPress 7.1 spawns it at the end of that same request). With `DISABLE_WP_CRON` and no system
cron, it never runs and nothing is printed; Discovery's last-fetch record is what shows that.

Test: `php tests/test-search-console-verification.php`. Real-WordPress proof (PHP 7.4 and 8.3, WP
Super Cache, Yoast SEO's own verification tag, a mock server): `REVIEW-BLUE-2815-wordpress-proof.md`,
harness in `tests/wp-docker/`.

## Why `wp_loaded`, not `template_redirect`

WordPress's own hook reference recommends the earlier hooks (`init`/`wp_loaded`) for
full-request logging. `template_redirect` is oriented around redirect logic, and WordPress's
docs warn that calling `exit()`/`die()` there can skip subsequent handlers — not the right
hook for something that should run on every request regardless of what else happens later in
the request lifecycle.

## Full-page cache: exclude AI bots

If a page is served from a full-page cache, WordPress's PHP (and this plugin) never runs for
that request. If you use **WP Rocket**, add the bot names shown on the settings screen to
**Settings → WP Rocket → Advanced Rules → "Never Cache User Agent(s)"** so bot requests always
bypass the cache and reach PHP. Using a different cache plugin or host-level caching? Look for
an equivalent "exclude user agent" / "bypass cache" rule — this plugin cannot detect or
configure that for you.

## CDN limitation (read this)

If your site sits behind a CDN (Cloudflare, CloudFront, etc.), the CDN can serve a cached page
straight from its own edge — the request never reaches WordPress at all. This plugin runs
entirely inside WordPress, so those edge-cached bot hits are **invisible to it**; there is no
WordPress-level fix for this. The settings screen asks a plain yes/no question ("Does your
site use a CDN like Cloudflare in front of WordPress?") and, if you answer yes, shows a
persistent admin notice reminding you that crawl data will be incomplete for cached pages —
this is expected behavior, not a plugin malfunction, and it is surfaced rather than left to
silently under-report with no explanation.

**This plugin is not the only capture path.** On the paid Discovery tier, Bluerails also
supports connecting a customer's CDN logs directly (e.g. Cloudflare Logpush) via
**Dashboard → Agent Traffic → Connect Logs** — that path sees edge-cached hits this plugin
structurally cannot. The two are complementary: connect CDN logs if you have a CDN, and this
plugin still covers whatever traffic isn't cached. The settings screen and the persistent
notice both point customers at Connect Logs now, not just at the limitation.

## Files

- `bluerails-agent-traffic.php` — main plugin file (header, activation/deactivation hooks).
- `includes/class-bluerails-settings.php` — admin settings screen (Settings API).
- `includes/class-bluerails-bot-detector.php` — UA matching + async POST to the ingest endpoint.
- `includes/class-bluerails-behavioral-beacon.php` — (BLUE-1474) enqueues the JS beacon + the
  same-origin REST proxy that forwards its feature summary server-side.
- `assets/js/bluerails-behavioral-beacon.js` — (BLUE-1474) client-side mouse-movement observer,
  gated on Complianz consent.
- `includes/class-bluerails-openai-ads-measurement.php` — (BLUE-2725) fetches and caches the
  OpenAI Ads measurement config from Bluerails and enqueues the Pixel loader.
- `assets/js/bluerails-openai-ads-measurement.js` — (BLUE-2725) consent-gated OpenAI Pixel
  loader and booking-click `checkout_started`.
- `includes/class-bluerails-agent-door.php` — (BLUE-2656) serves `/.well-known/poppy.json` and
  `poppy-0.4.json` by proxying the listing's documents from 402.bluerails.com.
- `includes/class-bluerails-search-console-verification.php` — (BLUE-2815) fetches and caches the
  site's Google Search Console verification code from Bluerails, prints its meta tag and purges the
  homepage from page caches when it changes.
- `includes/plugin-update-checker/` — (BLUE-1534) vendored `YahnisElsts/plugin-update-checker`
  (PUC) v5.7, unmodified. Initialized in the main plugin file, pointed at this repo's own
  GitHub Releases, so installed sites get WordPress core's native update notice instead of a
  manual zip re-upload. See "Cutting a release" below.
- `.github/workflows/check-puc-update.yml` + `.github/scripts/check-puc-update.sh` —
  (BLUE-1537) runs weekly (and on manual `workflow_dispatch`) to check the vendored
  PUC copy above against PUC's own latest GitHub release and open a PR re-vendoring
  it on drift — no Composer, so Dependabot cannot see this dependency on its own. No
  auto-merge; a human reviews the diff.

No database schema — WordPress options only: `bluerails_agent_traffic_endpoint_url`,
`bluerails_agent_traffic_api_key`, `bluerails_agent_traffic_has_cdn` (the CDN question),
`bluerails_agent_traffic_behavioral_enabled` (BLUE-1474, OFF by default) and
`bluerails_agent_door_listing_id` (BLUE-2656, empty by default), all via the standard
WordPress Options API, plus BLUE-2725's cached config (`bluerails_oai_ads_config` transient,
`bluerails_oai_ads_config_last` option), BLUE-2656's cached documents
(`bluerails_agent_door_<md5>` transients) and BLUE-2815's cached verification code
(`bluerails_gsc_verification` transient, `bluerails_gsc_verification_last` option).

## Cutting a release

**1.9.0 release gate (BLUE-2815).** Do not tag 1.9.0 until the Favorite walk: 1.9.0 zip installed on
favorite-mainz.de, staff page code switched on, our tag printed alongside the agency's
(byte-identical), and Google's Verify passing under productops@ with the tag coming only from the
plugin (BLUE-2816 step 3-5). The Discovery endpoint must be in prod first.

Before cutting: `php bin/boot-test.php` must exit 0 — it also runs in CI on every PR touching
`*.php` (`.github/workflows/boot-test.yml`, triggered on any `.php` file at any depth), but
re-run it locally against whatever's actually in the working tree right before the `rsync`
below, since that step packages local files, not a pinned git ref.

The live dashboard's plugin-download link (`discovery.bluerails.com` → Settings) points at
`releases/latest/download/bluerails-agent-traffic.zip` — a stable filename, not tied to a
version number, so the link never needs a code change. Every release's assets MUST include a
copy of the zip under that exact stable name (in addition to the versioned one), or the
dashboard link silently breaks the moment this release becomes "latest":

As of 1.3.1 (BLUE-1534), the vendored update checker (`includes/plugin-update-checker/`)
also reads this repo's GitHub Releases directly, filtered to that same stable-named zip
asset (`enableReleaseAssets('/^bluerails-agent-traffic\.zip$/')` in the main plugin file).
Once a release is cut per the steps below, every already-installed site picks it up
automatically via WordPress core's own "Update available" notice — no extra step needed.

Before running the commands below: bump the `Version:` header in
`bluerails-agent-traffic.php`, update `readme.txt`'s `Stable tag:` and add a
`== Changelog ==` + `== Upgrade Notice ==` entry (this step was skipped for both
1.3.1 and 1.3.2 — see BLUE-1540) — and **commit + push that bump to `main` first**.
`gh release create` with no `--target` tags whatever `main`'s HEAD is at the moment
you run it; if you run it before pushing, the tag lands on the wrong (older) commit —
exactly what happened to both `v1.3.1` and `v1.3.2` (BLUE-1540). Always pass
`--target <sha>` naming the exact commit you just pushed, don't rely on the implicit
default — and run these commands from the SAME local checkout you just pushed from
(`git fetch && git checkout main && git pull` first if unsure), since `git rev-parse
HEAD` in a stale worktree/checkout would silently reproduce the identical bug via a
different path:

```bash
git fetch origin main && git checkout main && git pull   # make sure this checkout is current
rm -rf /tmp/plugin-zip && mkdir -p /tmp/plugin-zip/bluerails-agent-traffic
# Ship only what WordPress loads: no dev tooling, tests, CI or review notes.
rsync -a --exclude='/.git' --exclude='/.gitignore' --exclude='/.github' --exclude='/bin' \
  --exclude='/tests' --exclude='/reviews' --exclude='README.md' --exclude='/REVIEW-*.md' \
  ./ /tmp/plugin-zip/bluerails-agent-traffic/
( cd /tmp/plugin-zip && zip -r bluerails-agent-traffic-X.Y.Z.zip bluerails-agent-traffic \
  && cp bluerails-agent-traffic-X.Y.Z.zip bluerails-agent-traffic.zip )
gh release create vX.Y.Z /tmp/plugin-zip/bluerails-agent-traffic-X.Y.Z.zip /tmp/plugin-zip/bluerails-agent-traffic.zip \
  --repo Bluerails-2-0/bluerails-agent-traffic --title "..." --notes "..." \
  --target "$(git rev-parse HEAD)"
```

## License

GPL-2.0-or-later. See `LICENSE`.
