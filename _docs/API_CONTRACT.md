# RateDrift — Verified API Contract

**Project:** `2026-12-31-ratedrift` (`RateDrift`)  
**Domain:** Currency Exchange & Cross-Border Freelancer Compliance  
**Verification Date:** `2026-12-31` (UTC `04:06–04:10`)  
**Verifier:** Role 04 — API & Real-Data Scout (`C:\xampp\php\php.exe`, PHP `8.2.12`)  
**Overall Auth Status:** **`NO_KEY_REQUIRED`** (100% free, zero-account, HTTPS-only, commercial-safe public endpoints)

---

## 1. Local `.env` Vault Check (Key Names Only — Zero Secret Values)

Audited strictly against `allowed_env_paths` in `d:/Daily-new-projects/_agency/config/agency-config.json`:

- `d:/Daily-new-projects/_agency/config/api-keys.env` — `EXISTS`
  - External FX / Compliance keys (`ALPHAVANTAGE_API_KEY`, `FINNHUB_API_KEY`, `EXCHANGERATE_API_KEY`, etc.): **ALL `EMPTY`** (17/17 external data keys empty; only `SLACK_APP_TOKEN` and `SLACK_BOT_TOKEN` are `SET` for agency comms).
- `D:/daily-linkedin-posts-pipeline/.env` — `FILE_MISSING`.

**Required `.env` variables for RateDrift:**

| Variable | Required? | Purpose |
|---|---|---|
| *(none for external APIs)* | `NO_KEY_REQUIRED` | All approved FX, historical, central-bank, and VAT/VIES endpoints work keyless over HTTPS. |

---

## 2. Approved Real APIs (Live-Tested & Security-Vetted)

