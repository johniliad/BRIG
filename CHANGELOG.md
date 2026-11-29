# Changelog

## Unreleased

### Added
- Implemented `POST /api/analyse.php` as a pure-PHP deterministic evidence-analysis endpoint. It validates strict observation input and computes trends, relationships, contradictions, findings, materiality, confidence, approved display numbers and provenance without Node.js, AI calls or persistence.
- Added cross-runtime regression coverage comparing the PHP evidence layer with the TypeScript engine over the complete demo fixture.
- Added documentation-consistency regression tests covering knowledge-base counts, deployment-package documentation, AI evidence-boundary wording, legal links, `/about` routing and sitemap freshness.
- Added server-side report-model validation, stricter AI evidence-boundary validation, provider governance enforcement, health-detail token protection, Cloudflare origin-lock packaging checks, CI quality gates and additional secret/request-limit regression coverage.
- Browser draft autosave/restore, CSV metric import/export, provenance capture, completeness summaries,
  grouped data entry, deep-linkable hash routes, an application error boundary and richer export status.
- Editable Board-report narrative sections whose wording is consistently used by JSON, PDF, PPTX and
  saved-report persistence.
- Application-level JSON request limits, AI token-store cleanup tooling and regression tests for API
  contracts, concurrent rate counters, cleanup behavior and workflow services.
- Explicit metric data status, conditional analytical requirements, comparison-missing reasons, two-sided
  target/tolerance support and evidence-aware regression tests.

### Fixed
- Corrected documentation and in-app privacy wording: deterministic analysis transmits no metric data automatically, while a resumable working draft is stored locally in browser storage and can be removed explicitly; explicit server save/PDF actions are disclosed separately.
- Corrected documentation for the server analysis endpoint, PHP extension requirements, deployment artifact contents, AI free-text handling, numeric-output validation wording, error-page licence links, domain-root deployment constraints, local-browser draft persistence, requirements/plan implementation status, and LLM-caching status.
- Selecting the first metric no longer triggers the application error boundary. The local-draft timestamp formatter
  used an invalid `Intl.DateTimeFormat` option combination (`dateStyle`/`timeStyle` with `timeZoneName`). Timestamp
  formatting now uses compatible explicit fields and fails safely to ISO output.
- Reloading or bookmarking `/about` now resolves to the About view when the deployment rewrite serves `index.html`; other application routes remain hash-based.

### Changed
- Saved-report retrieval now accepts credentials in a JSON `POST` body instead of URL query parameters.
- File-based rate-limit counters now use a single locked read-modify-write transaction.
- Expired saved reports are physically deleted during save/open traffic; expired AI sessions and retired
  token-batch markers are cleaned up safely.
- PPTX generation is lazy-loaded and export filenames follow `CISO_Board_Report_<period>.<ext>`.
- Analytical methodology is now version 2.0.0: stable inherent importance, rule-based observed signal strength
  and evidence confidence are separate. Missing evidence contributes zero; current-only metrics remain
  descriptive and cannot become positive/concern findings.
- Confidence now measures completeness over all selected applicable metrics, comparison coverage, median
  history depth, data quality and provenance. Demo history no longer structurally duplicates the previous period.
- Profile and entry fields now state whether they affect findings, confidence, formatting, narrative framing or
  report metadata. Required analytical fields block review until resolved.
- The reporting-period label remains mandatory, while the comparison-period label is required only when comparison
  values are supplied; current-position-only reports no longer display a fictional previous period.
- Optional earlier history and sourced benchmark context are now available in the UI and CSV. History affects
  persistence/confidence; benchmark context is explicitly non-analytical in methodology 2.0.
- Saved reports and JSON exports now carry schema/application versions and compatible older reports are normalized
  before display. AI-reworded Board actions retain deterministic category, rationale, priority and metric mapping.
- Confidence de-duplicates overlapping relationship support by metric pair; storyline ties use supporting evidence
  strength after governed rule priority. Descriptive current-only values remain visible as KPI tiles without being
  promoted into findings.
- Bumped the visible client build identifier to `2026-11-29.2`.

### Security / operations
- Confirmed the repository-root `brig.php` is not a supported config location and is not needed. Use
  `BRIG_CONFIG_PATH`, `~/brig_private-config/brig.php`, or `private-config/brig.php` instead.
- Root `.htaccess` now also denies direct access to SQL dumps and example private-configuration files if they are accidentally uploaded, and sets `Referrer-Policy: no-referrer` consistently with the documented header set.

## 2026-11-26 — LinkedIn-ready social card

