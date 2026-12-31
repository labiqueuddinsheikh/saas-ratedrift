# RateDrift — Stage 4 QA & Live Browser Test Report (Round 2 — Final)

**Project:** `d:/Daily-new-projects/projects/2026-12-31-ratedrift`  
**QA Engineer:** Role 09 — QA & Live Browser Tester  
**Round 1 Audited:** `2026-12-31T04:26:25Z` – `04:32:30Z` (`STATUS: FAIL` — 1 High, 3 Medium, 4 Low logged)  
**Round 2 Verified:** `2026-12-31T04:38:36Z` – `04:43:15Z`  
**Runtime:** PHP 8.2.12 built-in server (`http://127.0.0.1:8131`) + MySQL/MariaDB (`ratedrift`) + Headless Google Chrome via zero-dep Node.js CDP  
**Overall Verdict:** **`STATUS: PASS`** *(All 8 Round 1 defects verified FIXED live — 0 Critical, 0 High, 0 Medium, 0 Low open bugs!)*

> **Executive Summary:** Both `backend_api_dev` and `frontend_designer` landed clean surgical fixes for every Round 1 finding. Round 2 live headless Chrome CDP re-verification confirmed **`0` JS console errors, `0` uncaught exceptions, `0` CSP violations, `0` failed HTTP requests, `0 / 23` horizontal overflows** across `1440×900`, `768×1024`, and `390×844`, real **`128`-point `180d`** and **`256`-point `365d`** Frankfurter series (`stale: false`), flush-left receipt logo (`0px` delta), compact `fit-content` pills across all pages, race-free `Checking` badge transition on `/rates`, single-line 5-tile live reference strip, hyphen-free meta & VAT banner copy, `scroll-padding-top: 96px`, and honest EC VIES consultation ID guidance.

---

## 1. Round 1 → Round 2 Bug Closure Matrix

| Bug ID | Severity | Issue Summary | Round 2 Live Status | Verification Evidence |
|---|---|---|---|---|
| **BUG-01** | **HIGH** | `src/HttpClient.php:69` blocked `..` in Frankfurter `/v1/YYYY-MM-DD..YYYY-MM-DD` range paths (`180d`/`365d` degraded to 4 stale rows) | **FIXED & VERIFIED** | `/api/fx/series?base=EUR&quote=USD&days=180` → `ok: true`, `source: "frankfurter"`, `stale: false`, **`128 pts`**, `note: null` (`2026-07-03` to `2026-12-30`). `days=365` → `ok: true`, `source: "frankfurter"`, `stale: false`, **`256 pts`**, `note: null` (`2025-12-31` to `2026-12-30`). Screenshot `06-rates-desktop.png` shows the live `180d` chart with hover tooltip! |
| **BUG-02** | **MEDIUM** | `.badge` pills stretched 100% full width inside flex-column parents | **FIXED & VERIFIED** | Computed badge audit returned `0` stretched pills on `/`, `/receipt`, `/ledger`, and `/rates` *(on `/vat-check`, the `292px` `"CheckVAT fallback quota 17 / 18 hourly"` pill naturally matches its compact `292px` header action slot with `align-self: flow-start`)*. Visually verified compact jewel pills on screenshots `01`–`08`! |
| **BUG-03** | **MEDIUM** | `RateDrift` logo indented ~70px right inside `.receipt-header .stack-sm` | **FIXED & VERIFIED** | Measured live: `logoLeft: 351px`, `h1Left: 351px`, **`deltaPx: 0`**, `flushLeft: true`. Visually confirmed in `03-receipt-desktop.png`. |
| **BUG-04** | **MEDIUM** | `/rates` left stale `5 / 5 healthy` badge visible when switching to `USD/PKR` | **FIXED & VERIFIED** | Clicking `USD / PKR` immediately set `sources-summary-badge` to **`"Checking"`** with skeleton rows (`hasSkeleton: true`), then settled cleanly to **`"1 / 5 healthy"`**. |
| **BUG-05** | **LOW** | 5th live-strip tile `USD / PKR` wrapped onto 2 lines at `1440×900` | **FIXED & VERIFIED** | All 5 live-strip tiles (`USD/EUR`, `USD/GBP`, `USD/JPY`, `USD/CAD`, `USD/AUD`, all `ECB Official`) measure **`pairLines: 1`** and identical **`tileH: 100px`** height in `01-home-desktop.png`! |
| **BUG-06** | **LOW** | Hyphenated prose in `<title>`, `<meta name="description">`, and cached VAT banners | **FIXED & VERIFIED** | `<title>`: `"RateDrift \| Date Aware FX Slippage Auditor"` (0 hyphens). `<meta description>`: `"Audit invoice to payout FX drift using official central bank rates and verify EU and UK client VAT numbers."` (0 hyphens). VAT banners: `"Served from 24 hour verified VIES cache."` and `"Served from 7 day format validation cache."` (0 hyphens). |
| **BUG-07** | **LOW** | Missing `scroll-padding-top` caused sticky floating header to tuck scrolled targets | **FIXED & VERIFIED** | `getComputedStyle(document.documentElement).scrollPaddingTop === "96px"`. |
| **BUG-08** | **LOW** | EC VIES GET endpoint omits `requestIdentifier` consultation ID without requester VAT | **FIXED & VERIFIED** | Displayed honest helper copy beneath `None issued`: `"Public EC VIES lookups omit an ID unless a requester VAT number is provided."` (`07-vat-check-desktop.png`). |

