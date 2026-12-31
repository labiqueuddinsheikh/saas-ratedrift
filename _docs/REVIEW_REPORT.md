# RateDrift — Code & Security Review Report (Stage 4, Round 2 Final)

**Project Path:** `d:/Daily-new-projects/projects/2026-12-31-ratedrift`  
**Review Date:** 2026-12-31  
**Reviewer:** Role 10 — Code & Security Reviewer  
**PHP Runtime:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  

## STATUS: PASS

All Round 1 issues (**1 High, 2 Medium, 5 Low**) have been remediated and verified in code and live CLI smoke checks with **zero regressions**. Zero Critical, High, or Medium issues remain. The codebase is clean, hardened, and cleared for **Stage 5 Deploy Packaging**.

---

## 1. PHP Syntax Lint Summary (Round 2)

**Result: `31/31 files passed` (`0` errors, `0` warnings, `0` deprecations)**  
Command executed across every `.php` file inside `config/`, `database/`, `public/`, `src/` (now including `src/RateLimiter.php`), `templates/`, and root `router.php`:

```powershell
C:\xampp\php\php.exe -d error_reporting=E_ALL -d display_errors=1 -l <file>
```

| Area | Files Linted | Passed |
| --- | ---: | ---: |
| Root (`router.php`) | 1 | 1 |
| `config/` (`app.php`, `database.php`, `env.php`) | 3 | 3 |
| `database/` (`migrate.php`) | 1 | 1 |
| `public/` (`index.php`) | 1 | 1 |
| `src/` (12 services/helpers, incl. `RateLimiter.php`) | 12 | 12 |
| `templates/` (`layout.php`, `partials/icons.php`, 11 pages) | 13 | 13 |
| **Total** | **31** | **31** |

---

## 2. Round 1 Remediation Verification (#1 High – #8 Low)

| # | Severity | Issue | Round 2 Status | Verification Evidence |
| --- | --- | --- | --- | --- |
| 1 | High | Backslash path traversal & raw `.php` disclosure in `router.php` | **FIXED** | `router.php:26-46` blocks `\0`, `\`, `%5c` across raw, single-, and double-decoded paths (`403`). Lines `63-71` & `105-111` block dangerous extensions (`.php`, `.phtml`, `.phar`, `.env`, `.sql`, `.log`, `.lock`, `.ini`, `.sh`, `.bat`, `.cmd`, `.htaccess`). Lines `94-103` confine `/assets/` strictly to `realpath($publicDir . '/assets') . DIRECTORY_SEPARATOR`. Lines `114-120` enforce strict `$mimeMap` allowlist (no `application/octet-stream` fallback). Verified: `/assets/foo%5c..%5c..%5cindex.php`, `/assets/foo%255c..%255cindex.php`, `/assets/../index.php`, `/assets/test.php` all blocked; `/assets/css/app.css` allowed. |
| 2 | Medium | Missing rate limiting on auth & live upstream endpoints | **FIXED** | Added `src/RateLimiter.php` backed by `api_cache` (`rl:` prefix, SHA-256 hashed key, atomic InnoDB `ON DUPLICATE KEY UPDATE`, ~4% opportunistic pruning). Enforced with HTTP `429` + `Retry-After` + `X-RateLimit-*` headers in `public/index.php` on `/api/fx/refresh` (10/300s), `/api/audit/calculate` with `save=true` (30/600s), `/api/audit/save` (30/600s), `/api/vat/check` (15/600s force, 40/600s normal), `/api/auth/register` (6/900s), `/api/auth/login` (10/600s per IP + 10/600s per email hash). Verified: `hit()` returned `allow/1`, `allow/2`, `deny/3/ra=60` (probe row cleaned up). |
| 3 | Medium | CheckVAT hourly cap omitted `vat_format` calls | **FIXED** | `src/VatCheckService.php:302-305` updated to `endpoint_type IN ('vat_check', 'vat_format')`. Verified live: `remainingCheckVatQuota()` returned `17`. |
| 4 | Low | Unvalidated query/API strings in `querySelector()` | **FIXED** | `public/assets/js/rates.js:21-36, 670-671, 718` uses `setSelectOption()` with `/^[A-Z]{3}$/` validation + `select.options` loop. `public/assets/js/home.js:342-354` validates `srcKey` against `/^[a-z0-9_]+$/` and compares `data-source-card` attributes in a loop. Regression regex scan: `0` `querySelector(... + ...)` hits. |
| 5 | Low | Post-redirect allowlist check in `HttpClient::get()` | **FIXED** | `src/HttpClient.php:50-111` blocks `\0`, `\`, `%2e`, `%5c`, `.`/`..` path segments, permitting `..` strictly on `api.frankfurter.dev` matching `#^/v1/\d{4}-\d{2}-\d{2}\.\.\d{4}-\d{2}-\d{2}$#`. Lines `215-316` set `CURLOPT_FOLLOWLOCATION => false`, `CURLOPT_MAXREDIRS => 0`, and manually follow up to 3 redirects verifying every hop with `resolveRedirectUrl()` (CRLF/NUL blocked) + `isAllowedUrl()` while respecting total timeout budget. All 9 URL/redirect checks passed. |
| 6 | Low | Missing owner scope on `AlertService::list()` UPDATE | **FIXED** | `src/AlertService.php:36-41, 63-69` now includes `AND <owner_scope>` on the `UPDATE rate_alerts` prepared statement. |
| 7 | Low | Hyphens/em-dashes in `<title>` & static salt in `client_ip_hash()` | **FIXED** | All page titles in `public/index.php` (`140-245`, `636`), `templates/layout.php:38`, and `templates/pages/500.php:9` now use clean pipe separators (`|`) with zero hyphens/em-dashes. `src/Helpers.php:183-198` uses `APP_KEY` when set and otherwise derives a non-static per-installation SHA-256 salt from `DOCUMENT_ROOT`, hostname, `__FILE__`, and inode (returns 64-char hex). |
| 8 | Low | Optional hardening (`csv_safe_cell`, `LIKE` escapes, login migration) | **FIXED** | `src/Helpers.php:115-126` adds `\f` and `|` trigger neutralization (verified `CSV_PIPE='|calc`, `CSV_FF='\f=1+1`, `CSV_NUM=-42.50`). `src/FxRateService.php:125-127` escapes `\%_` with `ESCAPE '\\'` (verified `USD_COUNT=2`, `PCT_COUNT=0`, `UNDERSCORE_COUNT=0`). `src/AuthService.php:205-208` rolls back and returns HTTP `500` on guest migration failure during login. |