Every request below passed all 5 security checks:
1. `https://` scheme only (no `http://` hops or downgrades).
2. Strict TLS verification (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`, `CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA`).
3. Structured data-only `Content-Type` (`application/json`, `text/xml`, or `text/plain` pipe-delimited official central bank feed — zero HTML traps, zero parked pages, zero bot challenges, zero executables).
4. Response size `<= 2 MB` (strict cap) and timeout `<= 8s` (tested under `<= 10s` / `<= 5 MB` guard).
5. Genuinely free, no-auth (`Auth: No`), commercial-safe terms, and live freshness verified against `2026-12-30` / `2026-12-31`.

**Standard Request Headers (all outbound calls):**
```http
User-Agent: RateDrift/1.0 (+https://github.com/labiqueuddinsheikh/saas-ratedrift)
Accept: application/json, application/xml, text/xml, text/plain
```

---

### A. Official Reference FX Rates (ECB-Sourced)

#### A1. Frankfurter v1 — **PRIMARY FX Engine**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness Observed |
|---|---|---:|---|---|---:|---|
| Latest Rates (any base) | `GET https://api.frankfurter.dev/v1/latest?base=EUR&symbols=USD,GBP,JPY,CAD,AUD` | 200 | `application/json; charset=utf-8` | 122 | 1430 ms | `date: "2026-12-30"` |
| Non-EUR Base Check | `GET https://api.frankfurter.dev/v1/latest?base=USD&symbols=EUR,GBP,JPY` | 200 | `application/json; charset=utf-8` | 98 | 1031 ms | `date: "2026-12-30"` |
| Historical Date | `GET https://api.frankfurter.dev/v1/2026-11-15?base=EUR&symbols=USD,GBP` | 200 | `application/json; charset=utf-8` | 84 | 1245 ms | `date: "2026-11-13"` (auto-resolves prior ECB business day for weekend) |
| Weekend Date Rollback | `GET https://api.frankfurter.dev/v1/2026-12-26?base=EUR&symbols=USD` | 200 | `application/json; charset=utf-8` | ~63 | — | `date: "2026-12-24"` (holiday/weekend auto-rollback) |
| Date Range Series | `GET https://api.frankfurter.dev/v1/2026-10-01..2026-12-30?base=EUR&symbols=USD,GBP` | 200 | `application/json; charset=utf-8` | 2747 | 1263 ms | `start_date: "2026-10-01"`, `end_date: "2026-12-30"` (**64** ECB business days) |
| Supported Currencies | `GET https://api.frankfurter.dev/v1/currencies` | 200 | `application/json; charset=utf-8` | 703 | 1059 ms | 30 ISO currency codes |

**Observed Response Shapes:**
- **Latest / Single Date:**
  ```json
  {
    "amount": 1,
    "base": "EUR",
    "date": "2026-12-30",
    "rates": { "AUD": 1.637, "CAD": 1.5303, "GBP": 0.83448, "JPY": 172.23, "USD": 1.0597 }
  }
  ```
  Field paths: `$.amount`, `$.base`, `$.date` (**effective ECB fixing date — may precede requested weekend/holiday date**), `$.rates.<ISO>`.
- **Date Range (`YYYY-MM-DD..YYYY-MM-DD`):**
  ```json
  {
    "amount": 1,
    "base": "EUR",
    "start_date": "2026-10-01",
    "end_date": "2026-12-30",
    "rates": {
      "2026-10-01": { "GBP": 0.85373, "USD": 1.1298 },
      "2026-12-30": { "GBP": 0.83448, "USD": 1.0597 }
    }
  }
  ```
  Field paths: `$.start_date`, `$.end_date`, `$.rates.<YYYY-MM-DD>.<ISO>`.
- **Error Behavior (invalid symbol / missing):** HTTP `404`, `{"message":"not found"}`.
- **Cache/Edge Headers:** `cache-control: public, max-age=86400`, `cf-cache-status: HIT`, `etag`. Zero rate-limit headers exposed; respect daily ECB update cadence.
- **Query Params:** `base` (3-letter uppercase ISO, e.g. `EUR`, `USD`), `symbols` (comma-separated uppercase ISO list).

---

#### A2. ECB Direct Reference XML — **SECONDARY FX Fallback (Authoritative Primary Source)**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness Observed |
|---|---|---:|---|---|---:|---|
| Daily Fixing XML | `GET https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml` | 200 | `text/xml` | 1546 | 1217 ms | `time="2026-12-30"` (`last-modified: Wed, 30 Dec 2026 14:56:24 GMT`) |
| 90-Day History XML | `GET https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml` | 200 | `text/xml` | 68416 | 1367 ms | **63** business days (`2026-12-30` back to `2026-10-02`) |

**Exact XML Structure & Namespaces:**
- Default namespace: `http://www.ecb.int/vocabulary/2002-08-01/eurofxref`
- Prefix `gesmes`: `http://www.gesmes.org/xml/2002-08-01`
- Path: `<gesmes:Envelope>` → `<Cube>` → `<Cube time="YYYY-MM-DD">` → `<Cube currency="ISO" rate="DECIMAL"/>`
- **Live Currency Count:** **29** non-EUR currencies (`USD, JPY, CZK, DKK, GBP, HUF, PLN, RON, SEK, CHF, ISK, NOK, TRY, AUD, BRL, CAD, CNY, HKD, IDR, ILS, INR, KRW, MXN, MYR, NZD, PHP, SGD, THB, ZAR`), plus implicit `EUR = 1.0`.
- **Safe PHP Parsing (mandatory):** Always parse with `LIBXML_NONET | LIBXML_NOCDATA` (blocks XXE / external network entity loading):
  ```php
  libxml_use_internal_errors(true);
  $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
  $date = (string)$xml->Cube->Cube['time'];
  foreach ($xml->Cube->Cube->Cube as $node) {
      $rates[(string)$node['currency']] = (float)$node['rate'];
  }
  $rates['EUR'] = 1.0;
  ```
- **Non-EUR base conversion:** `rate(base→target) = eurRates[target] / eurRates[base]`. (Check divisor `> 0`.)
- **Cache Headers:** `cache-control: max-age=300`, `last-modified`. Published weekdays ~16:00 CET.

---

#### A3. VATComply Rates — **TERTIARY FX Fallback (ECB Mirror)**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness Observed |
|---|---|---:|---|---|---:|---|
| Latest Rates | `GET https://api.vatcomply.com/rates?base=EUR` | 200 | `application/json` | 435 | 2039 ms | `date: "2026-12-30"` (30 currencies incl. `EUR: 1`) |

- **Field Paths:** `$.date`, `$.base`, `$.rates.<ISO>`.
- **Cache Headers:** `cache-control: public, max-age=300`.
- **Notes:** Matches ECB daily fixing verbatim (`USD: 1.0597`, `GBP: 0.83448`, `JPY: 172.23`).

---

### B. Extended Global Currencies (150+ Fiat + Crypto — PKR, INR, AED, SAR, etc.)

#### B1. fawazahmed0 `currency-api` — **Extended Currency Engine (Primary: jsDelivr CDN, Mirror: Cloudflare Pages)**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness Observed |
|---|---|---:|---|---|---:|---|
| Latest (jsDelivr) | `GET https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/eur.json` | 200 | `application/json; charset=utf-8` | 7563 | 837 ms | `date: "2026-12-30"`, **341** codes |
| Historical Date (jsDelivr) | `GET https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@2026-11-15/v1/currencies/usd.json` | 200 | `application/json; charset=utf-8` | 7468 | 1042 ms | `date: "2026-11-15"`, **338** codes |
| Holiday/Weekend Date | `GET https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@2026-12-25/v1/currencies/usd.json` | 200 | `application/json; charset=utf-8` | 7519 | 856 ms | `date: "2026-12-25"` (daily snapshot published even on holidays!) |
| Currency Name Map | `GET https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies.json` | 200 | `application/json; charset=utf-8` | 8308 | 843 ms | **341** lowercase-code → display name entries |
| **Failover Latest (Pages)** | `GET https://latest.currency-api.pages.dev/v1/currencies/eur.json` | 200 | `application/json` | 7563 | 1070 ms | `date: "2026-12-30"` (exact mirror) |
| **Failover Historical (Pages)** | `GET https://2026-11-15.currency-api.pages.dev/v1/currencies/usd.json` | 200 | `application/json` | 7468 | 1503 ms | `date: "2026-11-15"` (exact mirror) |

**Observed Response Shape (note: LOWERCASE keys!):**
```json
{
  "date": "2026-12-30",
  "eur": { "usd": 1.06274257, "gbp": 0.83476223, "pkr": 294.96756227, "inr": 99.51285305, "aed": 3.90292209, "jpy": 172.72861182 }
}
```
- **Field Paths:** `$.date`, `$.<lowercase_base>.<lowercase_quote>`.
- **Verified Emerging-Market Coverage:** `pkr` (`276.538064` USD→PKR on `2026-11-15`; `294.96756227` EUR→PKR on `2026-12-30`), `inr`, `aed`, `sar` — all present!
- **Source Labeling Rule (Critical for Accuracy):** fawazahmed0 reflects **market composite rates** (`EUR/USD: 1.06274257` vs ECB official fixing `1.0597` on `2026-12-30`). The UI **MUST** display the exact source badge (`ECB Official Fixing` vs `Global Market Composite`) and never silently mix them in a single invoice audit trail without disclosure.
- **Cache Headers:** `cache-control: public, max-age=604800, s-maxage=43200`, `x-cache: HIT, HIT`. No key, no rate-limit quota.

---

### C. Central Bank Cross-Check Feed

#### C1. Czech National Bank (CNB) `daily.txt` — **Independent Central Bank Cross-Check**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness Observed |
|---|---|---:|---|---|---:|---|
| Latest Daily Fixing | `GET https://www.cnb.cz/en/financial-markets/foreign-exchange-market/central-bank-exchange-rate-fixing/central-bank-exchange-rate-fixing/daily.txt` | 200 | `text/plain;charset=UTF-8` | 879 | 1323 ms | `30 Dec 2026 #249` (`last-modified: Thu, 31 Dec 2026 04:05:00 GMT`) |
| Historical (`DD.MM.YYYY`) | `GET https://www.cnb.cz/en/financial-markets/foreign-exchange-market/central-bank-exchange-rate-fixing/central-bank-exchange-rate-fixing/daily.txt?date=15.11.2026` | 200 | `text/plain;charset=UTF-8` | ~879 | 1688 ms | `13 Nov 2026 #219` (auto-resolves prior business day) |

**Exact Verified Format (32 lines total):**
- **Line 0 (Date & Fixing #):** `30 Dec 2026 #249`
- **Line 1 (Header):** `Country|Currency|Amount|Code|Rate`
- **Lines 2+ (Pipe-delimited `|`, dot decimal `.`):**
  ```text
  Australia|dollar|1|AUD|14.957
  EMU|euro|1|EUR|24.490
  Hungary|forint|100|HUF|6.739
  Japan|yen|100|JPY|14.214
  South Korea|won|100|KRW|1.733
  United Kingdom|pound|1|GBP|29.347
  USA|dollar|1|USD|23.108
  ```
- **MANDATORY Normalization Formula:** Some currencies use `Amount = 100` (observed: `HUF`, `JPY`, `KRW`) — **NEVER** ignore the `Amount` column!
  ```php
  $czkPerOneUnit[$code] = (float)$rate / (float)$amount;
  $czkPerOneUnit['CZK'] = 1.0;
  // Cross-rate between any two currencies A -> B:
  $rateAtoB = $czkPerOneUnit[$base] / $czkPerOneUnit[$quote];
  ```
- **Cross-Check Variance Example (`2026-12-30`):** CNB `EUR/CZK = 24.490` vs ECB `EUR/CZK = 24.489` (real `0.004%` central-bank fixing variance — ideal for RateDrift's official spread/audit check!).
- **Cache Headers:** `cache-control: max-age=86400`.

---

### D. EU / UK VAT Number Validation (B2B Reverse-Charge Compliance)

#### D1. Official European Commission VIES REST API — **PRIMARY VAT Validator**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness / Result |
|---|---|---:|---|---|---:|---|
| Valid EU VAT | `GET https://ec.europa.eu/taxation_customs/vies/rest-api/ms/IE/vat/6388047V` | 200 | `application/json` | 551 | 1234 ms | `isValid: true`, `userError: "VALID"`, `requestDate: "2026-12-31T04:06:16.289Z"` |
| Invalid EU VAT | `GET https://ec.europa.eu/taxation_customs/vies/rest-api/ms/DE/vat/123456789` | 200 | `application/json` | 492 | 1130 ms | `isValid: false`, `userError: "INVALID"` |
| Malformed Country/VAT | `GET https://ec.europa.eu/taxation_customs/vies/rest-api/ms/XX/vat/INVALID` | 200 | `application/json` | ~490 | — | `isValid: false`, `userError: "INVALID_INPUT"` |

**Exact Observed Response Shape:**
```json
{
  "isValid": false,
  "requestDate": "2026-12-31T04:10:02.839Z",
  "userError": "INVALID",
  "name": "---",
  "address": "---",
  "requestIdentifier": "",
  "originalVatNumber": "123456789",
  "vatNumber": "123456789",
  "viesApproximate": {
    "name": "---", "street": "---", "postalCode": "---", "city": "---", "companyType": "---",
    "matchName": 3, "matchStreet": 3, "matchPostalCode": 3, "matchCity": 3, "matchCompanyType": 3
  }
}
```
**Critical Parsing Rules:**
- **EU VIES returns HTTP `200` for BOTH valid and invalid numbers.** Always evaluate `isValid === true && userError === 'VALID'`.
- Map `userError` honestly:
  - `VALID` → Valid active EU VAT
  - `INVALID` → Not registered / inactive in VIES
  - `INVALID_INPUT` → Malformed country prefix or VAT syntax
  - `MS_UNAVAILABLE`, `GLOBAL_MAX_CONCURRENT_REQ`, `SERVICE_UNAVAILABLE`, `TIMEOUT`, etc. → **Indeterminate / Upstream Busy** (retry or failover — **never** report as "invalid"!)
- Treat literal `"---"` in `name` / `address` as `null` (not disclosed by member state or invalid).
- Preserve `requestDate` (UTC ISO timestamp) and `requestIdentifier` (audit consultation ID when present) in MySQL for compliance evidence.
- **Note on Northern Ireland (`XI`):** Strip leading 2-letter uppercase country code (`^[A-Z]{2}`), passing `ms` + digits/alphanumerics URL-encoded (`rawurlencode`). Greece uses `EL` (not `GR`). GB mainland is **not** in EU VIES (route `GB` to CheckVAT format check D3b).
- **Cache Headers:** `cache-control: no-store`.

---

#### D2. VATComply VAT Endpoint — **SECONDARY VAT Fallback**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Freshness / Result |
|---|---|---:|---|---|---:|---|
| Valid EU VAT | `GET https://api.vatcomply.com/vat?vat_number=IE6388047V` | 200 | `application/json` | 151 | 1295 ms | `valid: true`, `name: "GOOGLE IRELAND LIMITED"` |
| Invalid EU VAT | `GET https://api.vatcomply.com/vat?vat_number=DE123456789` | 200 | `application/json` | 89 | 1539 ms | `valid: false`, `name: "---"`, `address: "---"` |

- **Field Paths:** `$.valid`, `$.vat_number`, `$.country_code`, `$.name`, `$.address`.
- **Cache Headers:** `cache-control: private, no-store`. Normalize `"---"` to `null`.

---

#### D3. CheckVAT — **TERTIARY VAT Fallback & Free UK (`GB`) Format Check**
| Endpoint | Exact Live-Tested URL | HTTP | CT | Bytes | Latency | Caveat |
|---|---|---:|---|---|---:|---|
| Live EU Check | `GET https://checkvatnumber.co.uk/api/v1/check/DE123456789` | 200 | `application/json; charset=utf-8` | 647 | 1121 ms | **Free tier capped at `20 checks/hr/IP`**, then paid x402 (`$0.005 USDC`). **Never pay / never retry past HTTP 402/429!** |
| UK/EU Format Check | `GET https://checkvatnumber.co.uk/api/v1/format/GB123456789` | 200 | `application/json; charset=utf-8` | 205 | 1462 ms | Free stateless modulus check-digit validator (`formatValid: false`, `message`) |

- **Live Check Field Paths:** `$.vatNumber`, `$.country`, `$.countryName`, `$.valid`, `$.formatValid`, `$.name`, `$.address`, `$.source`, `$.consultationNumber`, `$.checkedAt`, `$.message`, `$.recordUrl`.
- **Format Check Field Paths:** `$.input`, `$.formatValid`, `$.country`, `$.vatNumber`, `$.checkDigits`, `$.message`.
- **Hard Guardrail:** Track local usage counter in MySQL — halt calls to `/api/v1/check/` once reaching `18/hr` to stay safely within the free tier, and immediately abort on HTTP `402` or `429`.

---

## 3. Explicitly Rejected Endpoints (DO NOT USE)

| Service | Tested URL | HTTP | Exact Rejection Reason |
|---|---|---:|---|
| AllRatesToday Central Bank API | `https://allratestoday.com/api/v1/central-bank/ecb/latest` | `401` | Requires paid Bearer API key (`"Authentication required..."`) despite catalog listing `auth=No`. |
| Quotelinks Exchange Rates API | `https://api.quotelinks.com/v1/fx/latest?base=EUR&symbols=USD,GBP,JPY` | `200` | **License REJECT:** ToS explicitly restricts API to *"personal, non-commercial use, and redistribution of the data obtained from it is not allowed"*. |

---

## 4. Exact Failover Chains

```text
[ECB Official Reference Rates — Latest / Historical / Range (30 ISO currencies)]
  1. Frankfurter v1  (https://api.frankfurter.dev/v1/...)
  2. ECB Direct XML  (eurofxref-daily.xml or eurofxref-hist-90d.xml, LIBXML_NONET)
  3. VATComply Rates (https://api.vatcomply.com/rates?base=EUR, latest only)
  4. Last cached real MySQL snapshot (flagged stale=true + exact effective_date & fetched_at_utc)

[Extended Global Currencies — 150+ / 341 codes (PKR, INR, AED, SAR, etc.)]
  1. fawazahmed0 via jsDelivr CDN (cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@...)
  2. fawazahmed0 via Cloudflare Pages (latest|YYYY-MM-DD.currency-api.pages.dev/...)
  3. Last cached real MySQL snapshot (flagged stale=true + exact source="market_composite")

[Independent Central Bank Cross-Check / Spread Verification]
  1. CNB daily.txt (https://www.cnb.cz/.../daily.txt[?date=DD.MM.YYYY], Amount-normalized)
  -> If unavailable, omit cross-check delta honestly ("CNB feed temporarily unavailable").

[EU VAT Validation (all 27 EU states + XI)]
  1. Official EC VIES REST (ec.europa.eu/taxation_customs/vies/rest-api/ms/{CC}/vat/{NUM})
  2. VATComply VAT Proxy  (api.vatcomply.com/vat?vat_number={FULL})
  3. CheckVAT Live Check  (checkvatnumber.co.uk/api/v1/check/{FULL} — max 18/hr local cap!)
  4. Honest error state   ("VIES verification temporarily unavailable — retry later")
     (Never return fake valid/invalid status!)

[UK (GB) VAT Format & Check-Digit Validation]
  1. Local strict modulus check-digit verification OR CheckVAT /api/v1/format/{NUM}
  -> Clearly label output as "Format/Check-Digit Only (UK HMRCs live lookup not via EU VIES)".
```

---

## 5. Recommended MySQL Caching TTLs & Immutable-History Strategy

| Data Type | Recommended TTL | Key / Uniqueness | Policy |
|---|---|---|---|
| **Latest FX Rates** (Frankfurter / ECB / VATComply) | `6 hours` | `(source, base_code)` | ECB updates once per weekday ~16:00 CET; refresh proactively after `15:30 UTC` or on cache expiry. |
| **Extended Latest FX** (fawazahmed0) | `6 hours` | `(source, base_code)` | Daily CDN build; cache keeps latency `<10ms` and shields against transient CDN outages. |
| **Historical FX — Past Date** (`date < today - 1 day`) | **IMMUTABLE (never expire)** | `(source, base_code, effective_date)` | Central bank and daily closing fixings for past dates do not change. Write once, serve forever from MySQL! |
| **Historical FX Range Series** | **IMMUTABLE per business day** | `(source, base_code, effective_date, quote_code)` | Store individual daily rows so overlapping range queries hit MySQL with zero redundant API calls. |
| **Currency Metadata List** (`currencies`, `currencies.json`) | `7 days` | `(source, code)` | Refresh weekly. |
| **CNB Daily Cross-Check** | `12 hours` (latest) / **IMMUTABLE** (past dates) | `(effective_date, code)` | Store normalized `czk_per_unit = rate / amount` + original `amount` & fixing `#`. |
| **EU VIES / VAT Validation Result** | `24 hours` | `(vat_normalized)` (append-only audit log for invoice checks) | Cache active/inactive lookups for 24h to respect EC rate limits; **never** cache `MS_UNAVAILABLE` / transient errors longer than `2 minutes`. Always store & display `checked_at_utc` + `request_identifier`. |
| **CheckVAT Format Result** | `7 days` | `(vat_normalized)` | Stateless check-digit result. |

---

## 6. Graceful Error & Timeout Degradation Rules

1. **Zero Fabricated Data:** NEVER fall back to hardcoded exchange rates, static VAT valid flags, fake historical curves, or synthetic timestamps.
2. **Stale-While-Error (FX Only):** If all upstream providers in a failover chain fail/timeout:
   - Return the **most recent real cached MySQL snapshot** with HTTP `200`, `is_stale: true`, `effective_date`, `fetched_at_utc`, `source_name`, and a clear UI warning badge (e.g., *"Upstream temporarily unavailable — showing last verified ECB fixing from 2026-12-30, fetched 2026-12-31 04:06 UTC"*).
   - If NO real snapshot exists in MySQL yet, return HTTP `503` with an honest retryable error message — zero fake placeholder numbers.
3. **VAT Indeterminate Rule:** If EU VIES, VATComply, and CheckVAT fail or return `MS_UNAVAILABLE` / `GLOBAL_MAX_CONCURRENT_REQ` / `TIMEOUT`, return `status: "unavailable"` (distinct from `"valid"` and `"invalid"`), log the exact upstream code, and let the user retry.
4. **Source Transparency:** Always surface `source`, `effective_date` (noting when a weekend/holiday resolves to Friday's fixing), and `fetched_at_utc` in both JSON API responses and UI tables/exports.
5. **Input Validation Before Outbound Fetch:** Whitelist `base`/`quote` to `^[A-Z]{3}$` (or `^[a-z0-9]{2,10}$` for fawazahmed0), dates to strict `YYYY-MM-DD` not in the future, and VAT inputs to `^[A-Z]{2}[A-Z0-9]{2,14}$` (after stripping spaces/hyphens/dots) to eliminate SSRF and path-injection vectors.

---

## 7. Mandatory Outbound HTTP & Parser Security Rules

Every PHP HTTP client call in RateDrift **MUST** enforce:

```php
$ch = curl_init($validatedHttpsUrl);
$opts = [
    CURLOPT_RETURNTRANSFER   => false,
    CURLOPT_FOLLOWLOCATION   => true,
    CURLOPT_MAXREDIRS        => 3,
    CURLOPT_CONNECTTIMEOUT   => 4,
    CURLOPT_TIMEOUT          => 8,              // Hard cap <= 8s
    CURLOPT_SSL_VERIFYPEER   => true,           // Strict TLS required
    CURLOPT_SSL_VERIFYHOST   => 2,              // Strict CN/SAN match
    CURLOPT_PROTOCOLS        => CURLPROTO_HTTPS,
    CURLOPT_REDIR_PROTOCOLS  => CURLPROTO_HTTPS,// Block HTTPS->HTTP downgrades
    CURLOPT_ENCODING         => '',
    CURLOPT_HTTPHEADER       => [
        'User-Agent: RateDrift/1.0 (+https://github.com/labiqueuddinsheikh/saas-ratedrift)',
        'Accept: application/json, application/xml, text/xml, text/plain',
    ],
    CURLOPT_WRITEFUNCTION    => static function ($ch, string $chunk) use (&$body, &$overflow): int {
        $maxBytes = 2 * 1024 * 1024;            // Hard cap <= 2 MB
        if (strlen($body) + strlen($chunk) > $maxBytes) {
            $overflow = true;
            return 0;
        }
        $body .= $chunk;
        return strlen($chunk);
    },
];
if (defined('CURLSSLOPT_NATIVE_CA') && defined('CURLOPT_SSL_OPTIONS')) {
    $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
}
curl_setopt_array($ch, $opts);
```

- **Note:** PHP 8.2's constant is **`CURLOPT_SSL_OPTIONS`** (with underscore).
- **Content-Type Guard:** Verify final response `Content-Type` starts with one of `application/json`, `text/xml`, `application/xml`, or `text/plain` (CNB `daily.txt` only); reject `text/html` or binary downloads immediately.
- **Allowlisted Hosts Only:** Permit outbound requests strictly to:
  - `api.frankfurter.dev`
  - `www.ecb.europa.eu`
  - `api.vatcomply.com`
  - `cdn.jsdelivr.net` (path prefix `/npm/@fawazahmed0/currency-api@`)
  - `latest.currency-api.pages.dev` & `YYYY-MM-DD.currency-api.pages.dev`
  - `www.cnb.cz`
  - `ec.europa.eu` (path prefix `/taxation_customs/vies/rest-api/`)
  - `checkvatnumber.co.uk` (path prefix `/api/v1/`)
- **XML Safety:** Always parse ECB XML with `LIBXML_NONET | LIBXML_NOCDATA` — never enable external entities or DTD fetching.
- **Zero Remote Code Execution:** Only parse structured JSON, XML, and CNB pipe-delimited text into typed floats/strings; never pass API values to `eval`, `exec`, shell commands, or unescaped HTML (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` on output).