---

## 2. Error Telemetry & Responsive Overflow Matrix (Round 2)

- **JS Console Errors:** `0`
- **Uncaught Exceptions:** `0`
- **CSP Violations:** `0`
- **Failed HTTP Requests (`>= 400`):** `0`
- **Horizontal Overflow (`scrollWidth <= innerWidth`):** **`0 / 23` failures**
  - Desktop `1440×900`: `/`, `/receipt/{token}`, `/ledger`, `/rates`, `/vat-check` — all `1440 / 1440` (`overflow: false`).
  - Tablet `768×1024`: `/`, `/ledger`, `/rates`, `/vat-check`, `/settings`, `/auth`, `/privacy`, `/terms`, `/receipt/{token}` — all `768 / 768` (`overflow: false`).
  - Mobile `390×844`: `/`, `/ledger`, `/rates`, `/vat-check`, `/settings`, `/auth`, `/privacy`, `/terms`, `/receipt/{token}` — all `390 / 390` (`overflow: false`).

*(Round 1 also verified `/ledger` empty state, CSV export with UTF-8 BOM & `csv_safe_cell()` formula neutralization, filter/reset/two-step delete, `/rates` alert CRUD + reload persistence, `/settings` save + reload, `/auth` tab switching, `/privacy`, `/terms`, custom `/404`, and `390×844` mobile drawer toggle — all passed!)*

---

## 3. Anti-AI Visual Critique (Direct Inspection of All 8 Refreshed Round 2 PNGs)

