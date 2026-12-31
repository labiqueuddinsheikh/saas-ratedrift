# RateDrift — Backend API & Page Routes Contract

**Prepared by:** Role 07 — PHP Backend & API Engineer  
**Runtime:** Zero-Composer PHP 8.2+ + MySQL / MariaDB (`utf8mb4_unicode_ci`)  
**Front Controller:** `public/index.php` (CLI dev server router: `router.php`)

---

## 1. Security, Session & CSRF Rules (Mandatory for Frontend)

- **CSRF Token Source:**
  - Read from `<meta name="csrf-token" content="...">` in `templates/layout.php`, OR from `GET /api/bootstrap` (`csrf_token` field).
  - **NOTE:** `POST /api/auth/register`, `POST /api/auth/login`, and `POST /api/auth/logout` rotate the session CSRF token and return the fresh `csrf_token` in JSON — Frontend MUST update `<meta name="csrf-token">` / JS state immediately after login/register/logout!
- **Sending CSRF on State-Changing Calls (`POST`, `PUT`, `DELETE`):**
  - Preferred: HTTP header `X-CSRF-Token: <token>`.
  - Alternative: include `"_csrf": "<token>"` in JSON body or form data.
  - Missing or invalid token returns HTTP **`403`** with `{ "ok": false, "code": "csrf_invalid", "error": "..." }`.
- **Owner Scoping (Zero Cross-Visitor Leakage):**
  - Authenticated users are strictly scoped by `$_SESSION['user_id']`.
  - Anonymous guests receive an isolated random 64-char hex `session_key` inside an `HttpOnly`, `SameSite=Lax` cookie (`ratedrift_sid`). Guests only see their own ledger, alerts, VAT logs, and recent audits.
  - Upon signup or login, existing guest records from the same browser session migrate cleanly to the user's `user_id` inside a DB transaction.
- **CSP Rules (`config/app.php`):**
  - `script-src 'self'` — **NO inline `<script>` JS execution** and **NO inline `onclick=`/`onchange=` attributes**. Put JS in `public/assets/js/*.js`.
  - `<script type="application/json" id="...">` data blocks ARE allowed cleanly without `'unsafe-inline'`.
  - `style-src 'self' https://fonts.googleapis.com` — Put CSS in `public/assets/css/*.css` (avoid inline `style="..."` attributes).

---

## 2. Page Routes (HTML, `GET`)

| Route | Template | Key Data Variables Passed |
|---|---|---|
| `/` | `templates/pages/home.php` | `$latestStrip`, `$recentAudits`, `$currencies`, `$defaultHome`, `$freshness` |
| `/ledger` | `templates/pages/ledger.php` | `$currencies`, `$defaultHome`, `$freshness` |
| `/rates` | `templates/pages/rates.php` | `$currencies`, `$freshness` |
| `/vat-check` | `templates/pages/vat-check.php` | `$vatHistory`, `$checkvatRemaining`, `$freshness` |
| `/receipt/{token}` | `templates/pages/receipt.php` | `$receipt` (32–64 hex token; returns HTTP `404` if missing/private) |
| `/auth` | `templates/pages/auth.php` | `$currencies`, `$currentUser` |
| `/settings` | `templates/pages/settings.php` | `$currencies`, `$preferences`, `$freshness`, `$currentUser` |
| `/privacy` | `templates/pages/privacy.php` | standard layout vars |
| `/terms` | `templates/pages/terms.php` | standard layout vars |
| *(unknown)* | `templates/pages/404.php` | HTTP `404` |

Common layout variables available in every view: `$csrfToken`, `$currentUser`, `$preferences`, `$freshness`, `$currentPath`, `$activeNav`, `$pageTitle`, `$pageDescription`.

---

## 3. JSON API Routes (`/api/...`)

All JSON endpoints return `Content-Type: application/json; charset=utf-8` and `Cache-Control: no-store, private`.

### 3.1 Bootstrap & Currencies

