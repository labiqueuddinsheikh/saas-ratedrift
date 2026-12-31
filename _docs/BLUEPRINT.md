# Master Blueprint — RateDrift (`2026-12-31-ratedrift`)

> **Locked by:** Role 01 — Manager (Project Director)
> **Shift Date:** `2026-12-31` (`Asia/Karachi`)
> **Status:** APPROVED FOR BUILD (Phases 3–7)

---

## 1. Identity & Positioning
- **Working Brand Name:** **RateDrift** *(Brand Designer may refine wordmark casing and visual identity; slug stays `ratedrift`)*
- **Slug:** `ratedrift`
- **Project Directory:** `d:/Daily-new-projects/projects/2026-12-31-ratedrift`
- **GitHub Repo Target:** `saas-ratedrift` (public, per `agency-config.json`)
- **Niche / Category:** Currency Exchange & Cross-Border Freelancer Compliance (`Currency Exchange` + `Data Validation`)
- **Core Value Proposition:** Date-aware official central-bank FX auditing, invoice-to-payout slippage detection, multi-source rate resilience, and live EU/UK client VAT pre-checks for cross-border freelancers, agencies, and small businesses.

---

## 2. Verified Real-World Problem & Evidence
- **Primary Problem Statement:** International freelancers, contractors, agencies, and self-hosted finance users lose money and face tax-reconciliation headaches because invoicing/bookkeeping apps typically store only **one global "current" exchange rate** per currency and rely on brittle single-source sync jobs. When users back-date invoices or close month-end/year-end books, tools silently apply *today's* rate instead of the official central-bank rate for the exact **transaction date**—and when a rate feed breaks, syncs stall silently. Worse, comparing invoice value on the issued date vs. actual bank/PayPal/Wise payout weeks later hides real FX drift and 2–5% processor spreads.
- **Primary Verified Source:**
  - **URL:** `https://github.com/firefly-iii/firefly-iii/issues/13003`
  - **Community / Platform:** GitHub Issues (`firefly-iii/firefly-iii`)
  - **Reported By:** `@Toshik1978` (*"Firefly stopped sync exchange rates"*)
- **Corroborating Verified Source:**
  - **URL:** `https://github.com/invoiceninja/invoiceninja/issues/12085` (moved to Discussions `#13270`)
  - **Community / Platform:** GitHub Issues (`invoiceninja/invoiceninja`)
  - **Title:** *"Feature request: date-aware historical exchange rates (not just a single global 'current' rate)"*

---

## 3. Target Users & Viral / Utility Hook
- **Target Audience:**
  - Cross-border freelancers & contractors invoicing in USD/EUR/GBP while paying taxes/living expenses in PKR, EUR, GBP, CAD, AUD, INR, AED, etc.
  - Boutique dev/design agencies and remote SMBs reconciling year-end & quarterly multi-currency books.
  - Self-hosted accountants and bookkeepers frustrated by manual ECB/central-bank CSV lookups.
- **Viral / Utility Hook:**
  - **Shareable FX Slippage Receipt (`/receipt/{share_token}`):** Enter invoice amount, base/settlement currency, issued date, paid date, and actual home-currency deposit received. RateDrift fetches immutable official central-bank rates for **both** dates, separates market FX drift from hidden bank/processor spread, and generates a crisp, read-only audit sheet citing the exact official rate date and source (e.g., *"Client paid 31 days after issue. Market drift cost $142.30; payment spread took $96.40 more."*).

---

## 4. Exact MVP Feature List (Prioritized, 100% Real Data)

1. **Date-Aware FX Slippage & Spread Auditor (Hero Workbench / Primary Action)**
   - Works immediately without signup on the home page (`/`) and saves directly to MySQL when logged in (or anonymous audit share tokens for instant trial).
   - Inputs: Invoice amount, invoice currency (150+ via fawazahmed0 or 30+ official ECB pairs), settlement/home currency, invoice issue date, payment/settlement date, and optional actual net amount received.
   - Fetches official historical rate on **issue date** and **paid date** (plus latest live rate if unpaid/open), showing the exact official central-bank publication date (handling weekends/holidays cleanly when ECB falls back to the preceding business day).
   - Breaks down:
     - Value at invoice date (tax basis)
     - Value at payment date (official FX drift gain/loss)
     - Processor/bank hidden spread (amount & % gap vs. actual received deposit)
     - Annualized equivalent cost & exact source attribution per rate row.
   - Generates a permanent, unguessable **Shareable FX Audit Receipt** (`/receipt/{token}`) stored in MySQL with printable CSS layout.