- **Palette & Surfaces:** Flat `#F7F7F2` Treasury Chalk canvas, `#FFFFFF` cards with full 4-sided `#DEDED5` hairlines, `#164E3B` Sovereign Pine primary actions, `#9A6700` / `#7D5300` Burnished Brass warning/spread accents (`>= 4.5:1` AA contrast). Zero background gradients, zero single-sided card borders, zero neon glow.
- **Typography & Copy:** `Manrope` + `Geist Mono` (`tabular-nums`), zero forbidden fonts (`Inter`/`Roboto`/`Arial`/`Open Sans`/`Helvetica`), zero italics, zero weight `>= 800`, zero hyphens in prose/headings/labels/meta/banners, zero buzzwords.
- **Per-Screenshot Inspection (`read_file`):**
  1. `01-home-desktop.png` (`133,511` B): Crisp hero, floating blurred header, live auditor above the fold, and 5 perfectly uniform single-line rate-strip tiles (`100px` tall each).
  2. `02-home-audit-result.png` (`139,403` B): Real `EUR→USD` weekend-rollback breakdown (`5,526.00 USD` issue basis, `5,298.50 USD` paid value, `−227.50 USD` drift, `−148.50 USD` Burnished Brass spread, compact `ECB Official` + `Prior business day` badges).
  3. `03-receipt-desktop.png` (`90,340` B): Printable statement with **flush-left `RateDrift` logo (`0px` delta)** directly above `FX audit statement`, dual fixing cards, SVG proportion bar, compact pills.
  4. `04-home-tagline-sources.png` (`110,999` B): All 27 tagline reveal words legible at `opacity: 1`, compact `Archival ledger discipline` & `Resilience status` pills, 5 uniform healthy `HTTP 200` source cards with zero toast obstruction!
  5. `05-ledger-desktop.png` (`125,402` B): Compact `Tax period audit trail` eyebrow pill, 5 crisp KPI tiles, clean filter bar, 2 real persisted invoice rows (`INV-2026-001` Open + `INV-2026-002` Paid) with aligned tabular decimals and tactile action buttons.
  6. `06-rates-desktop.png` (`97,473` B): Live **`180d` Frankfurter chart** (`2026-07-03 to 2026-12-30`, **`128 pts`**), active `180d` tab, compact `ECB Official` pill, clean dashed high/low lines, crisp dark hover tooltip (`2026-10-12 / 1.118100 USD / vs start -2.33%`).
  7. `07-vat-check-desktop.png` (`137,397` B): Compact eyebrow pill unclipped beneath floating nav, `IE6388047V` `Valid` (`GOOGLE IRELAND LIMITED`), hyphen-free `"Served from 24 hour verified VIES cache."`, honest consultation ID helper copy, history row persisted.
  8. `08-mobile-home.png` (`57,474` B): Crisp `390×844` layout — mobile header + toggle, hero, CTAs, proof chips, and top of auditor workbench all visible on first screen with zero overflow.

---

## 4. Final Visual Assets

### Screenshots (`_docs/screenshots/`)
| File | Viewport | Bytes |
|---|---|---|
| `01-home-desktop.png` | `1440×900` | `133,511` |
| `02-home-audit-result.png` | `1440×900` | `139,403` |
| `03-receipt-desktop.png` | `1440×900` | `90,340` |
| `04-home-tagline-sources.png` | `1440×900` | `110,999` |
| `05-ledger-desktop.png` | `1440×900` | `125,402` |
| `06-rates-desktop.png` | `1440×900` | `97,473` |
| `07-vat-check-desktop.png` | `1440×900` | `137,397` |
| `08-mobile-home.png` | `390×844` | `57,474` |

### Live Walkthrough Video (`_docs/demo/`)
| File | Resolution | Duration | Size | Notes |
|---|---|---|---|---|
| `demo.mp4` | `1280×720` H.264 (`yuv420p`) | **`46.2 s`** (`462` frames @ 10 fps) | **`1,767,228` bytes (`1.69 MB`)** | Re-recorded on Round 2 fixes: Home hero + single-line strip → live weekend-rollback audit → flush-left share receipt → **`180d` Frankfurter chart (`128 pts`) + hover tooltip + `5/5` source table** → EU VIES `IE6388047V` with consultation note → Ledger modal → Mobile `390×844`. Verified via `ffprobe` and sampled video frames (`read_file`). |

---

## 5. Open Bugs
**None.** (`0` Critical / `0` High / `0` Medium / `0` Low)

---

## 6. Post-QA Database Cleanup & Server Teardown

All temporary QA rows and rate-limit keys removed and verified via MySQL:
- `fx_audits`: **`0`**
- `invoice_ledger`: **`0`**
- `rate_alerts`: **`0`**
- `vat_checks`: **`0`**
- `users`: **`0`**
- `api_cache` (`rl:*`): **`0`**
- Legitimate live caches preserved: `fx_rates_cache=273`, `currencies_meta=283`, `api_cache=9`, `source_health_log=36`.

Temporary PHP daemon on `127.0.0.1:8131` stopped cleanly (`task-118` cancelled; zero `Listen` sockets).