#### `GET /api/bootstrap`
Returns `200`:
```json
{
  "ok": true,
  "csrf_token": "64-hex...",
  "user": null,
  "preferences": { "home_currency": "USD", "fiscal_start_month": 1, "preferred_source": "frankfurter", "authenticated": false },
  "currencies": [{ "code": "EUR", "name": "Euro", "is_ecb": true, "source": "frankfurter" }],
  "freshness": {
    "total_cached_rates": 120,
    "immutable_historical_rows": 64,
    "latest_effective_date": "2026-12-30",
    "last_fetched_at": "2026-12-31 04:20:00",
    "total_currencies": 180,
    "ecb_currencies": 30,
    "currencies_updated_at": "2026-12-31 04:20:00",
    "provider_health": [{ "source": "frankfurter", "endpoint_type": "latest", "http_status": 200, "latency_ms": 980, "latest_rate_date": "2026-12-30", "status": "ok", "error_message": null, "checked_at": "2026-12-31 04:20:00" }]
  },
  "reference_eur_usd": { "ok": true, "base": "EUR", "quote": "USD", "rate": 1.0597, "source": "frankfurter", "effective_date": "2026-12-30", "stale": false },
  "recent_audits": [],
  "server_utc": "2026-12-31 04:20:00"
}
```

#### `GET /api/currencies?ecb=1&q=pak`
Returns `200`: `{ "ok": true, "count": 1, "ecb_only": false, "currencies": [...] }`.

---

### 3.2 FX Rates, Charts & Multi-Source Health

#### `GET /api/fx/latest?base=USD&quotes=EUR,GBP,JPY,PKR`
Returns `200` (or `503` if all upstreams fail and cache is empty):
```json
{
  "ok": true,
  "base": "USD",
  "effective_date": "2026-12-30",
  "source": "frankfurter",
  "source_label": "ECB Official Fixing (via Frankfurter)",
  "stale": false,
  "fetched_at": "2026-12-31 04:20:00",
  "rates": [
    {
      "quote": "EUR",
      "ok": true,
      "rate": 0.943663,
      "source": "frankfurter",
      "source_badge": "ECB Official",
      "source_label": "ECB Official Fixing (via Frankfurter)",
      "effective_date": "2026-12-30",
      "stale": false,
      "fetched_at": "2026-12-31 04:20:00",
      "error": null
    }
  ],
  "error": null
}
```

#### `GET /api/fx/rate?base=EUR&quote=USD&date=2026-11-15&source=frankfurter`
(`date` optional; omit for latest. `source` optional.)  
Returns `200` / `422` (invalid/future) / `503` (all upstreams down & uncached):
```json
{
  "ok": true,
  "base": "EUR",
  "quote": "USD",
  "rate": 1.0597,
  "source": "frankfurter",
  "source_label": "ECB Official Fixing (via Frankfurter)",
  "source_badge": "ECB Official",
  "requested_date": "2026-11-15",
  "effective_date": "2026-11-13",
  "is_immutable": true,
  "is_weekend_fallback": true,
  "stale": false,
  "fetched_at": "2026-12-31 04:20:00",
  "cached": false,
  "error": null
}
```

#### `GET /api/fx/series?base=EUR&quote=USD&days=90`
`days` clamped to `7..365` (presets: `30`, `90`, `180`, `365`).  
Returns `200`:
```json
{
  "ok": true,
  "base": "EUR",
  "quote": "USD",
  "days": 90,
  "source": "frankfurter",
  "source_label": "ECB Official Fixing (via Frankfurter)",
  "source_badge": "ECB Official",
  "supports_full_range": true,
  "stale": false,
  "series": [{ "date": "2026-10-01", "rate": 1.1298 }],
  "stats": {
    "current": 1.0597,
    "start_rate": 1.1298,
    "high": 1.132,
    "low": 1.051,
    "median": 1.084,
    "mean": 1.085,
    "delta_period_abs": -0.0701,
    "delta_period_pct": -6.2046,
    "delta_30d_pct": -1.24,
    "percentile_rank": 12.5,
    "points": 64,
    "effective_start": "2026-10-01",
    "effective_end": "2026-12-30"
  },
  "note": null,
  "cached": false
}
```
Note: For non-ECB pairs (e.g. `USD/PKR`), `supports_full_range` is `false`, `series` contains real verified live + cached DB points only, and `note` explains transparently.

