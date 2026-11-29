# BRIG Deployment Guide (cPanel / Apache / PHP / MySQL)

This guide deploys BRIG to a standard cPanel host. The **frontend is static** (no Node.js on the server);
the optional PHP API provides the metric knowledge base, the AI proxy, server-side PDF (File_PDF) and
opt-in report persistence. **The deterministic report works even if PHP/MySQL/File_PDF are all absent.**

---

## 1. Target environment

| Component | Requirement |
|-----------|-------------|
| Web server | Apache with `.htaccess`/mod_rewrite allowed |
| PHP | 8.3+ target baseline. Core JSON endpoints need no special extensions; `pdo_mysql` only for DB persistence/KB, `curl` recommended for AI, `iconv` recommended for File_PDF text conversion |
| Database | MySQL 8.x / MariaDB 10.4+ (optional — only for persistence & DB-backed KB) |
| File_PDF | Optional — install via PEAR or upload the class, for server-side PDF |
| Node.js | **Not required on the server** (build locally only) |

Check extensions in cPanel → **Select PHP Version → Extensions**, or locally: `php -m`.

---

## 2. What gets deployed

```
public_html/  (your app web root, e.g. public_html/brig/)
├── index.html            # from dist/
├── assets/               # from dist/
├── .htaccess             # from dist/ — GENERATED, carries the Cloudflare origin secret (§15)
├── 403.html              # branded error pages (from dist/, ErrorDocument targets)
├── 404.html
├── 500.html
├── LICENSE.txt           # from LICENSE — Apache-2.0 copy, required when distributing
├── THIRD-PARTY-NOTICES.txt   # from THIRD-PARTY-NOTICES.md — required when distributing (§16)
├── img/                  # brand/social images copied from public/ by the frontend build
├── robots.txt            # crawler rules (internal API excluded)
├── sitemap.xml           # submit to Google Search Console
├── llms.txt              # LLM-readable description (llmstxt.org)
├── api/                  # PHP backend (upload as-is)
│   ├── health.php metrics.php metric-relationships.php story-rules.php analyse.php
│   ├── ai/  llm/  reports/  lib/  tools/  composer.json
│   └── vendor/           # optional: place File/PDF.php here (auto-detected) — not committed
└── data/                 # JSON knowledge base read by the API from the filesystem
    ├── metric-library.json  relationships.json  story-rules.json

/home/USER/brig_private-config/brig.php   # SECRETS (DB creds, provider keys) — OUTSIDE web root
```

The `database/`, `scripts/` and `tests/` folders are **build/dev only** and are not required in production
(and are blocked by `.htaccess` if present).

---

## 3. Step 1 — Build the frontend (local machine)

```bash
npm install
npm run build        # produces dist/
```

`dist/` contains the static frontend (`index.html`, hashed JS/CSS in `assets/`) plus generated deployment artifacts: the branded error pages, licence texts and the Apache `.htaccess` rendered with the origin-lock secret.

---

## 4. Step 2 — Upload files

Using cPanel **File Manager** or SFTP.

### Fastest path — let the build assemble the upload set

```bash
npm run build            # dist/ + rendered dist/.htaccess + licence files
npm run deploy:package   # assembles ./deploy and prints the file manifest
```

`deploy:package` refuses to run if the build is incomplete or `dist/.htaccess` still holds the
placeholder, then copies exactly what the host needs:

```
deploy/
├── .htaccess                 # generated, contains the Cloudflare origin secret
├── index.html  assets/
├── 403.html  404.html  500.html
├── LICENSE.txt  THIRD-PARTY-NOTICES.txt
├── img/                      # brand/social images
├── robots.txt  sitemap.xml  llms.txt
├── api/                      # PHP backend (upload as-is, including ai/ and tools/)
└── data/                     # JSON knowledge base
```

Upload the **contents** of `deploy/` into the document root of the site or subdomain (for example, `public_html/brig/` may be the filesystem document root for `brig.example.com`).

### Manual equivalent

1. Upload the **contents** of `dist/` (including the hidden `.htaccess`) into the web root.
2. Upload the `api/` folder into the same web root.
3. Upload the `data/` folder into the same web root.
4. Upload `robots.txt`, `sitemap.xml` and `llms.txt` into the web root.
5. Do **not** upload the repository-root `.htaccess` (template with the placeholder, §15), `brig.php`
   (secrets — it belongs outside the web root, §7), or `database/`, `scripts/`, `tests/`, `src/`,
   `node_modules/`, `requirements/`.

> **Site must sit at the root of its (sub)domain.** The packaged Apache rules, branded error documents
> and origin-lock deployment are tested as domain-root configuration (for example `/403.html`). The document
> root that serves `brig.iliadis.net` must therefore be the folder you uploaded into — no extra URL sub-path
> such as `https://domain/brig/`, even though the frontend itself uses relative asset/API paths.

> **cPanel File Manager hides dotfiles by default.** Enable **Settings → Show Hidden Files** (or use
> SFTP) when uploading, otherwise `dist/.htaccess` silently never makes it to the server and the
> origin lock is not installed.