2. **Multi-Currency Invoice & Receipt Audit Ledger (`/ledger`)**
   - Full CRUD MySQL persistence (create, edit, filter by year/quarter/status/currency, mark paid, delete) with CSRF protection.
   - **Zero dummy seed rows** — ships with a clean, composed empty state offering one-click "Audit your first invoice" CTA linking to the real-data calculator (or pre-filling an explicit live-rate lookup form; NEVER auto-inserted fake invoices).
   - Automatic tax-period rollup totals (Total Invoiced Home Basis, Realized FX Gain/Loss, Total Processor Spreads, Average Spread %, Open Receivables Mark-to-Market delta).
   - **Year-End / Quarterly Accountant CSV Export** (`/api/ledger/export`) with formula-injection neutralization (`'`, `=`, `+`, `-`, `@` prefix escaping) and source citation columns.

3. **Live Pair Monitor, Historical Chart & Multi-Source Health (`/rates`)**
   - Live rate strip + interactive SVG/Canvas historical rate chart (30d / 90d / 180d / 365d fetched live from Frankfurter range API `v1/{start}..{end}` with MySQL caching) showing period high, low, median, current percentile, and latest vs. 30d delta.
   - **Cross-Source Rate Comparison & Resilience Panel:** Displays side-by-side live health, latency, effective publication date, and rate spread across **Frankfurter (ECB)**, **ECB Direct XML**, **VATComply**, **Czech National Bank (CNB)**, and **fawazahmed0 (150+ currencies)** — proving zero single-point sync failure (`firefly-iii#13003`).
   - **Saved Target-Rate Watchlist Alerts** in MySQL (e.g., notify/flag when `EUR/USD` crosses a user threshold, showing live delta vs. target).

4. **EU / UK Client VAT & Format Pre-Check (`/vat-check`)**
   - Verifies client VAT numbers live against **Official European Commission VIES REST API** (fallback: **VATComply**, secondary **CheckVAT** with strict 24h–7d MySQL cache respecting 20/hr/IP cap).
   - Stores timestamped verification log in MySQL with official `requestIdentifier` / consultation number, legal entity name, registered address, and validity status for B2B reverse-charge invoice audit defense.
   - Supports offline format/check-digit validation mode for UK (`GB`) or malformed numbers clearly labeled as format-only.

5. **Optional Lightweight Account / Workspace Mode (`/auth`, `/settings`)**
   - Secure session auth (`password_hash` / `password_verify`, session ID regeneration, HttpOnly/SameSite=Lax cookies) allowing users to own private ledgers & watchlists, while keeping the **FX Slippage Auditor**, **Live Rates Monitor**, **EU VAT Checker**, and **Public Share Receipts** immediately usable **without** forced signup (low friction!).
   - Settings page: default home/tax currency, fiscal year start month, preferred central-bank source order, and live API cache freshness status + manual "Refresh Live Rates" button (CSRF-protected).

6. **Branded Landing Context & Ship Essentials**
   - Custom **404 page**, **Privacy & Terms** modal/pages (`/privacy`, `/terms`), accessible skip-to-content link, OG tags + `favicon.svg` + custom `logo.svg`, skeleton loaders, composed empty states, inline validation errors (zero `window.alert()`), and full Mobile `390×844` responsiveness.

---

## 5. Verified Real APIs & Failover Chain (`Auth: No`, `HTTPS: Yes`, 100% Commercial-Safe)