---

## 3. Security & Regression Audit Summary (Round 2)

| Control | Status | Notes |
| --- | --- | --- |
| **SQL Injection** | PASS | 100% PDO prepared statements with `ATTR_EMULATE_PREPARES => false`; zero interpolated SQL queries (`sql_interp`: 0 hits). |
| **XSS (PHP & JS)** | PASS | PHP `e()` on all dynamic HTML outputs; JS uses `RD.el()`, `RD.svgEl()`, `textContent`; `js_unsafe_dom`: 0 hits; `query_selector_concat`: 0 hits. |
| **CSRF** | PASS | All state-changing POST/PUT/DELETE routes enforce `csrf_require()` (`hash_equals()`), rotating token on login/register/logout. |
| **Auth / Sessions / Scoping** | PASS | `password_hash`/`password_verify`/`password_needs_rehash`, `session_regenerate_id(true)`, `HttpOnly` + `SameSite=Lax` + `use_strict_mode=1` + `Secure` on HTTPS, strict `owner_scope()` across all user/guest tables including `AlertService` UPDATE. |
| **Public Receipt Isolation** | PASS | `/receipt/{token}` and `GET /api/audit/{token}` validate `[a-f0-9]{32,64}` and expose only public snapshot fields. |
| **Rate Limiting & Quota** | PASS | `RateLimiter` enforces `429` + `Retry-After` on auth, refresh, VAT, and receipt-save endpoints; CheckVAT cap counts `vat_check` + `vat_format`. |
| **Secrets & Paths** | PASS | `hardcoded_secrets`: 0 hits. Zero hardcoded workspace paths in runtime code. `.env` local only (`APP_DEBUG=false`, `APP_KEY` len 64). |
| **SSRF / XXE / Traversal / CSV / CSP** | PASS | `HttpClient` strict HTTPS + per-hop manual redirects + 2 MB cap + 8s timeout + native CA; ECB XML rejects `<!DOCTYPE`/`<!ENTITY` + `LIBXML_NONET | LIBXML_NOCDATA`; `router.php` blocks backslash/`%5c`/`%255c`/`.php`; `csv_safe_cell()` neutralizes formula chars + `\f` + `|`; CSP strict with zero `'unsafe-inline'`, zero inline `<script>`/`style=`/`on*=`. |
| **Anti-Slop & DB Hygiene** | PASS | `browser_dialogs`: 0 hits; `inline_script_or_style`: 0 code hits (1 PHPDoc comment at `src/Helpers.php:18`); zero hyphens/em-dashes in page titles and visible template body text. MySQL business tables verified clean (`users=0`, `fx_audits=0`, `invoice_ledger=0`, `rate_alerts=0`, `vat_checks=0`). |
| **AbortController UX Wiring** | PASS | Verified `public/assets/js/core.js:199-201` wires `opts.signal` to `fetchOpts.signal`, and `rates.js` cleanly aborts superseded `/api/fx/series` & `/api/fx/sources` requests using sequence guards (`seriesSeq`/`sourcesSeq`). |