Final check — these URLs should exist after upload:
- `https://brig.example.com/` → the app
- `https://brig.example.com/api/health.php` → JSON `{"ok":true,...}`
- `https://brig.example.com/robots.txt` → crawler rules (API disallowed)
- `https://brig.example.com/sitemap.xml` → sitemap for Google
- `https://brig.example.com/llms.txt` → description for LLM assistants

---

## 5. Step 3 — (Optional) Server-side PDF via File_PDF

PDF is drawn on the server by the **File_PDF** class (an FPDF-style library, e.g. the PEAR File_PDF
package) from the same report model. If File_PDF is not available, the “Server PDF (File_PDF)” button
falls back to a print-ready HTML page (use the browser's Print → Save as PDF). The plain “Print / Save
as PDF” button always works with no server dependency.

### Option A — PEAR install (if available on the host)

Many cPanel hosts provide PEAR. In **Terminal** (or via cPanel):
```bash
pear install File_PDF
```
The loader auto-detects `File/PDF.php` on PHP's include path.

### Option B — Upload the class file

Place the File_PDF class anywhere PHP can read. The endpoint also auto-detects these locations:
- `api/vendor/File/PDF.php`
- `<project>/vendor/File/PDF.php`
- `<project>/File_PDF.php`

### Option C — Explicit path (recommended on shared hosting)

Point to the class file in the private config (outside the web root):

```php
'pdf' => ['file_pdf_path' => '/home/USER/php/File/PDF.php'],
```

### Verify PDF

The endpoint validates the complete generated report model, so hand-written minimal JSON is intentionally rejected.
Use the app for the positive check: load the demo report → **Server PDF (File_PDF)**.

- A `.pdf` download → File_PDF generated the PDF.
- A printable HTML fallback window → File_PDF was not detected. Install/upload it or set `pdf.file_pdf_path`.

As a negative smoke test, invalid input must be rejected rather than rendered:

```bash
curl -s -X POST https://brig.example.com/api/reports/pdf.php \
  -H 'Content-Type: application/json' \
  -d '{"model":{"narrative":{}}}'
# -> HTTP 400, code invalid_model
```

> File_PDF uses core PDF fonts (Latin-1). Enable `ext-iconv` so UTF-8 text (dashes, arrows, curly quotes)
> is transliterated cleanly; otherwise uncommon characters are dropped. No `gd`/`dom` requirement.

---

## 6. Step 4 — (Optional) Enable MySQL persistence

Report saving is **opt-in in the UI and token-secured** (a random token is shown once; only its SHA-256
hash is stored; records are deleted after expiry during subsequent save/open traffic, default 30 days,
max 90). Saved-report retrieval is a JSON `POST`, so the token is never placed in a URL, browser history
or ordinary query-string logs. The app works with **no database**;
if none is configured, the save panel returns a clear "persistence not configured" message.

### Create the database and user (cPanel)

1. **MySQL Databases** → create database `iliadis_brig`.
2. Create a user `iliadis_brig_user` with a strong password, and add it to the database with All Privileges.
3. Add the user to the database with **All Privileges**.

### Import the schema and seed

In **phpMyAdmin** for that database:
1. Import `database/schema.sql`.
2. Import `database/seed.sql` (120 metrics, 53 relationships, 31 story rules, provider rows, methodology).

> **Upgrading from an earlier version** (schema already imported without the full-model column):
> ```sql
> ALTER TABLE saved_reports ADD COLUMN report_model_json JSON NULL AFTER narrative_json;
> ```

### Tell the API about the database

Put credentials in the **private config outside the web root** (next step). Example:

```php
'db' => [
  'dsn'  => 'mysql:host=localhost;dbname=iliadis_brig;charset=utf8mb4',
  'user' => 'iliadis_brig_user',
  'pass' => 'YOUR_STRONG_PASSWORD',
],
```

### Verify persistence

Use the app for the positive check: generate a report → **Save report to server** → copy the **id** and
**token** → later **Open saved** (top nav) → paste both → the report renders. Without DB configuration the
save panel returns 503 `persistence_disabled`.

The endpoint validates the complete generated report model. As a negative smoke test, incomplete JSON must be
rejected rather than persisted:

```bash
curl -s -X POST https://brig.example.com/api/reports/save.php \
  -H 'Content-Type: application/json' \
  -d '{"model":{"narrative":{},"facts":{}}}'
# -> HTTP 400 invalid_model when persistence is configured; HTTP 503 persistence_disabled otherwise
```

---

## 7. Step 5 — Private configuration (secrets, OUTSIDE the web root)

Copy `private-config.example.php` to `~/brig_private-config/brig.php` (**outside** `public_html`):

```
/home/USER/brig_private-config/brig.php
```

The loader (`api/lib/config.php`) looks for `BRIG_CONFIG_PATH`, then `~/brig_private-config/brig.php`, then `<projectRoot>/private-config/brig.php`, and
`<documentRoot>/../brig_private-config/brig.php`. You can also set the environment variable
`BRIG_CONFIG_PATH` to an absolute path (e.g. via a cPanel PHP-FPM env or `.htaccess` `SetEnv`).

Example `/home/USER/brig_private-config/brig.php`:

```php
<?php
return [
  'db' => [
    'dsn'  => 'mysql:host=localhost;dbname=iliadis_brig;charset=utf8mb4',
    'user' => 'iliadis_brig_user',
    'pass' => '••••••••',
  ],
  'app' => [
    // Required only for detailed /api/health.php diagnostics. BRIG_HEALTH_TOKEN
    // can be used instead so diagnostics remain available if this file is broken.
    'health_token' => 'long-random-value',
  ],
  'governor' => [
    'per_ip_per_minute' => 6,
    'per_ip_reports_per_hour' => 20,
    // Keyed on the redeemed AI session (per token), not the client IP.
    'per_session_ai_regenerations' => 20,
    'report_saves_per_ip_per_hour' => 30,
    'report_pdf_per_ip_per_hour' => 20,
    // Public server-side deterministic analysis endpoint.
    'analysis_per_ip_per_hour' => 60,
    'global_daily_requests' => 300,
  ],
  'pdf' => [
    // Omit to auto-detect File/PDF.php in api/vendor or the PHP include path.
    'file_pdf_path' => null,
  ],
  'providers' => [
    // Enable only providers you are authorised to use. Keys never reach the browser.
    'groq' => ['enabled' => true, 'api_key' => 'gsk_...', 'model' => 'openai/gpt-oss-20b'],
    // 'gemini' => ['enabled' => true, 'api_key' => 'AIza...', 'model' => 'gemini-3.8-flash'],
    // 'cohere' => ['enabled' => true, 'api_key' => '...', 'model' => 'command-a-03-2025'],
  ],
];
```

> Never place API keys or DB passwords in `public_html`, the React bundle, or any committed file.
>
> Detailed health diagnostics are available only with the configured header token:
> `curl -H "X-BRIG-Health-Token: long-random-value" https://brig.example.com/api/health.php`
> The unauthenticated health response intentionally exposes only coarse availability.

---

## 8. Step 6 — (Optional) Enable an AI provider

1. Create a key with Gemini, Groq, Cohere or OpenRouter (server-side).
2. Add it to the `providers` block in your private config with `'enabled' => true` and a valid key.
   You can also set an env var instead of a literal key: `BRIG_GEMINI_KEY`, `BRIG_GROQ_KEY`,
   `BRIG_COHERE_KEY`, `BRIG_OPENROUTER_KEY`.
3. In the app, choose **AI-Assisted** mode (top bar). The AI panel lists enabled providers and shows
   the provider-specific privacy notice before any transmission.
4. Verify:
   ```bash
   curl -s https://brig.example.com/api/llm/providers.php
   ```
   `enabled` is `true` only when the provider is enabled in config and a key is present. `generate.php` validates the complete `ReportFacts` server-side but forwards only the bounded
   executive-writing evidence view; it falls back to the deterministic report on any failure/429.

**OpenRouter** is OpenAI-compatible. Set:
```php
'openrouter' => [
  'enabled' => true,
  'api_key' => 'sk-or-v1-...',
  'model'   => 'openai/gpt-4o-mini',   // any OpenRouter model id
],
```
OpenRouter routes to the downstream model provider, so its data handling depends on that provider.

Re-verify provider terms at deploy time (they change):
- Gemini pricing: https://ai.google.dev/gemini-api/docs/pricing
- Groq data controls: https://console.groq.com/docs/your-data
- Cohere rate limits: https://docs.cohere.com/v1/docs/rate-limits
- OpenRouter privacy: https://openrouter.ai/privacy

---

---

## 8.1 AI access tokens (one-time — required for AI)

AI generation stays disabled until a visitor redeems a **single-use 256-bit access token**:

- The active batch contains 400 single-use tokens. When generated, the plaintext list is written to `ai-access-tokens.txt` — **keep it private and never commit it** (it is git-ignored). Only their SHA-256 hashes ship in the app: `api/lib/ai-tokens-allowed.php` (safe to commit).
- A user enters one token in the AI panel → `POST /api/ai/unlock.php` consumes it (atomic) and returns a short AI session (default TTL 3h) → `POST /api/llm/generate.php` requires that session.
- A used token cannot be reused (HTTP `409 token_used`). Without a session, generation returns HTTP `403 ai_locked`.
- Runtime state (used markers + sessions) is stored privately outside the web root — default `~/brig-ai-tokens/` (override with `ai.token_store_path`).
- To issue a new batch: `node scripts/gen-ai-tokens.mjs` (overwrites the allowed-hash file, so any unused tokens from the previous batch become invalid).
- Redeem attempts are rate-limited per IP (`ai.redeem_per_minute`, default 20/min).

Verify:
```bash
curl -s -X POST https://brig.example.com/api/ai/unlock.php \
  -H 'Content-Type: application/json' -d '{"token":"<one token from ai-access-tokens.txt>"}'
# -> {"ok":true,"session":"<64 hex>","expires_at":"..."}
```

### AI rate limits (HTTP 429) & troubleshooting

The public AI governor enforces four windows: per-IP per minute, per-IP per hour,
per-session regenerations, and a global daily budget. If you see
`429 rate_limited_session`, `429 rate_limited_ip`, or `429 rate_limited_hour`:

- `per_session_ai_regenerations` is keyed on the **redeemed AI session (one per
  token)**, not the client IP, so every token/session has its own allowance.
  Raise it in your private config for heavier testing (default `20`).
- To clear all counters immediately on the host:
  `php api/tools/reset_ratelimit.php` (CLI only; over HTTP it returns 403).
- Counters live in the system temp directory (`…/brig-ratelimit`) and expire on
  their own per each window, so a block lifts automatically.
- Expired AI sessions are removed opportunistically. To sweep the full AI token store and remove
  markers from retired token batches, run `php api/tools/cleanup_ai_tokens.php`. Markers for tokens still
  in the active allow-list are retained, so one-time tokens cannot become reusable.
- The AI panel's success line reports the provider/model actually used
  (e.g. "Enhanced wording from Groq · openai/gpt-oss-20b"); `POST /api/llm/generate.php`
  also returns `X-BRIG-Provider-Requested` / `X-BRIG-Provider-Used` headers so you can
  confirm routing in DevTools → Network.


## 9. Step 7 — Apache, HTTPS and permissions

- **HTTPS:** enable AutoSSL (Let's Encrypt) in cPanel → **SSL/TLS Status**. Force HTTPS is built into
  `dist/.htaccess` (see below) — the host-level "Force HTTPS Redirect" does not need to be enabled.
- **.htaccess:** the root `.htaccess` disables directory listing **and automatic `/dir` → `/dir/`
  redirects** (`DirectorySlash Off`), registers the branded `403/404/500` pages, enforces the
  Cloudflare origin lock (§15), forces HTTPS with a loop-safe minimal-body 301 **placed after the
  origin lock** (CR1 ordering), refuses dotfiles, and blocks `/data`, `/database`, `/scripts`,
  `/tests`, `/private-config`, dotfiles and root-level `*.sql` / `*.example.php` files. `api/.htaccess`
  additionally blocks `/api/lib`, `/api/vendor`, `/api/storage` and `*.json|*.md|*.sql|*.example.php|*.lock`.
- **Security headers (§11 lists the full set):** the root `.htaccess` sets them with `Header always
  set`, so they appear on **every** response — the SPA, static assets, API JSON and the branded
  error documents alike. The set covers Strict-Transport-Security (1 year, includeSubDomains),
  `X-Content-Type-Options`, `X-Frame-Options: DENY` + `frame-ancestors 'none'`, a strict
  Content-Security-Policy, `Cross-Origin-Opener-Policy` / `Cross-Origin-Resource-Policy`,
  `Permissions-Policy`, `Referrer-Policy`, and Set-Cookie hardening (HttpOnly/Secure/SameSite are
  appended to any cookie the origin ever emits). PHP mirrors the non-CSP headers in
  `api/lib/bootstrap.php` for hosts without `mod_headers`; the CSP itself is rendered only by the build
  because it contains deployment-specific style hashes.
- **CSP style hashes:** the CSP ships without `style-src 'unsafe-inline'`. The only inline styles
  on the site — the `<style>` block of each error page and the print stylesheet of the
  printable-PDF fallback (`api/lib/print.css`) — are whitelisted by `sha256` hashes that
  `scripts/render-htaccess.mjs` computes at build time and renders into `dist/.htaccess`
  (placeholder `__BRIG_CSP_STYLE_HASHES__`). Editing any of those files changes its hash — always
  rebuild so `dist/.htaccess` is regenerated, or the styles will be blocked.
- **Certificate validation:** `/.well-known/acme-challenge/` (Let's Encrypt / ACME) and
  `/.well-known/pki-validation/` (HTTP file-based DCV) are explicitly exempt from the origin lock, at
  any path depth, so AutoSSL renewal always works even though the rest of the origin is closed.
- **Error pages:** `ErrorDocument 403/404/500` serve `403.html`, `404.html`, `500.html` — static,
  self-contained, styled like the app, `noindex`, and exempt from the origin lock so Apache can render
  them instead of appending "Additionally, a 403 error was encountered…".
- **Permissions:** folders `755`, files `644`. No world-writable directories needed.

The force-HTTPS rule (already in `dist/.htaccess`) is loop-safe under every Cloudflare SSL mode: it
skips when the origin leg is already TLS (`%{HTTPS}`) and when Cloudflare delivered the visitor
request over TLS (`X-Forwarded-Proto`), so plain-HTTP visitors are redirected exactly once and
direct-to-origin probes are still answered by the origin lock with `403`:

```apache
RewriteCond %{HTTPS} !=on
RewriteCond %{HTTP:X-Forwarded-Proto} !https [NC]
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L,NE]
```

---

## 9.1 Server-side deterministic analysis endpoint

`POST /api/analyse.php` is a real pure-PHP implementation of the deterministic **evidence layer** (the production server does not need Node.js). It validates metric observations against the deployed metric library, then computes trend direction/magnitude, target and tolerance position, persistence, relationship signals, contradictions, observed-signal materiality, evidence confidence, findings, approved display numbers and provenance. It does not call an AI provider and does not persist the request.

The browser remains the default interactive analysis path; this endpoint provides the shared server-side methodology contract for integrations and future server-rendered workflows. Narrative assembly, storyline selection, chart rendering and slide generation remain client-side presentation/report concerns.

Example:

```bash
curl -s -X POST https://brig.example.com/api/analyse.php   -H 'Content-Type: application/json'   -d '{"profile":{"currency":"EUR"},"observations":[{"metric_key":"mttd","current":8,"previous":12,"history":[16],"dataQuality":"high"}]}'
```

A valid response has `ok:true`, `mode:"server_side_deterministic"`, `input_summary`, `trend_results`, `relationship_results`, `contradictions`, `materiality`, `findings`, `confidence` and `approved_numbers`. Unknown metric keys, duplicate metrics, non-numeric values, unexpected observation fields and oversized histories return `400 invalid_analysis_input`. The endpoint is quota-limited by `governor.analysis_per_ip_per_hour` (default 60/hour/IP) and returns `429 rate_limited_analysis` when exhausted.

---

## 10. Step 8 — Verification checklist

| Check | How | Expected |
|-------|-----|----------|
| App loads | open site | Landing page renders |
| API alive | `GET /api/health.php` | `{"ok":true,"db_connected":true/false,...}` without detailed internals |
| Detailed health | `curl -H "X-BRIG-Health-Token: <token>" …/api/health.php` | includes `config_source`, provider key shape and PHP detail |
| Metrics | `GET /api/metrics.php` | `count: 120` |
| Server analysis | `POST /api/analyse.php` with one valid observation | `ok:true`, `mode:"server_side_deterministic"`, populated `trend_results` |
| Relationships | `GET /api/metric-relationships.php` | `count: 53` |
| Story rules | `GET /api/story-rules.php` | `count: 31` |
| Providers | `GET /api/llm/providers.php` | list; `enabled` reflects config |
| Server PDF | `POST /api/reports/pdf.php` | `application/pdf` (File_PDF) or `text/html` fallback |
| Persistence | `POST /api/reports/save.php` | JSON `id`+`token` (or 503 if no DB) |
| Open persisted report | `POST /api/reports/get.php` with JSON `{id,token}` | report JSON; credentials absent from URL |
| Request limits | send an oversized JSON body | `413` with `request_too_large` |
| Demo | click “See Example Report (demo)” | Report renders with counter-signals |
| Determinism | `npm test` (locally) | all tests pass, incl. `security-headers.test.ts` |
| Security headers | `curl -sI https://brig.example.com/ \| grep -iE 'strict-transport\|x-frame\|x-content-type\|content-security\|cross-origin\|permissions-policy'` | every header present |
| Headers on error pages | `curl -sI https://yourdomain.com/this-page-does-not-exist \| grep -i content-security` | CSP present (Header always set) |
| Sub-resource integrity | view source of `/` | `integrity="sha384-…"` on the bundle `<script>`/`<link>` tags |
| No unsafe-inline | `curl -sI https://brig.example.com/ \| grep -i content-security` | `style-src` lists `sha256` hashes, no `'unsafe-inline'` |
| Origin lock — via Cloudflare | `curl -sI https://brig.example.com/` | `200` |
| Origin lock — origin bypassed | `curl -skI --resolve brig.example.com:443:<origin-ip> https://brig.example.com/` | `403` |
| Origin lock — header present | same, plus `-H "X-Origin-Secret: <secret>"` | `200` |
| 403 page | `curl -sk --resolve yourdomain.com:443:<origin-ip> https://yourdomain.com/` (no header) | branded 403 page (site header + footer) |
| 404 page | open `https://yourdomain.com/this-page-does-not-exist` | branded 404 page |
| 500 page | temporarily break a PHP file, then request it | branded 500 page |
| Licence files | open `/LICENSE.txt` and `/THIRD-PARTY-NOTICES.txt` | `200`, plain text |
| Certificate path | open `/.well-known/acme-challenge/<token>` during renewal | not `403` |

---

## 11. Security summary (what is enforced)

- **No secrets in the bundle.** Provider keys and DB credentials are read server-side from a private
  config outside the web root.
- **ReportFacts-only AI.** The proxy sends a minimal evidence payload, separates trusted instructions /
  trusted facts, excludes operational free-text notes, and **validates output** (schema + numeric match to the exact
  deterministic evidence sent to the provider + banned-claim filter). The complete deterministic ReportFacts model remains in BRIG; the provider receives a
  bounded executive-writing view containing up to eight prioritized findings and only their referenced metric
  evidence, plus bounded relationships, contradictions, priorities and actions. Any failure → deterministic fallback.
- **Public AI governor** (per-IP/min, per-IP/hour, per-session, global daily) with atomic file counters,
  429 + `Retry-After`; JSON endpoints enforce configurable application-level body limits.
- **Opt-in persistence**: token shown once, only its hash stored, JSON POST retrieval, deletion after
  expiry, per-IP save limit.
- **Defensive `.htaccess`** (headers, listing off, sensitive folders/files blocked), prepared statements,
  strict input checks, no debug traces.
- **Security headers on every response** (SPA, static assets, API JSON, branded error documents):
  `Strict-Transport-Security` (1 year, `includeSubDomains`), `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: DENY` + `frame-ancestors 'none'`, `Referrer-Policy: no-referrer`,
  `Permissions-Policy`, `Cross-Origin-Opener-Policy` / `Cross-Origin-Resource-Policy: same-origin`,
  and a strict **Content-Security-Policy** (`default-src 'self'`, `object-src 'none'`, `form-action`,
  `base-uri`, `upgrade-insecure-requests`). `style-src` carries **no `'unsafe-inline'`**: the site's
  only inline styles (error-page `<style>` blocks and the print stylesheet) are allowed by build-time
  `sha256` hashes rendered into `dist/.htaccess`.
- **Cookie hardening** — the app sets no cookies, but any `Set-Cookie` the origin ever emits gets
  `HttpOnly; Secure; SameSite=Strict` appended by the web root `.htaccess`, and PHP session-cookie
  defaults are hardened in `api/lib/bootstrap.php`.
- **CORS discipline** — the API only echoes explicitly configured origins (a wildcard is never
  honoured); same-origin callers need no CORS at all.
- **Sub-resource integrity** — `scripts/postbuild-html.mjs` stamps `integrity="sha384-…"` on the
  built bundle tags. Keep Cloudflare **Auto-Minify and Rocket Loader OFF** for this zone: they
  rewrite the JavaScript body and would break the integrity check.
- **Minimal redirect surface** — `DirectorySlash Off` (no directory 301s) and a loop-safe, minimal
  body force-HTTPS 301 placed after the origin lock.
- **Cloudflare origin lock:** every request must carry the `X-Origin-Secret` header that Cloudflare
  injects; the value is rendered into `dist/.htaccess` at build time from a git-ignored file and never
  committed (§15, requirement CR1–CR12). Direct-to-origin requests get `403`.
- **Privacy default:** Private/Deterministic mode does all computation in the browser; no metric data is transmitted automatically.
  A resumable working draft is stored locally in browser `localStorage` and can be removed explicitly. Server save/PDF remains a separately disclosed explicit action.

---

## 12. Updating / regenerating

```bash
# Knowledge base / rules changed?
npm run build:library     # regenerate src/data/metric-library.json
npm run export:seed       # regenerate data/*.json and database/seed.sql
npm run build             # rebuild dist/

# Then re-upload dist/ and data/ (and re-import database/seed.sql if using MySQL).
```

To enable server-side PDF after the fact: install File_PDF (Step 3) or set `pdf.file_pdf_path`.

### Social card (LinkedIn / Open Graph)

`public/img/brig-preview-linkedin.jpg` is the 1200 × 627 px (1.91:1) card referenced by
`og:image` and `twitter:image`. LinkedIn crops link-preview images to 1.91:1, so the
master cover (`pics-sources/BRIG2.jpg`, 3:2) is **recomposed, not cropped**: the
illustration sits on the left, the wordmark / descriptor / tagline / author credit on
the right, both lifted from the master so the original typography is preserved.

```powershell
pwsh -File scripts/make-social-card.ps1                 # ~62 KB JPEG at quality 88
pwsh -File scripts/make-social-card.ps1 -Quality 92     # larger file, same 1200 x 627
```

The 3:2 cover `public/img/brig-preview.jpg` is unchanged and still serves the
landing-page hero, the README and the GitHub social preview.

After deploying, refresh LinkedIn's cached preview with the
[Post Inspector](https://www.linkedin.com/post-inspector/) — LinkedIn caches a page's
card for roughly a week, so an edited `og:image` is not picked up immediately.

---

## 13. Troubleshooting

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Blank app / 404 on assets | `dist/` not uploaded to the right root | upload `dist/` contents to app root |
| **`"An unexpected server error occurred."`** on save/AI | an uncaught PHP exception (most often a **syntax error in the private config**) | query `/api/health.php` with the health-token header — see the next rows |
| `health.php` shows `config_loaded:false` | private config has a **PHP syntax error** or **does not `return` an array** | read detailed `config_error` using `X-BRIG-Health-Token`, then run `php -l ~/brig_private-config/brig.php` and fix it |
| `health.php` returns 500 / blank | PHP version / extension | set PHP 8.3+, enable required extensions |
| AI panel: "backend is not reachable" | `api/llm/providers.php` is erroring — check `/api/health.php` `config_error` | fix config; then confirm `providers_with_keys > 0` |
| `db_connected:false` | DB creds missing/wrong or DB down | set `db` in private config; check DSN/user/password |
| `db_configured:true` but `db_connected:false` | wrong creds, DB not created, or `pdo_mysql` missing | create DB/user, grant privileges, enable `pdo_mysql` |
| Save returns 503 `persistence_disabled` | no DB configured | configure DB (Step 4) |
| Save returns 500 `save_failed` | DB connected but `saved_reports` table missing | import `database/schema.sql` (+ `seed.sql`) |
| Server PDF returns `text/html` | File_PDF not available | install File_PDF (PEAR) or set `pdf.file_pdf_path` |
| PDF text shows `?` for accents/dashes | `ext-iconv` disabled | enable `iconv` in cPanel → Select PHP Version |
| AI panel says unavailable | no provider enabled / key missing | enable a provider with a valid key |
| AI 401 "Invalid API Key" | key is wrong/expired, belongs to another provider, is wrapped in quotes/spaces, or you edited a config file the app doesn't load | use the real key (Groq `gsk_…`, Gemini `AIza…`, OpenRouter `sk-or-…`); query detailed health → `config_source` + `providers[].key_shape_ok` |
| AI 429 `rate_limited_session` | per-session regeneration cap | raise `per_session_ai_regenerations` (default 20) or `php api/tools/reset_ratelimit.php` |
| AI 429 `rate_limited_ip` / `rate_limited_hour` | per-IP governor | wait, or `php api/tools/reset_ratelimit.php`; tune `governor` |
| API 404s under a subfolder | stale frontend build or wrong upload root | API URLs are app-relative; rebuild, upload the complete package, and confirm the app root |
| Unsure which `brig.php` is active | multiple files exist | use `BRIG_CONFIG_PATH` or `~/brig_private-config/brig.php`; repository-root `brig.php` is not loaded and should not contain credentials |
| `.htaccess` 500 | `Header`/`RewriteEngine` unsupported | comment the offending block; most cPanel hosts support both |
| `403 Forbidden` on **every** URL (site was working) | Cloudflare origin lock active but the `X-Origin-Secret` header is missing or mismatched | deploy the CF Request Header Transform Rule, confirm its value matches `private-config/cf-origin-secret.txt`, and confirm you uploaded `dist/.htaccess` (not the repo template) — see §15 |
| Direct origin IP / temporary URL returns `403` | expected — the origin only accepts Cloudflare traffic | test through the Cloudflare hostname, or send `-H "X-Origin-Secret: …"` |
| `npm run build` fails: "Cloudflare origin secret is not configured" | no `private-config/cf-origin-secret.txt` and no `BRIG_CF_ORIGIN_SECRET` | `npm run secret:new` → save the value in Cloudflare **and** the file → rebuild |
| AutoSSL fails / certificate does not renew | `.well-known` challenge blocked | keep the `RewriteCond %{REQUEST_URI} !/\.well-known/` exemption in `.htaccess` |

---

## 14. Cost & limits notes

- The **deterministic product is free to run** — no external calls, no AI cost.
- AI usage is the only variable cost; the governor caps it. Free tiers change — keep provider limits in
  config and re-verify policy links at deploy time. The deterministic report never depends on them.

---

## 15. Cloudflare origin lock (`X-Origin-Secret`)

BRIG is published behind Cloudflare and the origin must only be reachable **through** Cloudflare.
The deployed `.htaccess` refuses (`403`) every request that does not carry the shared secret header
that Cloudflare injects. This is an always-on requirement — see
`requirements/Cloudflare_Origin_Restriction_Requirement.md` (CR1–CR12).

### 15.1 How the secret stays out of GitHub

Apache cannot include another file from `.htaccess`, so the *deployed* file must contain the literal
value. The repository only ever stores a **placeholder**:

```apache
RewriteCond %{HTTP:X-Origin-Secret} !^__BRIG_CF_ORIGIN_SECRET__$
RewriteRule ^ - [F,L]
```

`npm run build` runs `scripts/render-htaccess.mjs` after Vite, which:

1. reads the secret from `BRIG_CF_ORIGIN_SECRET`, or else `private-config/cf-origin-secret.txt`;
2. validates it against `^[A-Za-z0-9_-]{32,128}$`;
3. writes `dist/.htaccess` with the placeholder replaced (value never echoed to the console);
4. **fails the build** if the secret is missing/invalid or the placeholder survives.

`dist/` and `private-config/` are git-ignored, so the value never reaches the repository. `api/.htaccess`
intentionally contains no secret — the root `.htaccess` already applies to `/api/**`.

### 15.2 One-time setup

1. Generate a secret:
   ```bash
   npm run secret:new      # prints 43 chars from [A-Za-z0-9_-]
   ```
2. Store it locally, one line, no quotes, no trailing space:
   ```
   private-config/cf-origin-secret.txt
   ```
   (or export `BRIG_CF_ORIGIN_SECRET` on the build machine / CI).
3. In the Cloudflare dashboard: **Rules → Overview → Create rule → Request Header Transform Rule**
   - Rule name: `BRIG origin secret`
   - When incoming requests match: **All incoming requests**
   - Modify request header: **Set static** → name `X-Origin-Secret`, value = the secret
   - **Deploy**
   Transform Rules are available on every plan (Free plan: up to 10 active rules).

### 15.3 Deploy

```bash
npm run build     # dist/ + rendered dist/.htaccess
```

Upload the **contents of `dist/`**, including `dist/.htaccess`, to the app web root. Uploading the
repository-root `.htaccess` (the template) is a mistake: the placeholder never matches, so every URL
returns `403`. That is deliberate — fail-closed and loud, never silently unprotected.

### 15.4 Verify

```bash
# 1. Through Cloudflare — should be 200
curl -sI https://brig.example.com/ | head -n 1

# 2. Straight to the origin — should be 403
SECRET="$(cat private-config/cf-origin-secret.txt)"
curl -skI --resolve brig.example.com:443:<origin-ip> https://brig.example.com/ | head -n 1

# 3. Straight to the origin with the header — should be 200
curl -skI --resolve yourdomain.com:443:<origin-ip> \
  -H "X-Origin-Secret: $SECRET" https://brig.example.com/ | head -n 1

# 4. Nothing secret was committed
git grep -F "$SECRET" || echo "clean: secret not in the repository"
```

### 15.5 Rotating the secret

1. `npm run secret:new` → copy the new value.
2. Cloudflare → the transform rule → update the `X-Origin-Secret` value → **Deploy**.
3. Replace the contents of `private-config/cf-origin-secret.txt`.
4. `npm run build` → upload `dist/.htaccess`.

No source change is required; a mismatch between edge and origin makes the site return `403` on every
URL (see the troubleshooting table in §13).

### 15.6 Caveats

- **Certificate validation is exempt.** `RewriteCond %{REQUEST_URI} /\.well-known/` lets cPanel
  AutoSSL fetch `/.well-known/acme-challenge/…` (Let's Encrypt/ACME) and
  `/.well-known/pki-validation/…` (HTTP DCV) directly from the origin. Those tokens are public and
  single-use; without the exemption, renewal fails and the certificate eventually expires.
- **Anything else hitting the origin now gets `403`:** uptime monitors, cron jobs that call the site
  over HTTP, cPanel preview/temporary URLs, and crawlers that resolved the origin IP. Give those the
  header or point them at the Cloudflare hostname.
- **The secret is a shared static value on the origin.** It is a cheap, reliable gate — not proof of
  origin. Combine it with Cloudflare **Authenticated Origin Pulls** (mTLS, all plans), a Cloudflare IP
  allowlist, and keeping the origin IP out of public DNS history.
- **No `<IfModule mod_rewrite.c>` wrapper** around this block: with the wrapper, a host lacking
  `mod_rewrite` would silently serve the origin unprotected. Unwrapped, Apache errors instead.

---

## 16. Licensing and third-party notices

BRIG is licensed **Apache-2.0** (`LICENSE`). The built application also contains third-party code under
MIT, ISC and Zlib licences, so the deployment is a *distribution* and must carry the attribution
notices and licence texts.

### 16.1 What ships

| File (repo) | Deployed as | Purpose |
|-------------|-------------|---------|
| `LICENSE` | `/LICENSE.txt` | Full Apache-2.0 text — every recipient must get a copy |
| `NOTICE` | *(repo only)* | Copyright statement + pointer to the third-party notices |
| `THIRD-PARTY-NOTICES.md` | `/THIRD-PARTY-NOTICES.txt` | Component inventory + MIT/ISC/Zlib texts |

`npm run build` copies both deployed files via `scripts/copy-legal-notices.mjs` (part of `postbuild`)
and fails if either source file is missing. The site footer links to both, and the branded error pages
link to them too.

### 16.2 Why a notices file is required

The MIT, ISC and Zlib licences all require their copyright and permission notices to accompany copies
of the software. Vite minifies the bundle, which strips most source comments — so the notices have to
be shipped as a separate document that users can actually open. Apache-2.0 additionally requires a copy
of the licence itself, and requires you to keep third-party notices intact (you must not relicense
bundled MIT code).

### 16.3 When you add or upgrade a dependency

1. `npm ls --omit=dev --all` and compare with section 1 of `THIRD-PARTY-NOTICES.md`.
2. Add/refresh the row: name, version, SPDX licence, copyright holder.
3. If the licence is not MIT/ISC/Zlib/Apache-2.0 (e.g. GPL, LGPL, AGPL, SSPL, Commons Clause), stop:
   check whether you are willing to accept its terms before shipping. Prefer a permissive alternative.
4. Rebuild and confirm `/THIRD-PARTY-NOTICES.txt` reflects the change.
5. Keep `package.json` `"license": "Apache-2.0"` accurate.

### 16.4 Non-software obligations

- **Optional File_PDF** (PEAR, PHP License 3.01): if you copy `File/PDF.php` into `api/vendor/`, ship
  its licence header too. Not distributing it avoids the question entirely.
- **Cloudflare, and the AI providers** (Gemini, Groq, Cohere, OpenRouter) are services, not bundled
  software: their terms of service apply, and the provider privacy classes/policy links remain
  configuration (`private-config`), never hard-coded claims.
- **Data and imagery**: the metric library, story rules and report templates are original to BRIG. Do
  not paste third-party charts, frameworks or screenshots into the app or docs without their notices.
- **Trademarks**: Apache-2.0 grants no trademark rights. Do not imply endorsement by any provider whose
  API BRIG can call.