- Added `public/img/brig-preview-linkedin.jpg`, a **1200 × 627 px (1.91:1)** social card generated by
  `scripts/make-social-card.ps1`. LinkedIn centre-crops link previews to 1.91:1, which cut the tagline
  and the author credit off the 3:2 brand cover; the new card recomposes the master artwork
  (illustration left, wordmark / descriptor / tagline / credit right) instead of cropping it.
- `og:image`, `og:image:width`, `og:image:height`, `og:image:secure_url`, `og:image:alt` and
  `twitter:image` / `twitter:image:alt` now reference the landscape card, so the preview renders
  uncropped in a LinkedIn post. `twitter:card` stays `summary_large_image`.
- The 3:2 brand cover `public/img/brig-preview.jpg` is unchanged: the landing-page hero, the README and
  the GitHub social preview keep using it.
- The deployment guide (§12) documents regenerating the card and refreshing LinkedIn's cached preview
  with the Post Inspector.

## 2026-11-21 — Bounded AI wording payload

- Reduced the provider prompt to a bounded executive-writing evidence view: up to eight prioritized findings, their referenced metrics/numbers, and bounded relationships, contradictions, priorities and actions.
- Kept the complete deterministic `ReportFacts` model in BRIG while preventing AI prompt size and provider cost from growing with every selected metric.
- Aligned AI numeric-output validation with the exact compact evidence sent to the provider.
- Added regression coverage proving a full-size report remains below the configured 6,000-token AI input budget.
- Bumped the visible client build identifier to `2026-11-21.3`.

## 2026-11-21 — Demo validation correction

- Added the required fictional business context to the context-dependent cyber-budget demo metric.
- Added a regression test requiring every bundled demo observation to pass the same mandatory validation used by the manual workflow.
- Bumped the visible client build identifier to `2026-11-21.2`.

All notable changes to BRIG — CISO Board Reporting Intelligence Generator.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versioning follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.2] — 2026-11-16

### Changed

- The homepage brand-cover image now renders at **308 px** (a 65% reduction from the previous
  880 px cap), centered under the hero with its caption aligned. The asset itself is unchanged —
  the 1600×1067 source keeps the social card (`og:image`) and the GitHub social preview at full
  quality.

## [1.1.1] — 2026-11-16

### Security

Remediates the OWASP ZAP baseline findings (HSTS, CSP, X-Content-Type-Options, anti-clickjacking,
cookie flags, cross-domain configuration, sub-resource integrity, redirect bodies):

- **Strict-Transport-Security** — `max-age=31536000; includeSubDomains` on every response
  (`Header always set` in the web root `.htaccess`; mirrored in `api/lib/bootstrap.php`), plus a
  loop-safe force-HTTPS 301 with a minimal body, placed **after** the origin lock (CR1 ordering).
- **Content Security Policy everywhere** — one strict site-wide policy on all responses (SPA,
  static assets, API JSON, branded error documents): `default-src 'self'` as the fallback for every
  fetch-style directive, `object-src 'none'`, `frame-src 'self'`, `base-uri`/`form-action 'self'`,
  `frame-ancestors 'none'` (+ `X-Frame-Options: DENY`), `upgrade-insecure-requests`.
- **CSP without `style-src 'unsafe-inline'`** — the error-page `<style>` blocks and the print
  stylesheet are whitelisted by **build-time sha256 hashes** (`scripts/render-htaccess.mjs` renders
  `__BRIG_CSP_STYLE_HASHES__` into `dist/.htaccess`). The printable-PDF fallback was refactored to
  be CSP-clean: its CSS moved to `api/lib/print.css`, the banner/subtitle style attributes became
  classes, and the bar chart is now an inline SVG (widths are SVG geometry attributes, which CSP
  does not restrict — the printable window inherits the SPA's CSP because it is filled with
  `document.write`).
- **X-Content-Type-Options & anti-clickjacking on every response** — the header block moved from
  `Header set` (2xx only) to `Header always set`, so the branded error documents and Apache-level
  404/403 responses carry them too.
- **Cookie hardening** — any `Set-Cookie` emitted by the origin gets missing flags appended
  (`HttpOnly`, `Secure`, `SameSite=Strict`) via conditional `Header always edit` rules; PHP session
  cookie defaults hardened (`cookie_httponly`, `cookie_secure`, `cookie_samesite`,
  `use_strict_mode`).
- **Cross-domain configuration** — the API never echoes `*` or unlisted `Origin` values, and
  `Cross-Origin-Opener-Policy` / `Cross-Origin-Resource-Policy: same-origin` are sent on every
  response.
- **Sub-resource integrity** — `scripts/postbuild-html.mjs` stamps `integrity="sha384-…"` on the
  built bundle `<script>`/`<link>` tags (Cloudflare Auto-Minify/Rocket Loader must stay off).