### Informational / Non-Blocking Notes
- `src/RateLimiter.php:37-56`: InnoDB `ON DUPLICATE KEY UPDATE` is atomic within an active window. At the exact second a window expires, a concurrent request deleting the expired row between another request's `INSERT` and `SELECT` yields a benign `hits=1` window rollover (no security bypass). Also, `POST /api/auth/login` counts both successful and failed attempts toward the 10/600s cap (conservative; optional future enhancement: reset counter on successful login).
- **Pending Stage 5 Deploy Packaging (not failures):** `.gitignore`, `.htaccess`, `public/install.php`, `public/health.php`, `Dockerfile`, `render.yaml`, `railway.json`.

---

## 4. Stage 5 Deployment File Security & Lint Smoke Check

**Date:** 2026-12-31  
**Final PHP Lint:** `33/33 files passed` (`0` errors, `0` warnings, `0` deprecations — added `public/install.php` and `public/health.php`)  
**STATUS: PASS**

| File(s) | Status | Verification Notes |
| --- | --- | --- |
| `public/install.php` | PASS | Enforces `config/installed.lock` HTTP `403` guard (`lines 179-199`) and already-installed HTTP `302` redirect to `/` (`lines 202-207`). Validates CSRF via `csrf_verify()` (`hash_equals()`). Rejects `\r`, `\n`, `\0` across fields and escapes `\`, `"`, `\t` inside double quotes via `rd_format_env_value()`. Atomic temp+`rename()` writes (`.env` `0600`, `installed.lock` `0640`). Zero `APP_KEY` or `db_pass` echo (`db_pass` input stays `value=""`). Safe PDO error code mapping (`rd_safe_db_error()`), zero raw driver messages leaked, `0` inline `<script>`/`style=`/`on*=`. |
| `public/health.php` | PASS | Sets `display_errors = 0`, `Cache-Control: no-store, private`, `nosniff`, `DENY`, `Referrer-Policy`. Verified CLI output: `{"status":"ok","app":"RateDrift","php":"8.2.12","database":"connected","tables":10,...}`. On HTTP `503`, returns only `status`, `app`, `php`, `database: "unavailable"`, `timestamp` — zero host/user/password/DSN/stack-trace leaks even if `APP_DEBUG=true`. |
| `.htaccess` & `public/.htaccess` | PASS | Both disable directory listing (`Options -Indexes`) and `ServerSignature Off`. Root `.htaccess` blocks dotfiles (except `.well-known/`), `_docs/`, `config/`, `database/`, `src/`, `templates/`, `router.php`, Docker/PaaS manifests, and `*.sql`/`*.lock`/`*.log`/`*.ini`/`*.sh`/`*.bak`/`*.swp`. `public/.htaccess` emits baseline security headers, blocks dotfiles/sensitive extensions, serves existing assets/scripts directly, and routes clean URLs to `index.php`. |
| `Dockerfile` & `docker-entrypoint.sh` | PASS | `php:8.2-apache`, minimal extensions, `ServerTokens Prod`, `TraceEnable Off`, `expose_php = Off`, `display_errors = Off`, least-privilege ownership (`root:root` `0644` code; only `/` and `/config` group-writable `0775` by `www-data` for web installer), CRLF stripped, `HEALTHCHECK` on `/health.php`. Entrypoint validates numeric `$PORT`, maps Railway `MYSQL*` vars when `DB_*` unset, and runs optional `AUTO_MIGRATE=true`. |
| `docker-compose.yml`, `render.yaml`, `railway.json` | PASS | Zero hardcoded real secrets (`docker-compose.yml` uses clearly labeled local example placeholders via env substitution; `render.yaml` uses `generateValue: true` for `APP_KEY` and `sync: false` for `DB_*`; `railway.json` verified valid JSON with `/health.php`). |
| `.env.example`, `.gitignore`, `.dockerignore` | PASS | `.env.example` contains zero secrets and documents `NO_KEY_REQUIRED`. `.gitignore` ignores `.env`, `.env.local`, `.env.*.local`, `config/installed.lock`, `*.log`, `*.tmp.*`, `vendor/`, `node_modules/` while explicitly keeping `!_docs/` and `!_docs/**` (so `_docs/screenshots/` and `_docs/demo/` remain tracked). `.dockerignore` excludes `.env`, `.env.*` (keeping `!.env.example`), `config/installed.lock`, `.git`, and media artifacts. |