#### `GET /api/fx/sources?base=EUR&quote=USD`
Cached 15 min. Probes `frankfurter`, `ecb_xml`, `vatcomply`, `cnb` (`Amount`-normalized), and `fawazahmed0`.
```json
{
  "ok": true,
  "base": "EUR",
  "quote": "USD",
  "reference_rate": 1.0597,
  "healthy_count": 5,
  "total_sources": 5,
  "checked_at": "2026-12-31 04:20:00",
  "cached": false,
  "sources": [
    {
      "source": "frankfurter",
      "label": "ECB Official Fixing (via Frankfurter)",
      "badge": "ECB Official",
      "status": "ok",
      "http_status": 200,
      "latency_ms": 950,
      "effective_date": "2026-12-30",
      "rate": 1.0597,
      "spread_bps": 0,
      "spread_pct": 0,
      "error": null
    }
  ]
}
```

#### `POST /api/fx/refresh` *(CSRF required)*
Body (optional): `{ "base": "USD", "quote": "EUR" }`  
Force-refreshes currency catalog, latest strip, 90d series, and cross-source health. Returns `{ ok, refreshed_at, currencies_synced, latest_strip, source_health, freshness }`.

---

### 3.3 FX Slippage Auditor & Shareable Receipts

#### `POST /api/audit/calculate` *(CSRF required)*
Body:
```json
{
  "invoice_amount": 5000,
  "invoice_currency": "EUR",
  "home_currency": "USD",
  "issue_date": "2026-11-15",
  "paid_date": "2026-12-16",
  "is_open": false,
  "actual_received_home": 5120.50,
  "reference_label": "Acme Q4 Retainer",
  "save": false
}
```
Returns `200`: `{ "ok": true, "audit": { invoice_amount, invoice_currency, home_currency, issue_date, paid_date, is_open, days_elapsed, issue_rate, issue_rate_source, issue_rate_source_label, issue_rate_source_badge, issue_effective_date, is_weekend_issue_fallback, issue_stale, paid_rate, paid_rate_source, paid_rate_source_label, paid_rate_source_badge, paid_effective_date, is_weekend_paid_fallback, paid_stale, mixed_sources, expected_home_issue, expected_home_paid, actual_received_home, market_fx_delta, market_fx_delta_pct, processor_spread_amount, processor_spread_pct, total_drift_vs_issue, total_drift_pct, effective_net_rate, annualized_spread_pct } }`.
If `save: true`, also returns `share_token` and `share_url` (`/receipt/{token}`).

#### `POST /api/audit/save` *(CSRF required)*
Same body as `/api/audit/calculate`. Always persists to `fx_audits`. Returns `201`: `{ "ok": true, "receipt": {...}, "share_token": "...", "share_url": "/receipt/..." }`.

#### `GET /api/audit/{token}`
Public non-sensitive receipt JSON (`200` or `404`). Never exposes `user_id`, `session_key`, or email.

---

### 3.4 Multi-Currency Invoice Ledger

#### `GET /api/ledger?year=2026&quarter=4&status=paid&currency=EUR`
All filters optional. Returns `200`:
```json
{
  "ok": true,
  "entries": [
    {
      "id": 1,
      "invoice_number": "INV-2026-001",
      "client_name": "Northwind GmbH",
      "client_vat_number": "DE123456789",
      "status": "paid",
      "invoice_amount": 4000,
      "invoice_currency": "EUR",
      "home_currency": "USD",
      "issue_date": "2026-11-15",
      "due_date": "2026-12-15",
      "paid_date": "2026-12-16",
      "issue_rate": 1.05,
      "issue_rate_source": "frankfurter",
      "issue_rate_source_label": "ECB Official Fixing (via Frankfurter)",
      "issue_effective_date": "2026-11-13",
      "paid_rate": 1.06,
      "paid_rate_source": "frankfurter",
      "paid_rate_source_label": "ECB Official Fixing (via Frankfurter)",
      "paid_effective_date": "2026-12-16",
      "expected_home_issue": 4200,
      "expected_home_paid": 4240,
      "actual_received_home": 4110,
      "market_fx_delta": 40,
      "processor_spread_amount": -130,
      "processor_spread_pct": -3.066,
      "mtm_rate": null,
      "mtm_effective_date": null,
      "mtm_home_value": null,
      "mtm_fx_delta": null,
      "notes": null,
      "share_token": null,
      "share_url": null
    }
  ],
  "summary": {
    "total_count": 1,
    "open_count": 0,
    "paid_count": 1,
    "void_count": 0,
    "home_currency": "USD",
    "mixed_home_currencies": false,
    "total_invoiced_home_basis": 4200,
    "realized_fx_delta": 40,
    "total_processor_spread": -130,
    "avg_processor_spread_pct": -3.066,
    "open_mtm_delta": 0
  }
}
```