- **Big-redirect surface removed** — `DirectorySlash Off` stops `/dir` → `/dir/` 301 responses.
- **API hardening order fix** — `brig_apply_headers()` now sends all static security headers
  before touching the config, so even a broken private-config cannot strip them; the CORS block
  is isolated in a try/catch, and `api/reports/pdf.php` sends the header set too.

### Changed

- `api/.htaccess` no longer repeats the shared security headers (the web root `.htaccess` already
  applies to `/api` as a subdirectory); it keeps only the API-specific `X-Robots-Tag`.
- `api/lib/print.css` is new and must stay byte-identical to the `<style>` block embedded by
  `api/lib/pdf_template.php` (the build hashes its exact bytes).
- Deployment guide §9–§11 document the new headers, the CSP hash workflow and verification steps.
- New regression test `tests/security-headers.test.ts`.
- README gains **About / So what? / Methodology** sections, and a `SECURITY.md` security policy
  (supported versions, reporting channel, response targets, safe harbour, scope) is added.
- **Shared brand cover** (`pics-sources/BRIG2.jpg|png|webp`) used consistently everywhere: the README
  hero image, the landing-page hero figure, the social card (`og:image` / `twitter:image`, with the
  card upgraded to `summary_large_image`) and the GitHub social preview. The single web-ready asset
  is `public/img/brig-preview.jpg` (1600×1067 JPEG, ~162 KB, derived from `pics-sources/BRIG2.jpg`),
  served at `/img/brig-preview.jpg`.

## [1.1.0] — 2026-11-14

### Added

- **Cloudflare origin lock.** The web root `.htaccess` refuses (`403`) every request that does not
  carry the `X-Origin-Secret` header injected by Cloudflare, so the origin cannot be reached by
  bypassing the CDN. Fail-closed: the block is not wrapped in `<IfModule>`, so a host without
  `mod_rewrite` errors instead of silently serving the origin unprotected.
- **Build-time secret injection.** `.htaccess` is now a tracked template holding
  `__BRIG_CF_ORIGIN_SECRET__`; `npm run build` renders `dist/.htaccess` with the real value read from
  `private-config/cf-origin-secret.txt` (git-ignored) or `BRIG_CF_ORIGIN_SECRET`. The build fails when
  the secret is missing, malformed, or the placeholder survives.
- **`npm run secret:new`** — generates a compliant 32-byte base64url secret.
- **`npm run deploy:package`** — assembles `deploy/` (the exact upload set for cPanel) and prints a file
  manifest; refuses to package an incomplete build or an unrendered `.htaccess`.
- **Branded error pages** — `403.html`, `404.html`, `500.html`, self-contained and styled with the
  application's palette, typography, brand mark, header and footer; wired through `ErrorDocument` and
  exempt from the origin lock so they always render.
- **Licensing and attribution** — `NOTICE`, `THIRD-PARTY-NOTICES.md` (component inventory plus full
  MIT, ISC and Zlib texts), `"license": "Apache-2.0"` and `"author"` in `package.json`, and
  `scripts/copy-legal-notices.mjs`, which deploys `/LICENSE.txt` and `/THIRD-PARTY-NOTICES.txt` with
  every build.
- **Documentation** — deployment guide §15 (origin lock runbook: setup, deploy, verify, rotate) and
  §16 (licensing); README sections for both.

### Changed

- `.htaccess` in the repository is a **template**; the deployable file is the generated
  `dist/.htaccess`. Uploading the template is fail-closed and obviously wrong (403 site-wide).
- The footer links to `Third-party notices` and `License`.
- Deployment steps upload the packaged `deploy/` contents and note that dotfiles must be included.

### Security

- Direct-to-origin requests (IP, temporary URL, stale DNS) now return `403`.
- Dotfiles are refused at the web root, so the `.htaccess` holding the secret can never be served.
- `/.well-known/acme-challenge/` and `/.well-known/pki-validation/` stay exempt from the lock so
  cPanel AutoSSL / HTTP DCV renewal keeps working.

### Fixed

- Reloading or bookmarking `/about` no longer falls through to a 404: it is served from `index.html`.

### Notes

- `requirements/` remains local-only (git-ignored); the always-on requirements are captured there
  (CR1–CR14 for the origin lock and error pages, LR1–LR6 for licensing).
- Optional PEAR `File_PDF` is documented as a non-distributed server component.

## [1.0.0] — 2026-11-08

- Initial release: 120-metric knowledge base, deterministic CISO intelligence engine, board report with
  charts, PDF/PowerPoint/JSON export, optional token-gated AI wording layer, PHP API for cPanel.