| Priority / Role | Provider & Exact Endpoint | Observed Status | Key Notes & MySQL Cache TTL |
|---|---|---|---|
| **Primary ECB Latest & Historical** | `https://api.frankfurter.dev/v1/latest`, `/v1/{YYYY-MM-DD}`, `/v1/{start}..{end}`, `/v1/currencies` | HTTP 200 (`application/json`) | Historical dates **immutable (cache permanently)**; latest TTL 6h; currencies TTL 7d. Supports range queries for charts! |
| **ECB Fallback #1 (Official)** | `https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml` | HTTP 200 (`text/xml`) | Official European Central Bank XML daily feed. Parse safely via `libxml_disable_entity_loader` / `LIBXML_NONET`. TTL 6h. |
| **ECB Fallback #2** | `https://api.vatcomply.com/rates?base=EUR` | HTTP 200 (`application/json`) | Independent ECB mirror. TTL 6h. |
| **Global 150+ Currencies (incl. PKR, INR, AED, SAR, NGN, BRL)** | `https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/{base}.json` (plus dated CDN `@{YYYY-MM-DD}` — API Scout to verify dated path in Stage 2!) | HTTP 200 (`application/json`) | Lowercase ISO base codes. TTL 6h latest; historical dates immutable. Clearly labeled as global market reference (vs. ECB official). |
| **Official Central Bank Cross-Check** | `https://www.cnb.cz/en/financial-markets/foreign-exchange-market/central-bank-exchange-rate-fixing/central-bank-exchange-rate-fixing/daily.txt` | HTTP 200 (`text/plain`) | Pipe-delimited CZK fixing (`Amount` column must be normalized!). TTL 12h. |
| **VAT Primary (Official EC)** | `https://ec.europa.eu/taxation_customs/vies/rest-api/ms/{CC}/vat/{NUMBER}` | HTTP 200 (`application/json`) | Official European Commission VIES REST with `requestIdentifier`. TTL 24h. |
| **VAT Fallback #1** | `https://api.vatcomply.com/vat?vat_number={CC}{NUMBER}` | HTTP 200 (`application/json`) | JSON wrapper over VIES. TTL 24h. |
| **VAT Secondary / Format Check** | `https://checkvatnumber.co.uk/api/v1/check/{VAT}` & `/format/{VAT}` | HTTP 200 (`application/json`) | Strict 20/hr/IP cap — always cache 24h (live) / 7d (format) and only invoke as fallback or explicit UK format check. |

**Strictly REJECTED (do NOT use):** `allratestoday.com` (401 auth gate), `api.quotelinks.com` (non-commercial ToS).

**HTTP Client Security Mandate:**
- Enforce HTTPS-only (`CURLPROTO_HTTPS`), `CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`, `CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA` (when defined), timeout `<= 8s`, connect timeout `<= 4s`, max payload `<= 2 MB`, `User-Agent: RateDrift/1.0`, strict `Content-Type` allowlist (`application/json`, `text/xml`, `application/xml`, `text/plain`).
- Graceful degradation: on upstream timeout, serve the **last real cached MySQL snapshot** with an honest `"Cached from YYYY-MM-DD HH:MM UTC — upstream temporarily unreachable"` banner. NEVER return fake hardcoded rates.

---

