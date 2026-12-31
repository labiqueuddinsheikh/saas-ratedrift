<p align="center">
  <img src="public/assets/img/logo.svg" alt="RateDrift Logo" width="164" height="52" />
</p>

<h1 align="center">RateDrift</h1>

<p align="center"><strong>Audit the date. Expose the spread.</strong></p>

<p align="center">
  Date-aware official central bank FX slippage auditing, multi-currency invoice ledgers, live rate resilience monitoring, and EU/UK client VAT pre-checks built with zero-dependency PHP 8.2+ and MySQL/MariaDB.
</p>

---

## Problem & Verified Evidence

International freelancers, contractors, boutique agencies, and self-hosted finance teams routinely lose margin and face tax-reconciliation discrepancies because invoicing and bookkeeping tools tend to store only **one global current exchange rate** per currency and rely on brittle single-source sync jobs. When invoices are back-dated or quarter-end books are closed, apps silently apply today's rate instead of the official central bank fixing for the exact transaction date — and comparing invoice value on the issue date against the actual bank or payment-processor deposit weeks later obscures real FX drift alongside 2–5% hidden conversion spreads.

**Verified real-world reports:**

- **Primary source:** [firefly-iii/firefly-iii#13003](https://github.com/firefly-iii/firefly-iii/issues/13003) — reported by `@Toshik1978` (*"Firefly stopped sync exchange rates"*)
- **Corroborating source:** [invoiceninja/invoiceninja#12085](https://github.com/invoiceninja/invoiceninja/issues/12085) (moved to Discussions `#13270`) — *"Feature request: date-aware historical exchange rates (not just a single global 'current' rate)"*

---

## Live Walkthrough Video & Screenshots

### Walkthrough Video

Watch the end-to-end live walkthrough covering the home auditor, weekend rollback calculation, shareable receipt, 180-day Frankfurter chart with 5-source health table, EU VIES VAT check, invoice ledger modal, and mobile layout:

- **[Watch `demo.mp4` (`_docs/demo/demo.mp4`)](_docs/demo/demo.mp4)** — `46.2 s` · `1280×720` H.264 (`yuv420p`) · `1.69 MB` (`462` frames @ 10 fps)

### Screenshots

#### 1. Hero & Live FX Slippage Auditor (Desktop `1440×900`)
![RateDrift home desktop with floating navigation, FX Slippage Auditor workbench, and 5-tile live reference strip](_docs/screenshots/01-home-desktop.png)

#### 2. Weekend-Rollback Audit Breakdown (Desktop `1440×900`)
![Live EUR to USD audit result separating tax-basis value, market FX drift, and hidden processor spread with prior business day badge](_docs/screenshots/02-home-audit-result.png)

#### 3. Shareable & Printable FX Audit Statement (`/receipt/{token}`)
![Read-only shareable FX audit statement with flush-left RateDrift logo, dual central bank fixing cards, and proportion bar](_docs/screenshots/03-receipt-desktop.png)

#### 4. Editorial Tagline Reveal & 5-Source Resilience Panel
![Word-by-word tagline reveal section and five healthy HTTP 200 FX data source cards](_docs/screenshots/04-home-tagline-sources.png)

#### 5. Multi-Currency Invoice Ledger (`/ledger`)
![Multi-currency tax-period invoice ledger with KPI summary tiles, filters, and persisted open and paid invoice rows](_docs/screenshots/05-ledger-desktop.png)

#### 6. Live Pair Monitor & 180-Day Historical Chart (`/rates`)
![Live 180-day Frankfurter historical rate chart with 128 business-day data points, high/low guides, and hover tooltip](_docs/screenshots/06-rates-desktop.png)

#### 7. EU / UK Client VAT Pre-Check (`/vat-check`)
![Live European Commission VIES verification result for IE6388047V with 24-hour cache notice, honest consultation ID note, and persisted log](_docs/screenshots/07-vat-check-desktop.png)

#### 8. Mobile Responsive Layout (`390×844`)
![RateDrift mobile view at 390x844 showing header menu toggle, hero copy, proof strip, and top of auditor workbench with zero horizontal overflow](_docs/screenshots/08-mobile-home.png)

---

## Key Features

RateDrift ships **5 core modules** plus essential legal/error pages (`/privacy`, `/terms`, custom `/404`) with **zero dummy seed rows**:

1. **Date-Aware FX Slippage Auditor & Shareable Receipt (`/`, `/receipt/{token}`)**
   - Works immediately without forced signup on the home page.
   - Fetches exact historical rates for both **invoice issue date** and **payment/settlement date** (automatically rolling weekends and bank holidays back to the preceding official business day with clear labeling).
   - Separates invoice-date tax basis, official market FX drift gain/loss, and bank/processor spread (amount, percentage, and annualized cost).
   - Saves immutable, unguessable hex-token shareable audit receipts with printable CSS layout (`@media print`).

2. **Multi-Currency Invoice Ledger & Formula-Safe CSV Export (`/ledger`)**
   - Full CRUD MySQL persistence (create, edit, filter by year/quarter/status/currency, mark paid, two-step delete) with CSRF validation.
   - Tax-period KPI rollups: invoiced home basis, realized FX gain/loss, total processor spreads, average spread percentage, and open receivables mark-to-market delta.
   - Clean empty state pointing directly to the live calculator — no fake demo invoices auto-inserted.
   - Accountant CSV export (`/api/ledger/export`) with UTF-8 BOM, source citation columns, and formula-injection neutralization.

3. **Live Pair Monitor, 30d–365d Historical Chart & 5-Source Health (`/rates`)**
   - Interactive SVG historical chart (`30d`, `90d`, `180d`, `365d`) backed by Frankfurter range endpoints and immutable per-day MySQL caching, showing period high, low, median, delta, and hover tooltip.
   - Side-by-side live health, HTTP status, latency, effective publication date, and cross-source variance across **Frankfurter (ECB)**, **ECB Direct XML**, **VATComply**, **Czech National Bank (CNB)**, and **fawazahmed0 currency-api** (plus Cloudflare Pages mirror).
   - Saved target-rate watchlist alerts in MySQL flagging threshold crossings.

4. **EU / UK Client VAT Pre-Check (`/vat-check`)**
   - Validates EU member state VAT IDs (plus `XI`) live against the **Official European Commission VIES REST API**, failing over to **VATComply** and quota-capped **CheckVAT**.
   - Persists timestamped audit logs (`checked_at`, legal entity name, registered address, validity status, consultation ID when issued) in MySQL.
   - Clearly differentiates `valid`, `invalid`, `unavailable` (upstream busy), and UK (`GB`) `format_only` check-digit validations.

5. **Optional Workspace Auth & Settings (`/auth`, `/settings`)**
   - Low-friction optional accounts (`password_hash` / `password_verify` / `password_needs_rehash`, session regeneration, guest-to-user transaction migration on login/register).
   - Configurable default home/tax currency, fiscal year start month, preferred central bank source, cache freshness inspection, and manual live feed refresh.

---

## Verified Real Data Sources & Failover Chain

**External API Auth Status:** `NO_KEY_REQUIRED` — 100% free, keyless, HTTPS-only, commercial-safe public data feeds. Zero hardcoded or dummy fallback rates are ever returned.

| Chain / Purpose | Priority | Provider & Endpoint | Cache Strategy |
| --- | :---: | --- | --- |
| **ECB Official FX** (30 ISO codes) | 1 | [Frankfurter v1](https://api.frankfurter.dev/v1/latest) (`/v1/latest`, `/v1/{date}`, `/v1/{start}..{end}`, `/v1/currencies`) | Latest `6h` · Past dates **immutable** · Currencies `7d` |
| **ECB Official FX** (fallback #1) | 2 | [ECB Direct XML](https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml) & `eurofxref-hist-90d.xml` | `6h` (parsed safely with `LIBXML_NONET \| LIBXML_NOCDATA`) |
| **ECB Official FX** (fallback #2) | 3 | [VATComply Rates](https://api.vatcomply.com/rates?base=EUR) | `6h` (latest ECB mirror) |
| **Extended Global FX** (340+ codes incl. `PKR`, `INR`, `AED`, `SAR`) | 1 | [fawazahmed0 currency-api (jsDelivr CDN)](https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/eur.json) | Latest `6h` · Past dates **immutable** |
| **Extended Global FX** (mirror) | 2 | Cloudflare Pages mirror (`latest.currency-api.pages.dev` / `{date}.currency-api.pages.dev`) | Latest `6h` · Past dates **immutable** |
| **Central Bank Cross-Check** | Cross-check | [Czech National Bank (CNB)](https://www.cnb.cz/en/financial-markets/foreign-exchange-market/central-bank-exchange-rate-fixing/central-bank-exchange-rate-fixing/daily.txt) (`Amount`-normalized) | Latest `12h` · Past dates **immutable** |
| **EU VAT Verification** | 1 | [Official EC VIES REST API](https://ec.europa.eu/taxation_customs/vies/rest-api/ms/IE/vat/6388047V) | Valid/invalid `24h` · Transient error `<= 2m` |
| **EU VAT Verification** (fallback #1) | 2 | [VATComply VAT API](https://api.vatcomply.com/vat?vat_number=IE6388047V) | `24h` |
| **EU VAT / UK Format** (fallback #2) | 3 | [CheckVAT](https://checkvatnumber.co.uk/api/v1/format/GB123456789) (`/check/` capped locally at `18/hr` inside the `20/hr/IP` free tier; `/format/` for `GB`) | Live `24h` · Format `7d` |

> **Graceful degradation:** If all upstream feeds fail transiently, RateDrift serves the last verified real MySQL snapshot marked `stale: true` with exact `effective_date` and `fetched_at` UTC timestamps (or HTTP `503` if the cache is empty).  
> **Source transparency:** Market composite rates (`fawazahmed0`) are always badged separately from official ECB fixings.

**Explicitly rejected sources (not used):**
- `allratestoday.com` — returned HTTP `401` requiring a paid Bearer API key.
- `api.quotelinks.com` — Terms of Service restrict usage to non-commercial personal use without redistribution.

Full contract and live-tested payloads are documented in [`_docs/API_CONTRACT.md`](_docs/API_CONTRACT.md) and [`_docs/BACKEND_API_ROUTES.md`](_docs/BACKEND_API_ROUTES.md).

---

## Security Posture

- **SQL Injection Defense:** 100% PDO native prepared statements (`ATTR_EMULATE_PREPARES => false`, `ATTR_ERRMODE => ERRMODE_EXCEPTION`), escaped `LIKE` wildcards.
- **Strict CSP & XSS Defense:** `script-src 'self'`, `style-src 'self' https://fonts.googleapis.com` — zero inline `<script>` execution, zero inline `style=` or `on*=` handlers; HTML escaped with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`; safe DOM creation via `textContent` / `createElement`.
- **CSRF & Cookies:** `hash_equals()` CSRF verification on all state-changing endpoints (`X-CSRF-Token` or `_csrf`), token rotation on auth transitions, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `Secure` on HTTPS.
- **Owner & Guest Isolation:** Strict `user_id` scoping for authenticated users and random 64-char hex `session_key` scoping for anonymous guests (zero cross-visitor data leakage). Public share receipts expose only explicitly shared snapshot fields via `[a-f0-9]{32,64}` tokens.
- **SSRF & XXE Protection:** `src/HttpClient.php` enforces HTTPS-only, native CA TLS verification, `<= 8s` timeout, `<= 2 MB` payload cap, strict host/path allowlist, `Content-Type` allowlist, and manual per-hop redirect validation (`CURLOPT_FOLLOWLOCATION => false`). ECB XML rejects `<!DOCTYPE`/`<!ENTITY` and parses with `LIBXML_NONET | LIBXML_NOCDATA`.
- **Rate Limiting & Quota Guards:** MySQL-backed atomic fixed-window limiter (`src/RateLimiter.php`) returns HTTP `429` + `Retry-After` on auth, refresh, VAT, and receipt-save endpoints; CheckVAT local quota counts both `vat_check` and `vat_format` calls.
- **Export & Dev-Server Hardening:** CSV export neutralizes formula triggers (`=`, `+`, `-`, `@`, `\t`, `\r`, `\f`, `|`). `router.php` blocks null bytes, raw/encoded backslashes (`%5c`/`%255c`), dotfiles, and dangerous extensions (`.php`, `.env`, `.sql`, `.lock`), confining `/assets/` strictly via `realpath()`.

---

## Tech Stack

- **Backend:** PHP `8.2+` (zero Composer dependencies, zero frameworks)
- **Database:** MySQL `8.0+` or MariaDB `10.4+` (`utf8mb4_unicode_ci`, 10 tables via PDO)
- **Frontend:** Vanilla JS (ES modules/IIFE, zero npm runtime dependencies) + custom CSS design tokens
- **Design System:** *Editorial Swiss Treasury Ledger* (`#F7F7F2` chalk canvas, `#164E3B` sovereign deep pine, `#9A6700` burnished brass, `Manrope` + `Geist Mono` tabular numbers — see [`_docs/BRAND_SYSTEM.md`](_docs/BRAND_SYSTEM.md))
- **Deployment:** Apache (`php:8.2-apache`), Docker Compose, Render Blueprint, Railway config, or cPanel / XAMPP web installer

---

## 1-Click / Fast Deployment

### Option A — Docker Compose (1 Command)

```bash
cp .env.example .env
# Edit .env with a generated 64-char hex APP_KEY and strong DB passwords
docker compose up -d
```

Starts PHP 8.2 + Apache (`http://127.0.0.1:8080`) and MySQL 8.0 with automatic schema import (`database/schema.sql`). Check readiness at `/health.php`.

### Option B — Render / Railway

- **Render:** Connect this GitHub repo to Render; `render.yaml` auto-configures the Docker web service, generates `APP_KEY`, sets `AUTO_MIGRATE=true`, and wires `/health.php`. Supply `APP_URL`, `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` from your MySQL 8 / MariaDB 10.4+ database.
- **Railway:** Connect this GitHub repo; `railway.json` builds from `Dockerfile` with `/health.php` readiness checks. Attach a Railway MySQL service (`docker-entrypoint.sh` maps `MYSQL*` environment variables automatically if `DB_*` are unset) and set `AUTO_MIGRATE=true`.

### Option C — cPanel / Shared Hosting / XAMPP

1. Upload the repository files to your host.
2. Point the domain **DocumentRoot** to the `/public` directory (root `.htaccess` blocks direct access to `src/`, `config/`, `database/`, `templates/`, and `_docs/` if hosted under a shared parent folder).
3. Create an empty MySQL `8.0+` / MariaDB `10.4+` database (`utf8mb4_unicode_ci`).
4. Open `/install.php` in your browser to validate extensions, import the schema, generate `APP_KEY`, write `.env` (`0600`), and lock the installer with `config/installed.lock` (`0640`).

---

## Environment Variables

Matches [`.env.example`](.env.example). **Zero external API keys (`NO_KEY_REQUIRED`) and zero real secrets are committed.**

| Variable | Default (`.env.example`) | Description |
| --- | --- | --- |
| `APP_NAME` | `RateDrift` | Display application name |
| `APP_ENV` | `production` | Runtime environment (`production` or `local`) |
| `APP_DEBUG` | `false` | Verbose error display toggle (keep `false` in production) |
| `APP_URL` | `http://127.0.0.1:8000` | Public base URL of your deployment |
| `APP_KEY` | *(empty)* | 64-character hex secret for IP hashing / rate-limit anonymization (`php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"`) |
| `SESSION_NAME` | `ratedrift_sid` | HttpOnly session cookie name (`[A-Za-z0-9_]{3,40}`) |
| `DB_HOST` | `127.0.0.1` | MySQL / MariaDB hostname |
| `DB_PORT` | `3306` | Database TCP port |
| `DB_NAME` | `ratedrift` | Database name (alias: `DB_DATABASE`) |
| `DB_USER` | *(empty)* | Database username (alias: `DB_USERNAME`) |
| `DB_PASS` | *(empty)* | Database password (alias: `DB_PASSWORD`) |
| `DB_CHARSET` | `utf8mb4` | Connection charset |
| `DB_SOCKET` | *(empty)* | Optional Unix socket path (empty for TCP) |
| `AUTO_MIGRATE` | `false` | Set `"true"` in containers (Render/Railway) to run idempotent schema migrations on boot |
| `DEFAULT_HOME_CURRENCY` | `USD` | Initial default workspace currency saved by `public/install.php` |
| `HTTP_TIMEOUT` | `8` | Outbound HTTPS request timeout reference in seconds |
| `HTTP_CONNECT_TIMEOUT` | `4` | Outbound HTTPS connect timeout reference in seconds |

---

## Local Development (XAMPP + `router.php`)

1. Ensure XAMPP MySQL/MariaDB is running and create the database:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS ratedrift CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```
2. Copy `.env.example` to `.env`, set `DB_USER=root` (and `DB_PASS` if configured), and generate `APP_KEY`.
3. Run the idempotent migration script:
   ```powershell
   C:\xampp\php\php.exe database/migrate.php
   ```
4. Launch the Windows-safe built-in PHP CLI server using `router.php` (streams static assets in 8 KB chunks with traversal guards):
   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8000 router.php
   ```
5. Open `http://127.0.0.1:8000` (health check at `http://127.0.0.1:8000/health.php`).

---

## Quality & Security Verification

- **Live Browser & Visual QA (`STATUS: PASS`):** [`_docs/QA_REPORT.md`](_docs/QA_REPORT.md) — Round 2 final verification across Desktop (`1440×900`), Tablet (`768×1024`), and Mobile (`390×844`) with `0` console errors, `0` uncaught exceptions, `0` CSP violations, `0` failed requests, `0 / 23` horizontal overflows, and `0` open bugs.
- **Code & Security Audit (`STATUS: PASS`):** [`_docs/REVIEW_REPORT.md`](_docs/REVIEW_REPORT.md) — `33/33` PHP files passed strict `php -l` linting (`0` errors, `0` warnings, `0` deprecations), plus full SQLi, XSS, CSRF, SSRF, XXE, traversal, rate-limiting, CSV neutralization, and deployment manifest audit (`0` Critical/High/Medium issues).
- **Architecture & Brand Docs:** [`_docs/BLUEPRINT.md`](_docs/BLUEPRINT.md) · [`_docs/BRAND_SYSTEM.md`](_docs/BRAND_SYSTEM.md) · [`_docs/API_CONTRACT.md`](_docs/API_CONTRACT.md) · [`_docs/BACKEND_API_ROUTES.md`](_docs/BACKEND_API_ROUTES.md)