#### `POST /api/ledger` *(CSRF required)*
Body: `{ invoice_number, client_name, client_vat_number?, status ("open"|"paid"|"void"), invoice_amount, invoice_currency, home_currency, issue_date, due_date?, paid_date?, actual_received_home?, notes?, create_receipt?: bool }`.  
Server always fetches official/market FX rates (never trusts client rates). Returns `201`.

#### `PUT /api/ledger/{id}` & `POST /api/ledger/{id}` *(CSRF required)*
Partial or full update (e.g., `{ "status": "paid", "paid_date": "2026-12-20", "actual_received_home": 4110 }`). Recomputes FX rates & spreads server-side. Returns `200` or `404`.

#### `DELETE /api/ledger/{id}` *(CSRF required)*
Strictly scoped delete. Returns `200` `{ "ok": true, "deleted_id": 1 }` or `404`.

#### `GET /api/ledger/export?year=&quarter=&status=&currency=`
Returns `200` `text/csv; charset=utf-8` attachment with formula-injection neutralization and UTF-8 BOM.

---

### 3.5 Watchlist Alerts

#### `GET /api/alerts`
Evaluates all owner-scoped alerts against latest real rates. Returns `{ ok, count, alerts: [{ id, base_currency, quote_currency, direction, target_rate, current_rate, delta_vs_target, delta_vs_target_pct, is_triggered, triggered_at, last_checked_at, effective_date, source, source_badge, stale, note, created_at }] }`.

#### `POST /api/alerts` *(CSRF required)*
Body: `{ base_currency, quote_currency, direction ("above"|"below"), target_rate, note? }`. Returns `201`.

#### `DELETE /api/alerts/{id}` *(CSRF required)*
Returns `200` or `404`.

---

### 3.6 EU / UK VAT Pre-Check

#### `GET /api/vat/history`
Returns `{ ok, count, checkvat_remaining_hourly, history: [...] }`.

#### `POST /api/vat/check` *(CSRF required)*
Body: `{ "vat_number": "IE6388047V", "force_refresh": false }`.  
HTTP status codes:
- `200` for resolved checks (`status`: `"valid"` | `"invalid"` | `"format_only"`)
- `422` for malformed syntax (`status`: `"invalid_input"`)
- `503` for upstream busy/timeout (`status`: `"unavailable"` — NEVER rendered as invalid!)

Fields: `{ ok, id, status, country_code, vat_number, normalized_vat, check_mode ("live_vies"|"fallback_vatcomply"|"checkvat"|"format_only"|"unavailable"), is_valid (bool|null), format_valid, trader_name, trader_address, consultation_number, raw_source, checked_at, expires_at, cached, message, checkvat_remaining_hourly }`.

---

### 3.7 Auth & Settings

#### `POST /api/auth/register` *(CSRF required)*
Body: `{ name, email, password (min 8), home_currency? }`. Returns `201` (or `409` duplicate email) with `{ ok, user, migrated, csrf_token }`.

#### `POST /api/auth/login` *(CSRF required)*
Body: `{ email, password }`. Returns `200` (or `401`) with `{ ok, user, migrated, csrf_token }`.

#### `POST /api/auth/logout` *(CSRF required)*
Returns `200` with `{ ok: true, csrf_token: "..." }`.

#### `GET /api/settings`
Returns `{ ok, user, preferences, freshness }`.

#### `POST /api/settings` *(CSRF required)*
Body: `{ home_currency?, fiscal_start_month? (1..12), preferred_source? ("frankfurter"|"ecb_xml"|"vatcomply"|"fawazahmed0") }`. Works for both logged-in users (persisted in `users`) and anonymous guests (persisted in HttpOnly session). Returns `200` with `{ ok, preferences }`.