## 6. Database Entities Overview (MySQL 8 / MariaDB 10.4+, `utf8mb4_unicode_ci`)
1. `users` — `id`, `email` (unique), `name`, `password_hash`, `home_currency` (char 3), `fiscal_start_month`, `preferred_source`, `created_at`
2. `fx_rates_cache` — `id`, `source` (enum/varchar: frankfurter, ecb_xml, vatcomply, cnb, fawazahmed0), `base_currency`, `quote_currency`, `rate_date` (DATE), `effective_date` (DATE — actual CB bus. day), `rate` (DECIMAL(20,10)), `is_immutable` (TINYINT), `fetched_at`, UNIQUE(`source`,`base_currency`,`quote_currency`,`rate_date`)
3. `currencies_meta` — `code` (PK), `name`, `is_ecb` (TINYINT), `source`, `updated_at`
4. `fx_audits` (anonymous or user-owned shareable slippage receipts) — `id`, `user_id` (nullable FK), `share_token` (unique 32-char hex), `reference_label`, `invoice_amount` (DECIMAL(18,4)), `invoice_currency`, `home_currency`, `issue_date`, `paid_date`, `issue_rate`, `issue_rate_source`, `issue_effective_date`, `paid_rate`, `paid_rate_source`, `paid_effective_date`, `expected_home_issue`, `expected_home_paid`, `actual_received_home` (nullable), `market_fx_delta`, `processor_spread_amount` (nullable), `processor_spread_pct` (nullable), `is_public` (TINYINT), `created_at`
5. `invoice_ledger` — `id`, `user_id` (nullable FK for workspace scope via owner/session token — ensure strict owner scoping so unauth users only see their own session-scoped ledger OR prompt clean account creation without leaking others' records!), `invoice_number`, `client_name`, `client_vat_number` (nullable), `status` (open/paid/void), `invoice_amount`, `invoice_currency`, `home_currency`, `issue_date`, `due_date`, `paid_date`, `issue_rate`, `issue_rate_source`, `issue_effective_date`, `paid_rate`, `paid_rate_source`, `actual_received_home`, `market_fx_delta`, `processor_spread_amount`, `notes`, `share_token`, `created_at`, `updated_at`
6. `rate_alerts` — `id`, `user_id` (nullable), `session_key` (nullable), `base_currency`, `quote_currency`, `direction` (above/below), `target_rate` (DECIMAL(20,10)), `last_checked_rate`, `is_triggered` (TINYINT), `triggered_at`, `note`, `created_at`
7. `vat_checks` — `id`, `user_id` (nullable), `session_key` (nullable), `country_code` (CHAR 2), `vat_number`, `normalized_vat`, `check_mode` (live_vies/fallback_vatcomply/checkvat/format_only), `is_valid` (TINYINT), `format_valid` (TINYINT), `trader_name`, `trader_address`, `consultation_number`, `raw_source`, `checked_at`, `expires_at`
8. `source_health_log` — `id`, `source`, `endpoint_type`, `http_status`, `latency_ms`, `latest_rate_date`, `status` (ok/degraded/error), `error_message`, `checked_at`
9. `app_settings` — `setting_key` (PK), `setting_value`, `updated_at`

---

## 7. Visual Direction Mandate (Strictly Anti-AI + `landing-page-design/SKILL.md`)
- **Theme Concept:** **Editorial Swiss Treasury Ledger** — calm, authoritative, archival banking-statement clarity built for accountants, founders, and freelancers. Distinct from `KEVShield` (warm vermilion paper) and `GridWindow` (cool mineral petrol).
- **Palette Direction** *(Brand Designer to lock exact contrast-checked hex tokens)*:
  - Light archival ledger ground (flat, zero gradients): Crisp Treasury Chalk / Ivory (`#F7F7F2` / `#FFFFFF` elevated sheets)
  - Primary Ink: Deep Ledger Charcoal-Green (`#121E19`) & Muted Ink (`#4E5D56`)
  - Primary Accent: Sovereign Deep Forest / Pine (`#164E3B`) — calm authority, zero neon
  - Secondary Audit Accent: Burnished Brass / Amber Ochre (`#9A6700`) for fee/spread warnings & tax-date tags
  - Semantic Gain / Loss: Alpine Gain (`#146346`) & Audit Loss Brick (`#A62C2B`)
  - Hairline rules: `#DEDED5` (all-around card borders ONLY — NEVER single-sided left/top card borders!)
- **Typography** *(per `landing-page-design/SKILL.md`)*:
  - Primary typeface: **Manrope** or **Geist** (clean geometric/humanist authority — NO Inter, Roboto, Arial, Open Sans, Helvetica).
  - Numeric/tabular currency data: **Geist Mono** with `font-variant-numeric: tabular-nums`.
  - No italics anywhere, no weight 900/black (cap at 600–700).
  - Strict Tailwind type scale (`text-xs` 12px through `text-6xl` 60px) and named style classes (`.heading-1`..`.caption-5`).
  - **No hyphens inside UI body copy, headings, or labels** (rewrite phrases cleanly, e.g. `"Date aware official rates"` or use clean phrasing; standard currency ISO tags like `EUR / USD` are fine).
- **Hard Bans:**
  - NO purple/indigo/cyan gradients, NO background gradients anywhere (text gradient allowed ONLY on hero display heading per B5 if tasteful, or crisp solid ink), NO neon glows, NO glassmorphism slop, NO emoji icons in navbars/headers, NO Material Icons (use **Phosphor** crisp inline SVG icons or custom geometric SVGs), NO generic AI filler copy ("supercharge", "revolutionize", "effortless", "cutting edge", "world class", "transform your workflow").
- **Custom Logo:** Geometric minimalist brand mark representing **two parallel ledger rate curves / drifting audit ticks** in SVG (`public/assets/img/logo.svg`, `favicon.svg`).
- **Motion & Craft:** Base curve `cubic-bezier(0.22, 1, 0.36, 1)`, `prefers-reduced-motion` support, `IntersectionObserver` scroll reveals, skeleton loading states, composed empty states, inline errors, nested border radius formula (`inner = outer - gap` when gap < 32px), full spacing token discipline (`0, 2, 4, 8, 12, 16, 24, 32, 40, 48, 64, 80, 96px`).
- **Landing / App Page Architecture:** Keep the **live FX Slippage Auditor workbench front-and-center above the fold** alongside crisp editorial hero headline + proof strip citing real live ECB/central-bank update date (e.g., *"Official central bank reference data refreshed today"* — exact live date pulled from MySQL/API, zero invented stats!), followed cleanly by Problem → Benefits → How It Works → Mandatory Word-by-Word Tagline Reveal section → Live Multi-Source Status Strip → Footer with Privacy/Terms links.

---

## 8. Security & Privacy Baseline
- 100% PDO prepared statements (`ATTR_EMULATE_PREPARES => false`, `ATTR_ERRMODE => ERRMODE_EXCEPTION`).
- `htmlspecialchars($v, ENT_QUOTES, 'UTF-8')` on all HTML output; safe JSON encoding (`JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` when embedded).
- CSRF tokens (`hash_equals`) on ALL state-changing POST/PUT/DELETE endpoints (including calculator save, ledger CRUD, alert CRUD, VAT check persist, refresh rates, auth, settings).
- Strict owner/session scoping on `invoice_ledger`, `rate_alerts`, and `vat_checks`: anonymous guests get a signed/random HttpOnly session scope key (zero cross-visitor data leakage), while authenticated users get strict `user_id` scoping; public share receipts expose ONLY the explicitly shared `share_token` audit record (never user email or ledger notes).
- CSV formula neutralization on export.
- Security headers in PHP & `.htaccess`: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, clean CSP header (allowing Google Fonts if used, or self-hosted/fallback clean fonts), `.env` & `config/installed.lock` blocked & gitignored.
- No secrets committed; no hardcoded API keys; `router.php` for Windows PHP CLI-server chunked static streaming (8 KB chunks).

---

## 9. Definition of Done
- [ ] Brand Designer delivers `_docs/BRAND_SYSTEM.md`, `public/assets/img/logo.svg`, `public/assets/img/favicon.svg`.
- [ ] API Scout delivers `_docs/API_CONTRACT.md` (including verifying fawazahmed0 dated historical URL format & Frankfurter range query!).
- [ ] DB Architect delivers `database/schema.sql`, `config/database.php`, `database/migrate.php`, verified live in XAMPP MariaDB (`ratedrift`).
- [ ] Backend & Frontend engineers deliver complete PHP 8.2 + MySQL app with 100% real live data, zero dummy rows, all 5 core views + `/receipt/{token}` + `/404` + `/privacy` + `/terms`.
- [ ] QA Browser Tester runs live local PHP server + `browser` subagent across Desktop (`1440×900`) and Mobile (`390×844`), captures **5–8 clean PNG screenshots** in `_docs/screenshots/`, records **30–60s walkthrough video** `_docs/demo/demo.mp4` via `node d:/Daily-new-projects/_agency/scripts/record-demo.mjs`, writes `_docs/QA_REPORT.md` with `STATUS: PASS`.
- [ ] Code & Security Reviewer runs `php -l` on every `.php` file + full SQLi/XSS/CSRF/SSRF/secret audit, writes `_docs/REVIEW_REPORT.md` with `STATUS: PASS` (0 critical/high issues).
- [ ] Up to 3 fix rounds completed if any issue is found.
- [ ] Deploy Readiness Engineer delivers `public/install.php`, `public/health.php`, `.htaccess`, `Dockerfile`, `docker-compose.yml`, `render.yaml`, `railway.json`, `.env.example`, `.gitignore`, verified clean.
- [ ] Docs & Release Engineer writes `README.md` (embedding screenshots & linking `demo.mp4`), updates `d:/Daily-new-projects/_agency/data/projects-ledger.json`, commits **including `_docs/screenshots/*.png` and `_docs/demo/demo.mp4`** (verifying zero `.env` or `installed.lock` tracked!), and pushes to GitHub (`https://github.com/labiqueuddinsheikh/saas-ratedrift`).
