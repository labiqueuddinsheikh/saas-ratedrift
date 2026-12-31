<?php

declare(strict_types=1);

/**
 * Multi-source FX Rate Engine with strict failover, immutable historical caching,
 * central-bank source attribution, cross-source health logging, and graceful degradation.
 */
final class FxRateService
{
    public const SOURCE_FRANKFURTER = 'frankfurter';
    public const SOURCE_ECB_XML = 'ecb_xml';
    public const SOURCE_VATCOMPLY = 'vatcomply';
    public const SOURCE_CNB = 'cnb';
    public const SOURCE_FAWAZ = 'fawazahmed0';

    public const SOURCE_LABELS = [
        self::SOURCE_FRANKFURTER => 'ECB Official Fixing (via Frankfurter)',
        self::SOURCE_ECB_XML => 'European Central Bank Direct XML',
        self::SOURCE_VATCOMPLY => 'ECB Official Mirror (VATComply)',
        self::SOURCE_CNB => 'Czech National Bank Fixing',
        self::SOURCE_FAWAZ => 'Global Market Composite (fawazahmed0)',
        'identity' => 'Identity (same currency)',
    ];

    public const SOURCE_BADGES = [
        self::SOURCE_FRANKFURTER => 'ECB Official',
        self::SOURCE_ECB_XML => 'ECB Direct',
        self::SOURCE_VATCOMPLY => 'ECB Mirror',
        self::SOURCE_CNB => 'CNB Official',
        self::SOURCE_FAWAZ => 'Market Composite',
        'identity' => 'Same Currency',
    ];

    /** @var list<string> Official 30 ECB currencies supported by Frankfurter / ECB / VATComply */
    public const ECB_CURRENCIES = [
        'AUD', 'BRL', 'CAD', 'CHF', 'CNY', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD',
        'HUF', 'IDR', 'ILS', 'INR', 'ISK', 'JPY', 'KRW', 'MXN', 'MYR', 'NOK',
        'NZD', 'PHP', 'PLN', 'RON', 'SEK', 'SGD', 'THB', 'TRY', 'USD', 'ZAR',
    ];

    private const LATEST_TTL_SECONDS = 21600;     // 6 hours
    private const CURRENCIES_TTL_SECONDS = 604800; // 7 days
    private const SOURCES_TTL_SECONDS = 900;       // 15 minutes
    private const CNB_TTL_SECONDS = 43200;         // 12 hours

    private const CNB_DAILY_URL = 'https://www.cnb.cz/en/financial-markets/foreign-exchange-market/central-bank-exchange-rate-fixing/central-bank-exchange-rate-fixing/daily.txt';
    private const ECB_DAILY_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    private const ECB_HIST_90D_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';
    private const VATCOMPLY_RATES_URL = 'https://api.vatcomply.com/rates?base=EUR';

    private PDO $pdo;
    private HttpClient $http;

    /** @var array<string, array<string, mixed>> Per-request memoized upstream payloads */
    private array $memoryCache = [];

    public function __construct(?PDO $pdo = null, ?HttpClient $http = null)
    {
        $this->pdo = $pdo ?? db();
        $this->http = $http ?? new HttpClient();
    }

    /**
     * Check if a currency code is in the 30 official ECB reference set.
     */
    public function isEcbCurrency(string $code): bool
    {
        return in_array(strtoupper($code), self::ECB_CURRENCIES, true);
    }

    /**
     * Return human-readable label for a provider source identifier.
     */
    public static function sourceLabel(string $source): string
    {
        return self::SOURCE_LABELS[$source] ?? $source;
    }

    /**
     * Return short UI badge label for a provider source identifier.
     */
    public static function sourceBadge(string $source): string
    {
        return self::SOURCE_BADGES[$source] ?? $source;
    }

    /**
     * Fetch supported currency catalog from MySQL (refreshing live every 7 days).
     *
     * @return list<array{code:string,name:string,is_ecb:bool,source:string}>
     */
    public function getCurrencies(bool $ecbOnly = false, string $query = '', bool $forceRefresh = false): array
    {
        $needsRefresh = $forceRefresh;
        if (!$needsRefresh) {
            $stmt = $this->pdo->query('SELECT COUNT(*) AS cnt, MAX(updated_at) AS max_upd FROM currencies_meta');
            $row = $stmt ? $stmt->fetch() : false;
            $count = (int) ($row['cnt'] ?? 0);
            $maxUpd = $row['max_upd'] ?? null;

            if ($count < 25 || !$maxUpd) {
                $needsRefresh = true;
            } else {
                $age = time() - strtotime((string) $maxUpd . ' UTC');
                if ($age >= self::CURRENCIES_TTL_SECONDS) {
                    $needsRefresh = true;
                }
            }
        }

        if ($needsRefresh) {
            $this->refreshCurrencies();
        }

        $sql = 'SELECT code, name, is_ecb, source FROM currencies_meta WHERE 1=1';
        $params = [];

        if ($ecbOnly) {
            $sql .= ' AND is_ecb = 1';
        }

        $q = trim($query);
        if ($q !== '') {
            $escaped = addcslashes($q, "\\%_");
            $like = '%' . $escaped . '%';
            $sql .= " AND (code LIKE ? ESCAPE '\\\\' OR name LIKE ? ESCAPE '\\\\')";
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY is_ecb DESC, code ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'is_ecb' => (bool) $row['is_ecb'],
                'source' => (string) $row['source'],
            ];
        }

        // If upstream was completely unreachable on a brand-new DB, return empty list honestly (no fake catalog).
        return $out;
    }

    /**
     * Refresh currencies_meta from Frankfurter (ECB official) + fawazahmed0 (global extended).
     */
    public function refreshCurrencies(): int
    {
        $entries = [];

        // 1. Official ECB currencies via Frankfurter
        $ffRes = $this->http->getJson('https://api.frankfurter.dev/v1/currencies');
        $this->logHealth(
            self::SOURCE_FRANKFURTER,
            'currencies',
            $ffRes['status'],
            $ffRes['latency_ms'],
            null,
            $ffRes['ok'] ? 'ok' : 'error',
            $ffRes['error']
        );

        if ($ffRes['ok'] && is_array($ffRes['data'])) {
            foreach ($ffRes['data'] as $code => $name) {
                $iso = normalize_currency((string) $code);
                if ($iso === null || !is_string($name)) {
                    continue;
                }
                $entries[$iso] = [
                    'code' => $iso,
                    'name' => mb_substr(trim($name), 0, 120),
                    'is_ecb' => 1,
                    'source' => self::SOURCE_FRANKFURTER,
                ];
            }
        }

        // 2. Extended global currencies via fawazahmed0 (jsDelivr -> Pages mirror)
        $fwRes = $this->http->getJson('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies.json');
        if (!$fwRes['ok']) {
            $fwRes = $this->http->getJson('https://latest.currency-api.pages.dev/v1/currencies.json');
        }
        $this->logHealth(
            self::SOURCE_FAWAZ,
            'currencies',
            $fwRes['status'],
            $fwRes['latency_ms'],
            null,
            $fwRes['ok'] ? 'ok' : 'error',
            $fwRes['error']
        );

        if ($fwRes['ok'] && is_array($fwRes['data'])) {
            foreach ($fwRes['data'] as $code => $name) {
                // Schema stores CHAR(3): keep clean 3-letter alphabetic codes only.
                $raw = strtolower(trim((string) $code));
                if (preg_match('/^[a-z]{3}$/', $raw) !== 1 || !is_string($name)) {
                    continue;
                }
                $iso = strtoupper($raw);
                $displayName = trim($name);
                if ($displayName === '') {
                    continue;
                }
                if (!isset($entries[$iso])) {
                    $entries[$iso] = [
                        'code' => $iso,
                        'name' => mb_substr($displayName, 0, 120),
                        'is_ecb' => $this->isEcbCurrency($iso) ? 1 : 0,
                        'source' => self::SOURCE_FAWAZ,
                    ];
                }
            }
        }

        if ($entries === []) {
            return 0;
        }

        $now = utc_now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO currencies_meta (code, name, is_ecb, source, updated_at)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               name = VALUES(name),
               is_ecb = VALUES(is_ecb),
               source = VALUES(source),
               updated_at = VALUES(updated_at)'
        );

        $saved = 0;
        foreach ($entries as $item) {
            $stmt->execute([
                $item['code'],
                $item['name'],
                $item['is_ecb'],
                $item['source'],
                $now,
            ]);
            $saved++;
        }

        return $saved;
    }

    /**
     * Fetch an official or global market FX rate for a pair and optional historical date.
     *
     * @return array{
     *   ok:bool,
     *   base:string,
     *   quote:string,
     *   rate:?float,
     *   source:?string,
     *   source_label:?string,
     *   source_badge:?string,
     *   requested_date:string,
     *   effective_date:?string,
     *   is_immutable:bool,
     *   is_weekend_fallback:bool,
     *   stale:bool,
     *   fetched_at:?string,
     *   cached:bool,
     *   error:?string
     * }
     */
    public function getRate(
        string $base,
        string $quote,
        ?string $date = null,
        ?string $preferredSource = null,
        bool $forceRefresh = false
    ): array {
        $baseCode = normalize_currency($base);
        $quoteCode = normalize_currency($quote);
        $today = gmdate('Y-m-d');
        $requestedDate = ($date !== null && trim($date) !== '') ? trim($date) : $today;
        $isHistorical = ($date !== null && trim($date) !== '' && $requestedDate < $today);

        if ($baseCode === null || $quoteCode === null) {
            return $this->emptyRateError($base, $quote, $requestedDate, 'Invalid 3-letter ISO currency code.');
        }

        if (!valid_date($requestedDate)) {
            return $this->emptyRateError($baseCode, $quoteCode, $requestedDate, 'Invalid date format. Use YYYY-MM-DD.');
        }

        if (is_future_date($requestedDate)) {
            return $this->emptyRateError($baseCode, $quoteCode, $requestedDate, 'Future dates cannot be audited yet.');
        }

        if ($baseCode === $quoteCode) {
            return [
                'ok' => true,
                'base' => $baseCode,
                'quote' => $quoteCode,
                'rate' => 1.0,
                'source' => 'identity',
                'source_label' => self::sourceLabel('identity'),
                'source_badge' => self::sourceBadge('identity'),
                'requested_date' => $requestedDate,
                'effective_date' => $requestedDate,
                'is_immutable' => $requestedDate < gmdate('Y-m-d', time() - 86400),
                'is_weekend_fallback' => false,
                'stale' => false,
                'fetched_at' => utc_now(),
                'cached' => true,
                'error' => null,
            ];
        }

        $immutableCutoff = gmdate('Y-m-d', time() - 86400);
        $isImmutableTarget = $requestedDate < $immutableCutoff;
        $bothEcb = $this->isEcbCurrency($baseCode) && $this->isEcbCurrency($quoteCode);

        $chain = $this->buildSourceChain($bothEcb, $isHistorical, $requestedDate, $preferredSource);

        // 1. Check MySQL cache first (unless forceRefresh on non-immutable date).
        if (!$forceRefresh || $isImmutableTarget) {
            foreach ($chain as $candidateSource) {
                $cached = $this->findCachedRate($candidateSource, $baseCode, $quoteCode, $requestedDate, $isImmutableTarget);
                if ($cached !== null) {
                    return $cached;
                }
            }
        }

        // 2. Fetch live following strict failover order.
        $lastError = null;
        foreach ($chain as $source) {
            $fetched = $this->fetchFromSource($source, $baseCode, $quoteCode, $requestedDate, $isHistorical);
            if ($fetched !== null && $fetched['ok']) {
                $effectiveDate = (string) $fetched['effective_date'];
                $isImmutable = $isImmutableTarget && $effectiveDate <= $requestedDate;
                $fetchedAt = utc_now();

                $this->storeCachedRate(
                    $source,
                    $baseCode,
                    $quoteCode,
                    $requestedDate,
                    $effectiveDate,
                    (float) $fetched['rate'],
                    $isImmutable,
                    $fetchedAt
                );

                // Also cache finalized effective_date row when effective_date is immutable.
                if ($effectiveDate !== $requestedDate && $effectiveDate < $immutableCutoff) {
                    $this->storeCachedRate(
                        $source,
                        $baseCode,
                        $quoteCode,
                        $effectiveDate,
                        $effectiveDate,
                        (float) $fetched['rate'],
                        true,
                        $fetchedAt
                    );
                }

                return [
                    'ok' => true,
                    'base' => $baseCode,
                    'quote' => $quoteCode,
                    'rate' => (float) $fetched['rate'],
                    'source' => $source,
                    'source_label' => self::sourceLabel($source),
                    'source_badge' => self::sourceBadge($source),
                    'requested_date' => $requestedDate,
                    'effective_date' => $effectiveDate,
                    'is_immutable' => $isImmutable,
                    'is_weekend_fallback' => $effectiveDate !== $requestedDate,
                    'stale' => false,
                    'fetched_at' => $fetchedAt,
                    'cached' => false,
                    'error' => null,
                ];
            }

            if ($fetched !== null && $fetched['error'] !== null) {
                $lastError = $fetched['error'];
            }
        }

        // 3. Graceful degradation: return the most recent REAL cached MySQL snapshot marked stale=true.
        $stale = $this->findLatestStaleRate($baseCode, $quoteCode, $isHistorical ? $requestedDate : null, $bothEcb);
        if ($stale !== null) {
            $stale['requested_date'] = $requestedDate;
            $stale['stale'] = true;
            $stale['error'] = 'Upstream temporarily unreachable — showing last verified cached snapshot.';
            return $stale;
        }

        // 4. Honest failure (zero fabricated numbers).
        return $this->emptyRateError(
            $baseCode,
            $quoteCode,
            $requestedDate,
            $lastError ?? 'No live upstream rate provider responded and no cached snapshot exists yet.'
        );
    }

    /**
     * Fetch a live rate strip for a base currency and multiple quote currencies.
     *
     * @param list<string> $quotes
     * @return array{ok:bool,base:string,effective_date:?string,source:?string,source_label:?string,stale:bool,fetched_at:?string,rates:list<array<string,mixed>>,error:?string}
     */
    public function getLatestStrip(
        string $base = 'USD',
        array $quotes = ['EUR', 'GBP', 'JPY', 'CAD', 'AUD', 'CHF', 'PKR', 'INR', 'AED'],
        bool $forceRefresh = false
    ): array {
        $baseCode = normalize_currency($base) ?? 'USD';
        $cleanQuotes = [];
        foreach ($quotes as $q) {
            $iso = normalize_currency((string) $q);
            if ($iso !== null && $iso !== $baseCode && !in_array($iso, $cleanQuotes, true)) {
                $cleanQuotes[] = $iso;
            }
        }
        $cleanQuotes = array_slice($cleanQuotes, 0, 20);

        $results = [];
        $anyStale = false;
        $primaryDate = null;
        $primarySource = null;
        $latestFetched = null;

        // Warm batch for ECB quotes in a single call to minimize latency.
        $ecbQuotes = array_values(array_filter($cleanQuotes, fn (string $q): bool => $this->isEcbCurrency($q)));
        if ($this->isEcbCurrency($baseCode) && count($ecbQuotes) > 1 && $forceRefresh) {
            $this->fetchFrankfurterBatch($baseCode, $ecbQuotes);
        } elseif ($this->isEcbCurrency($baseCode) && count($ecbQuotes) > 1) {
            $this->warmBatchIfMissing($baseCode, $ecbQuotes);
        }

        foreach ($cleanQuotes as $quote) {
            $row = $this->getRate($baseCode, $quote, null, null, $forceRefresh);
            if ($row['ok']) {
                if ($primaryDate === null && $this->isEcbCurrency($baseCode) && $this->isEcbCurrency($quote)) {
                    $primaryDate = $row['effective_date'];
                    $primarySource = $row['source'];
                }
                if ($primaryDate === null) {
                    $primaryDate = $row['effective_date'];
                    $primarySource = $row['source'];
                }
                if ($row['stale']) {
                    $anyStale = true;
                }
                if ($latestFetched === null || ($row['fetched_at'] ?? '') > $latestFetched) {
                    $latestFetched = $row['fetched_at'];
                }
            }

            $results[] = [
                'quote' => $quote,
                'ok' => $row['ok'],
                'rate' => $row['rate'],
                'source' => $row['source'],
                'source_badge' => $row['source_badge'],
                'source_label' => $row['source_label'],
                'effective_date' => $row['effective_date'],
                'stale' => $row['stale'],
                'fetched_at' => $row['fetched_at'],
                'error' => $row['error'],
            ];
        }

        $anyOk = count(array_filter($results, static fn (array $r): bool => $r['ok'])) > 0;

        return [
            'ok' => $anyOk,
            'base' => $baseCode,
            'effective_date' => $primaryDate,
            'source' => $primarySource,
            'source_label' => $primarySource !== null ? self::sourceLabel($primarySource) : null,
            'stale' => $anyStale,
            'fetched_at' => $latestFetched,
            'rates' => $results,
            'error' => $anyOk ? null : 'Unable to fetch live rates at this time.',
        ];
    }

    /**
     * Fetch a historical FX time series (30d / 90d / 180d / 365d) with real statistics.
     *
     * @return array<string, mixed>
     */
    public function getTimeSeries(string $base, string $quote, int $days = 90, bool $forceRefresh = false): array
    {
        $baseCode = normalize_currency($base);
        $quoteCode = normalize_currency($quote);
        $clampedDays = max(7, min(365, $days));

        if ($baseCode === null || $quoteCode === null) {
            return ['ok' => false, 'error' => 'Invalid currency pair.', 'series' => []];
        }

        if ($baseCode === $quoteCode) {
            return [
                'ok' => true,
                'base' => $baseCode,
                'quote' => $quoteCode,
                'days' => $clampedDays,
                'source' => 'identity',
                'source_label' => self::sourceLabel('identity'),
                'source_badge' => self::sourceBadge('identity'),
                'supports_full_range' => true,
                'stale' => false,
                'series' => [['date' => gmdate('Y-m-d'), 'rate' => 1.0]],
                'stats' => [
                    'current' => 1.0, 'start_rate' => 1.0, 'high' => 1.0, 'low' => 1.0,
                    'median' => 1.0, 'mean' => 1.0, 'delta_period_abs' => 0.0,
                    'delta_period_pct' => 0.0, 'delta_30d_pct' => 0.0, 'percentile_rank' => 50.0,
                    'points' => 1, 'effective_start' => gmdate('Y-m-d'), 'effective_end' => gmdate('Y-m-d'),
                ],
                'note' => null,
            ];
        }

        $cacheKey = sprintf('series:%s:%s:%d', $baseCode, $quoteCode, $clampedDays);
        if (!$forceRefresh) {
            $cached = $this->getApiCache($cacheKey);
            if ($cached !== null) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        $bothEcb = $this->isEcbCurrency($baseCode) && $this->isEcbCurrency($quoteCode);
        if (!$bothEcb) {
            // Non-ECB pair: return real live snapshot + any real cached history points already stored in MySQL.
            $live = $this->getRate($baseCode, $quoteCode, null, self::SOURCE_FAWAZ, $forceRefresh);
            $stmt = $this->pdo->prepare(
                'SELECT effective_date, rate, source FROM fx_rates_cache
                 WHERE base_currency = ? AND quote_currency = ? AND effective_date >= ?
                 ORDER BY effective_date ASC'
            );
            $startStr = gmdate('Y-m-d', time() - $clampedDays * 86400);
            $stmt->execute([$baseCode, $quoteCode, $startStr]);
            $rows = $stmt->fetchAll();

            $byDate = [];
            foreach ($rows as $row) {
                $byDate[(string) $row['effective_date']] = round((float) $row['rate'], 8);
            }
            if ($live['ok'] && $live['effective_date'] !== null && $live['rate'] !== null) {
                $byDate[$live['effective_date']] = round((float) $live['rate'], 8);
            }
            ksort($byDate);

            $series = [];
            foreach ($byDate as $d => $r) {
                $series[] = ['date' => $d, 'rate' => $r];
            }

            $payload = [
                'ok' => $series !== [],
                'base' => $baseCode,
                'quote' => $quoteCode,
                'days' => $clampedDays,
                'source' => self::SOURCE_FAWAZ,
                'source_label' => self::sourceLabel(self::SOURCE_FAWAZ),
                'source_badge' => self::sourceBadge(self::SOURCE_FAWAZ),
                'supports_full_range' => false,
                'stale' => $live['stale'] ?? false,
                'fetched_at' => $live['fetched_at'] ?? utc_now(),
                'series' => $series,
                'stats' => $this->computeSeriesStats($series),
                'note' => 'Continuous multi-month daily range charts cover the 30 official ECB currencies. Extended global pairs display verified live market composite snapshots and cached historical lookups stored so far.',
                'cached' => false,
            ];
            if ($payload['ok']) {
                $this->setApiCache($cacheKey, $payload, self::LATEST_TTL_SECONDS, self::SOURCE_FAWAZ);
            }
            return $payload;
        }

        $endDate = gmdate('Y-m-d');
        $startDate = gmdate('Y-m-d', time() - $clampedDays * 86400);
        $series = [];
        $usedSource = self::SOURCE_FRANKFURTER;
        $stale = false;
        $note = null;

        // Primary: Frankfurter range endpoint
        $url = sprintf(
            'https://api.frankfurter.dev/v1/%s..%s?base=%s&symbols=%s',
            $startDate,
            $endDate,
            rawurlencode($baseCode),
            rawurlencode($quoteCode)
        );
        $res = $this->http->getJson($url);
        $this->logHealth(
            self::SOURCE_FRANKFURTER,
            'range',
            $res['status'],
            $res['latency_ms'],
            is_array($res['data']) ? ((string) ($res['data']['end_date'] ?? '')) ?: null : null,
            $res['ok'] ? 'ok' : 'error',
            $res['error']
        );

        if ($res['ok'] && is_array($res['data']['rates'] ?? null)) {
            $fetchedAt = utc_now();
            $immutableCutoff = gmdate('Y-m-d', time() - 86400);

            foreach ($res['data']['rates'] as $d => $map) {
                if (!valid_date((string) $d) || !is_array($map) || !isset($map[$quoteCode])) {
                    continue;
                }
                $rateVal = (float) $map[$quoteCode];
                if ($rateVal <= 0) {
                    continue;
                }
                $series[] = ['date' => (string) $d, 'rate' => round($rateVal, 8)];
                $this->storeCachedRate(
                    self::SOURCE_FRANKFURTER,
                    $baseCode,
                    $quoteCode,
                    (string) $d,
                    (string) $d,
                    $rateVal,
                    (string) $d < $immutableCutoff,
                    $fetchedAt
                );
            }
            usort($series, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
        }

        // Secondary fallback for <= 90 days: ECB direct 90-day XML
        if ($series === [] && $clampedDays <= 90) {
            $ecbHist = $this->fetchEcbHistorical90d();
            if ($ecbHist !== null) {
                $usedSource = self::SOURCE_ECB_XML;
                foreach ($ecbHist as $d => $eurRates) {
                    if ($d < $startDate || !isset($eurRates[$baseCode], $eurRates[$quoteCode])) {
                        continue;
                    }
                    if ($eurRates[$baseCode] <= 0) {
                        continue;
                    }
                    $cross = $eurRates[$quoteCode] / $eurRates[$baseCode];
                    $series[] = ['date' => $d, 'rate' => round($cross, 8)];
                }
                usort($series, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
            }
        }

        // Tertiary stale fallback from cached MySQL daily rows
        if ($series === []) {
            $stmt = $this->pdo->prepare(
                'SELECT effective_date, rate FROM fx_rates_cache
                 WHERE source IN (?, ?) AND base_currency = ? AND quote_currency = ? AND effective_date >= ?
                 ORDER BY effective_date ASC'
            );
            $stmt->execute([self::SOURCE_FRANKFURTER, self::SOURCE_ECB_XML, $baseCode, $quoteCode, $startDate]);
            $rows = $stmt->fetchAll();
            $dedup = [];
            foreach ($rows as $row) {
                $dedup[(string) $row['effective_date']] = round((float) $row['rate'], 8);
            }
            ksort($dedup);
            foreach ($dedup as $d => $r) {
                $series[] = ['date' => $d, 'rate' => $r];
            }
            if ($series !== []) {
                $stale = true;
                $note = 'Upstream range API temporarily unavailable — showing cached verified historical points.';
            }
        }

        if ($series === []) {
            return [
                'ok' => false,
                'base' => $baseCode,
                'quote' => $quoteCode,
                'days' => $clampedDays,
                'source' => null,
                'source_label' => null,
                'source_badge' => null,
                'supports_full_range' => true,
                'stale' => false,
                'series' => [],
                'stats' => null,
                'error' => 'Historical series temporarily unavailable from upstream providers.',
            ];
        }

        $payload = [
            'ok' => true,
            'base' => $baseCode,
            'quote' => $quoteCode,
            'days' => $clampedDays,
            'source' => $usedSource,
            'source_label' => self::sourceLabel($usedSource),
            'source_badge' => self::sourceBadge($usedSource),
            'supports_full_range' => true,
            'stale' => $stale,
            'fetched_at' => utc_now(),
            'series' => $series,
            'stats' => $this->computeSeriesStats($series),
            'note' => $note,
            'cached' => false,
        ];

        if (!$stale) {
            $this->setApiCache($cacheKey, $payload, self::LATEST_TTL_SECONDS, $usedSource);
        }

        return $payload;
    }

    /**
     * Live cross-source comparison across Frankfurter, ECB XML, VATComply, CNB, and fawazahmed0.
     *
     * @return array<string, mixed>
     */
    public function getCrossSourceComparison(string $base = 'EUR', string $quote = 'USD', bool $forceRefresh = false): array
    {
        $baseCode = normalize_currency($base) ?? 'EUR';
        $quoteCode = normalize_currency($quote) ?? 'USD';
        $cacheKey = sprintf('sources:%s:%s', $baseCode, $quoteCode);

        if (!$forceRefresh) {
            $cached = $this->getApiCache($cacheKey);
            if ($cached !== null) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        $providers = [
            self::SOURCE_FRANKFURTER,
            self::SOURCE_ECB_XML,
            self::SOURCE_VATCOMPLY,
            self::SOURCE_CNB,
            self::SOURCE_FAWAZ,
        ];

        $rows = [];
        $primaryRate = null;

        foreach ($providers as $provider) {
            $probe = $this->probeProviderForComparison($provider, $baseCode, $quoteCode);
            if ($probe['status'] === 'ok' && $probe['rate'] !== null && $primaryRate === null) {
                if (in_array($provider, [self::SOURCE_FRANKFURTER, self::SOURCE_ECB_XML, self::SOURCE_VATCOMPLY], true)) {
                    $primaryRate = (float) $probe['rate'];
                }
            }
            $rows[] = $probe;
        }

        // If no ECB provider succeeded, pick the first valid rate as reference.
        if ($primaryRate === null) {
            foreach ($rows as $row) {
                if ($row['rate'] !== null) {
                    $primaryRate = (float) $row['rate'];
                    break;
                }
            }
        }

        foreach ($rows as &$row) {
            if ($row['rate'] !== null && $primaryRate !== null && $primaryRate > 0) {
                $diff = ((float) $row['rate'] - $primaryRate) / $primaryRate;
                $row['spread_bps'] = round($diff * 10000, 2);
                $row['spread_pct'] = round($diff * 100, 4);
            } else {
                $row['spread_bps'] = null;
                $row['spread_pct'] = null;
            }
        }
        unset($row);

        $okCount = count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'ok'));
        $payload = [
            'ok' => $okCount > 0,
            'base' => $baseCode,
            'quote' => $quoteCode,
            'reference_rate' => $primaryRate,
            'healthy_count' => $okCount,
            'total_sources' => count($rows),
            'checked_at' => utc_now(),
            'cached' => false,
            'sources' => $rows,
        ];

        $this->setApiCache($cacheKey, $payload, self::SOURCES_TTL_SECONDS, 'multi_source');
        return $payload;
    }

    /**
     * Force-refresh latest FX rates, currency metadata, and cross-source health snapshot.
     *
     * @return array<string, mixed>
     */
    public function refreshAll(string $base = 'USD', string $quote = 'EUR'): array
    {
        $currenciesUpdated = $this->refreshCurrencies();
        $strip = $this->getLatestStrip($base, ['EUR', 'GBP', 'JPY', 'CAD', 'AUD', 'CHF', 'PKR', 'INR', 'AED'], true);
        $sources = $this->getCrossSourceComparison($quote, $base, true);
        $this->getTimeSeries($quote, $base, 90, true);

        return [
            'ok' => $strip['ok'] || $sources['ok'],
            'refreshed_at' => utc_now(),
            'currencies_synced' => $currenciesUpdated,
            'latest_strip' => $strip,
            'source_health' => $sources,
        ];
    }

    /**
     * Return real database cache freshness statistics and latest provider health logs.
     *
     * @return array<string, mixed>
     */
    public function getCacheFreshness(): array
    {
        $fxStats = $this->pdo->query(
            'SELECT COUNT(*) AS total_rows,
                    SUM(CASE WHEN is_immutable = 1 THEN 1 ELSE 0 END) AS immutable_rows,
                    MAX(effective_date) AS latest_effective_date,
                    MAX(fetched_at) AS last_fetched_at
             FROM fx_rates_cache'
        )->fetch() ?: [];

        $currStats = $this->pdo->query(
            'SELECT COUNT(*) AS total_currencies,
                    SUM(CASE WHEN is_ecb = 1 THEN 1 ELSE 0 END) AS ecb_currencies,
                    MAX(updated_at) AS updated_at
             FROM currencies_meta'
        )->fetch() ?: [];

        $healthStmt = $this->pdo->query(
            'SELECT h.source, h.endpoint_type, h.http_status, h.latency_ms, h.latest_rate_date, h.status, h.error_message, h.checked_at
             FROM source_health_log h
             INNER JOIN (
                 SELECT source, MAX(id) AS max_id
                 FROM source_health_log
                 GROUP BY source
             ) latest ON h.id = latest.max_id
             ORDER BY h.source ASC'
        );
        $healthRows = $healthStmt ? $healthStmt->fetchAll() : [];

        return [
            'total_cached_rates' => (int) ($fxStats['total_rows'] ?? 0),
            'immutable_historical_rows' => (int) ($fxStats['immutable_rows'] ?? 0),
            'latest_effective_date' => $fxStats['latest_effective_date'] ?? null,
            'last_fetched_at' => $fxStats['last_fetched_at'] ?? null,
            'total_currencies' => (int) ($currStats['total_currencies'] ?? 0),
            'ecb_currencies' => (int) ($currStats['ecb_currencies'] ?? 0),
            'currencies_updated_at' => $currStats['updated_at'] ?? null,
            'provider_health' => $healthRows,
        ];
    }

    /**
     * Build ordered source failover chain based on currency support and user preference.
     *
     * @return list<string>
     */
    private function buildSourceChain(bool $bothEcb, bool $isHistorical, string $requestedDate, ?string $preferredSource): array
    {
        if (!$bothEcb) {
            return [self::SOURCE_FAWAZ];
        }

        $chain = [];
        $pref = $preferredSource !== null ? strtolower(trim($preferredSource)) : self::SOURCE_FRANKFURTER;
        if ($pref === self::SOURCE_FAWAZ) {
            return [self::SOURCE_FAWAZ, self::SOURCE_FRANKFURTER, self::SOURCE_ECB_XML];
        }

        if ($pref === self::SOURCE_ECB_XML) {
            $chain = [self::SOURCE_ECB_XML, self::SOURCE_FRANKFURTER];
        } elseif ($pref === self::SOURCE_VATCOMPLY && !$isHistorical) {
            $chain = [self::SOURCE_VATCOMPLY, self::SOURCE_FRANKFURTER, self::SOURCE_ECB_XML];
        } else {
            $chain = [self::SOURCE_FRANKFURTER, self::SOURCE_ECB_XML];
        }

        if (!$isHistorical) {
            if (!in_array(self::SOURCE_VATCOMPLY, $chain, true)) {
                $chain[] = self::SOURCE_VATCOMPLY;
            }
        }

        // For historical dates older than ECB 90d XML, fawazahmed0 serves as last-resort labeled market composite.
        $chain[] = self::SOURCE_FAWAZ;

        // Avoid redundant ECB XML if date is older than 90 days (still let Frankfurter run first).
        if ($isHistorical && $requestedDate < gmdate('Y-m-d', time() - 92 * 86400)) {
            $chain = array_values(array_filter($chain, static fn (string $s): bool => $s !== self::SOURCE_ECB_XML));
        }

        return $chain;
    }

    /**
     * Query MySQL fx_rates_cache honoring immutable historical policy and 6h latest TTL.
     *
     * @return array<string, mixed>|null
     */
    private function findCachedRate(string $source, string $base, string $quote, string $requestedDate, bool $isImmutableTarget): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT source, base_currency, quote_currency, rate_date, effective_date, rate, is_immutable, fetched_at
             FROM fx_rates_cache
             WHERE source = ? AND base_currency = ? AND quote_currency = ? AND rate_date = ?
             LIMIT 1'
        );
        $stmt->execute([$source, $base, $quote, $requestedDate]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        $isImmutable = (bool) $row['is_immutable'];
        $fetchedAt = (string) $row['fetched_at'];
        if (!$isImmutable && !$isImmutableTarget) {
            $age = time() - strtotime($fetchedAt . ' UTC');
            if ($age >= self::LATEST_TTL_SECONDS) {
                return null;
            }
        }

        $effectiveDate = (string) $row['effective_date'];
        return [
            'ok' => true,
            'base' => $base,
            'quote' => $quote,
            'rate' => (float) $row['rate'],
            'source' => $source,
            'source_label' => self::sourceLabel($source),
            'source_badge' => self::sourceBadge($source),
            'requested_date' => $requestedDate,
            'effective_date' => $effectiveDate,
            'is_immutable' => $isImmutable,
            'is_weekend_fallback' => $effectiveDate !== $requestedDate,
            'stale' => false,
            'fetched_at' => $fetchedAt,
            'cached' => true,
            'error' => null,
        ];
    }

    /**
     * Find the most recent real cached snapshot for graceful stale-while-error fallback.
     *
     * @return array<string, mixed>|null
     */
    private function findLatestStaleRate(string $base, string $quote, ?string $onOrBeforeDate, bool $preferEcb): ?array
    {
        $sql = 'SELECT source, effective_date, rate, is_immutable, fetched_at
                FROM fx_rates_cache
                WHERE base_currency = ? AND quote_currency = ?';
        $params = [$base, $quote];

        if ($onOrBeforeDate !== null) {
            $sql .= ' AND effective_date <= ?';
            $params[] = $onOrBeforeDate;
        }

        if ($preferEcb) {
            $sql .= " ORDER BY (source IN ('frankfurter','ecb_xml','vatcomply')) DESC, effective_date DESC, fetched_at DESC LIMIT 1";
        } else {
            $sql .= ' ORDER BY effective_date DESC, fetched_at DESC LIMIT 1';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        $source = (string) $row['source'];
        $effectiveDate = (string) $row['effective_date'];

        return [
            'ok' => true,
            'base' => $base,
            'quote' => $quote,
            'rate' => (float) $row['rate'],
            'source' => $source,
            'source_label' => self::sourceLabel($source),
            'source_badge' => self::sourceBadge($source),
            'requested_date' => $onOrBeforeDate ?? gmdate('Y-m-d'),
            'effective_date' => $effectiveDate,
            'is_immutable' => (bool) $row['is_immutable'],
            'is_weekend_fallback' => $onOrBeforeDate !== null && $effectiveDate !== $onOrBeforeDate,
            'stale' => true,
            'fetched_at' => (string) $row['fetched_at'],
            'cached' => true,
            'error' => null,
        ];
    }

    /**
     * Upsert a verified FX rate into MySQL fx_rates_cache.
     */
    private function storeCachedRate(
        string $source,
        string $base,
        string $quote,
        string $rateDate,
        string $effectiveDate,
        float $rate,
        bool $isImmutable,
        string $fetchedAt
    ): void {
        if ($rate <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO fx_rates_cache (source, base_currency, quote_currency, rate_date, effective_date, rate, is_immutable, fetched_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               effective_date = IF(is_immutable = 1, effective_date, VALUES(effective_date)),
               rate = IF(is_immutable = 1, rate, VALUES(rate)),
               is_immutable = IF(is_immutable = 1, 1, VALUES(is_immutable)),
               fetched_at = IF(is_immutable = 1, fetched_at, VALUES(fetched_at))'
        );

        $stmt->execute([
            $source,
            $base,
            $quote,
            $rateDate,
            $effectiveDate,
            number_format($rate, 10, '.', ''),
            $isImmutable ? 1 : 0,
            $fetchedAt,
        ]);
    }

    /**
     * Dispatch a single provider fetch.
     *
     * @return array{ok:bool,rate:?float,effective_date:?string,latency_ms:int,status:int,error:?string}|null
     */
    private function fetchFromSource(string $source, string $base, string $quote, string $requestedDate, bool $isHistorical): ?array
    {
        return match ($source) {
            self::SOURCE_FRANKFURTER => $this->fetchFrankfurter($base, $quote, $isHistorical ? $requestedDate : null),
            self::SOURCE_ECB_XML => $this->fetchEcbXmlRate($base, $quote, $isHistorical ? $requestedDate : null),
            self::SOURCE_VATCOMPLY => $isHistorical ? null : $this->fetchVatComplyRate($base, $quote),
            self::SOURCE_FAWAZ => $this->fetchFawazRate($base, $quote, $isHistorical ? $requestedDate : null),
            default => null,
        };
    }

    /**
     * Fetch single rate from Frankfurter v1.
     *
     * @return array{ok:bool,rate:?float,effective_date:?string,latency_ms:int,status:int,error:?string}
     */
    private function fetchFrankfurter(string $base, string $quote, ?string $date): array
    {
        $path = $date !== null ? $date : 'latest';
        $url = sprintf(
            'https://api.frankfurter.dev/v1/%s?base=%s&symbols=%s',
            $path,
            rawurlencode($base),
            rawurlencode($quote)
        );
        $res = $this->http->getJson($url);
        $effectiveDate = is_array($res['data']) && valid_date((string) ($res['data']['date'] ?? ''))
            ? (string) $res['data']['date']
            : null;
        $rate = is_array($res['data']['rates'] ?? null) && isset($res['data']['rates'][$quote])
            ? (float) $res['data']['rates'][$quote]
            : null;
        $valid = $res['ok'] && $rate !== null && $rate > 0 && $effectiveDate !== null;

        $this->logHealth(
            self::SOURCE_FRANKFURTER,
            $date !== null ? 'historical' : 'latest',
            $res['status'],
            $res['latency_ms'],
            $effectiveDate,
            $valid ? 'ok' : 'error',
            $valid ? null : ($res['error'] ?? 'Requested pair missing from Frankfurter response.')
        );

        return [
            'ok' => $valid,
            'rate' => $valid ? $rate : null,
            'effective_date' => $effectiveDate,
            'latency_ms' => $res['latency_ms'],
            'status' => $res['status'],
            'error' => $valid ? null : ($res['error'] ?? 'Missing rate in Frankfurter response.'),
        ];
    }

    /**
     * Warm MySQL cache for multiple ECB quotes in a single Frankfurter request.
     *
     * @param list<string> $quotes
     */
    private function fetchFrankfurterBatch(string $base, array $quotes): void
    {
        $symbols = implode(',', array_map('rawurlencode', $quotes));
        $url = sprintf('https://api.frankfurter.dev/v1/latest?base=%s&symbols=%s', rawurlencode($base), $symbols);
        $res = $this->http->getJson($url);
        $effectiveDate = is_array($res['data']) && valid_date((string) ($res['data']['date'] ?? ''))
            ? (string) $res['data']['date']
            : null;
        $rates = is_array($res['data']['rates'] ?? null) ? $res['data']['rates'] : [];

        $this->logHealth(
            self::SOURCE_FRANKFURTER,
            'latest_batch',
            $res['status'],
            $res['latency_ms'],
            $effectiveDate,
            $res['ok'] && $effectiveDate !== null ? 'ok' : 'error',
            $res['error']
        );

        if (!$res['ok'] || $effectiveDate === null) {
            return;
        }

        $today = gmdate('Y-m-d');
        $fetchedAt = utc_now();
        $immutableCutoff = gmdate('Y-m-d', time() - 86400);

        foreach ($rates as $code => $val) {
            $iso = normalize_currency((string) $code);
            $num = (float) $val;
            if ($iso !== null && $num > 0) {
                $this->storeCachedRate(self::SOURCE_FRANKFURTER, $base, $iso, $today, $effectiveDate, $num, false, $fetchedAt);
                if ($effectiveDate < $immutableCutoff) {
                    $this->storeCachedRate(self::SOURCE_FRANKFURTER, $base, $iso, $effectiveDate, $effectiveDate, $num, true, $fetchedAt);
                }
            }
        }
    }

    /**
     * Warm missing batch entries if any requested ECB quote is not currently fresh in cache.
     *
     * @param list<string> $quotes
     */
    private function warmBatchIfMissing(string $base, array $quotes): void
    {
        $today = gmdate('Y-m-d');
        $missing = [];
        foreach ($quotes as $q) {
            if ($this->findCachedRate(self::SOURCE_FRANKFURTER, $base, $q, $today, false) === null) {
                $missing[] = $q;
            }
        }
        if (count($missing) > 1) {
            $this->fetchFrankfurterBatch($base, $missing);
        }
    }

    /**
     * Safely parse ECB direct XML (daily or 90-day historical) with XXE protection.
     *
     * @return array{ok:bool,rate:?float,effective_date:?string,latency_ms:int,status:int,error:?string}
     */
    private function fetchEcbXmlRate(string $base, string $quote, ?string $date): array
    {
        $start = microtime(true);

        if ($date !== null) {
            $hist = $this->fetchEcbHistorical90d();
            $latency = (int) round((microtime(true) - $start) * 1000);
            if ($hist === null) {
                return ['ok' => false, 'rate' => null, 'effective_date' => null, 'latency_ms' => $latency, 'status' => 0, 'error' => 'ECB 90-day XML unavailable.'];
            }

            // Pick the latest ECB fixing date <= requested date.
            $dates = array_keys($hist);
            rsort($dates);
            foreach ($dates as $d) {
                if ($d <= $date) {
                    $rates = $hist[$d];
                    if (isset($rates[$base], $rates[$quote]) && $rates[$base] > 0) {
                        return [
                            'ok' => true,
                            'rate' => $rates[$quote] / $rates[$base],
                            'effective_date' => $d,
                            'latency_ms' => $latency,
                            'status' => 200,
                            'error' => null,
                        ];
                    }
                    break;
                }
            }

            return ['ok' => false, 'rate' => null, 'effective_date' => null, 'latency_ms' => $latency, 'status' => 404, 'error' => 'Requested date outside ECB 90-day window.'];
        }

        $daily = $this->fetchEcbDailyParsed();
        if (!$daily['ok']) {
            return [
                'ok' => false,
                'rate' => null,
                'effective_date' => null,
                'latency_ms' => $daily['latency_ms'],
                'status' => $daily['status'],
                'error' => $daily['error'],
            ];
        }

        $rates = $daily['rates'];
        if (!isset($rates[$base], $rates[$quote]) || $rates[$base] <= 0) {
            return [
                'ok' => false,
                'rate' => null,
                'effective_date' => $daily['date'],
                'latency_ms' => $daily['latency_ms'],
                'status' => $daily['status'],
                'error' => 'Currency pair missing in ECB daily XML.',
            ];
        }

        return [
            'ok' => true,
            'rate' => $rates[$quote] / $rates[$base],
            'effective_date' => $daily['date'],
            'latency_ms' => $daily['latency_ms'],
            'status' => $daily['status'],
            'error' => null,
        ];
    }

    /**
     * Fetch & safely parse ECB daily XML once per request.
     *
     * @return array{ok:bool,date:?string,rates:array<string,float>,latency_ms:int,status:int,error:?string}
     */
    private function fetchEcbDailyParsed(): array
    {
        if (isset($this->memoryCache['ecb_daily'])) {
            return $this->memoryCache['ecb_daily'];
        }

        $res = $this->http->get(self::ECB_DAILY_URL, ['text/xml', 'application/xml']);
        if (!$res['ok']) {
            $this->logHealth(self::SOURCE_ECB_XML, 'daily_xml', $res['status'], $res['latency_ms'], null, 'error', $res['error']);
            return ['ok' => false, 'date' => null, 'rates' => [], 'latency_ms' => $res['latency_ms'], 'status' => $res['status'], 'error' => $res['error']];
        }

        $parsed = $this->parseEcbXml($res['body']);
        if ($parsed === null || $parsed === []) {
            $this->logHealth(self::SOURCE_ECB_XML, 'daily_xml', $res['status'], $res['latency_ms'], null, 'error', 'Failed to safely parse ECB XML.');
            return ['ok' => false, 'date' => null, 'rates' => [], 'latency_ms' => $res['latency_ms'], 'status' => $res['status'], 'error' => 'Unsafe or malformed ECB XML payload.'];
        }

        $dates = array_keys($parsed);
        rsort($dates);
        $latestDate = $dates[0];
        $result = [
            'ok' => true,
            'date' => $latestDate,
            'rates' => $parsed[$latestDate],
            'latency_ms' => $res['latency_ms'],
            'status' => $res['status'],
            'error' => null,
        ];

        $this->logHealth(self::SOURCE_ECB_XML, 'daily_xml', $res['status'], $res['latency_ms'], $latestDate, 'ok', null);
        $this->memoryCache['ecb_daily'] = $result;
        return $result;
    }

    /**
     * Fetch & safely parse ECB 90-day XML once per request.
     *
     * @return array<string, array<string, float>>|null
     */
    private function fetchEcbHistorical90d(): ?array
    {
        if (array_key_exists('ecb_hist90', $this->memoryCache)) {
            return $this->memoryCache['ecb_hist90']['data'];
        }

        $res = $this->http->get(self::ECB_HIST_90D_URL, ['text/xml', 'application/xml']);
        if (!$res['ok']) {
            $this->logHealth(self::SOURCE_ECB_XML, 'hist_90d_xml', $res['status'], $res['latency_ms'], null, 'error', $res['error']);
            $this->memoryCache['ecb_hist90'] = ['data' => null];
            return null;
        }

        $parsed = $this->parseEcbXml($res['body']);
        $latestDate = null;
        if (is_array($parsed) && $parsed !== []) {
            $dates = array_keys($parsed);
            rsort($dates);
            $latestDate = $dates[0];
        }
        $this->logHealth(
            self::SOURCE_ECB_XML,
            'hist_90d_xml',
            $res['status'],
            $res['latency_ms'],
            $latestDate,
            $parsed !== null && $parsed !== [] ? 'ok' : 'error',
            $parsed !== null && $parsed !== [] ? null : 'Failed to parse ECB 90d XML.'
        );

        $this->memoryCache['ecb_hist90'] = ['data' => $parsed];
        return $parsed;
    }

    /**
     * Parse ECB XML safely (rejecting DOCTYPE/ENTITY declarations and disabling network access).
     *
     * @return array<string, array<string, float>>|null Map of YYYY-MM-DD => [ISO => rate]
     */
    public function parseEcbXml(string $xmlBody): ?array
    {
        if ($xmlBody === '' || preg_match('/<!DOCTYPE|<!ENTITY/i', $xmlBody) === 1) {
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlBody, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$xml instanceof SimpleXMLElement || !isset($xml->Cube->Cube)) {
            return null;
        }

        $result = [];
        foreach ($xml->Cube->Cube as $dayCube) {
            $date = trim((string) ($dayCube['time'] ?? ''));
            if (!valid_date($date)) {
                continue;
            }
            $dayRates = ['EUR' => 1.0];
            foreach ($dayCube->Cube as $rateNode) {
                $iso = normalize_currency((string) ($rateNode['currency'] ?? ''));
                $rate = (float) ($rateNode['rate'] ?? 0);
                if ($iso !== null && $rate > 0) {
                    $dayRates[$iso] = $rate;
                }
            }
            if (count($dayRates) > 1) {
                $result[$date] = $dayRates;
            }
        }

        return $result;
    }

    /**
     * Fetch latest ECB mirror rates from VATComply.
     *
     * @return array{ok:bool,rate:?float,effective_date:?string,latency_ms:int,status:int,error:?string}
     */
    private function fetchVatComplyRate(string $base, string $quote): array
    {
        if (!isset($this->memoryCache['vatcomply_rates'])) {
            $res = $this->http->getJson(self::VATCOMPLY_RATES_URL);
            $effectiveDate = is_array($res['data']) && valid_date((string) ($res['data']['date'] ?? ''))
                ? (string) $res['data']['date']
                : null;
            $rates = [];
            if ($res['ok'] && is_array($res['data']['rates'] ?? null)) {
                foreach ($res['data']['rates'] as $code => $val) {
                    $iso = normalize_currency((string) $code);
                    if ($iso !== null && (float) $val > 0) {
                        $rates[$iso] = (float) $val;
                    }
                }
                $rates['EUR'] = 1.0;
            }
            $ok = $res['ok'] && $effectiveDate !== null && count($rates) > 1;
            $this->logHealth(
                self::SOURCE_VATCOMPLY,
                'rates',
                $res['status'],
                $res['latency_ms'],
                $effectiveDate,
                $ok ? 'ok' : 'error',
                $ok ? null : ($res['error'] ?? 'VATComply returned empty rate table.')
            );
            $this->memoryCache['vatcomply_rates'] = [
                'ok' => $ok,
                'date' => $effectiveDate,
                'rates' => $rates,
                'latency_ms' => $res['latency_ms'],
                'status' => $res['status'],
                'error' => $res['error'],
            ];
        }

        $cached = $this->memoryCache['vatcomply_rates'];
        if (!$cached['ok']) {
            return ['ok' => false, 'rate' => null, 'effective_date' => null, 'latency_ms' => $cached['latency_ms'], 'status' => $cached['status'], 'error' => $cached['error']];
        }

        $rates = $cached['rates'];
        if (!isset($rates[$base], $rates[$quote]) || $rates[$base] <= 0) {
            return ['ok' => false, 'rate' => null, 'effective_date' => $cached['date'], 'latency_ms' => $cached['latency_ms'], 'status' => $cached['status'], 'error' => 'Currency pair missing in VATComply.'];
        }

        return [
            'ok' => true,
            'rate' => $rates[$quote] / $rates[$base],
            'effective_date' => $cached['date'],
            'latency_ms' => $cached['latency_ms'],
            'status' => $cached['status'],
            'error' => null,
        ];
    }

    /**
     * Fetch global market composite rate from fawazahmed0 (jsDelivr CDN -> Cloudflare Pages mirror).
     *
     * @return array{ok:bool,rate:?float,effective_date:?string,latency_ms:int,status:int,error:?string}
     */
    private function fetchFawazRate(string $base, string $quote, ?string $date): array
    {
        $lowerBase = strtolower($base);
        $lowerQuote = strtolower($quote);
        $tag = $date !== null ? $date : 'latest';
        $memoKey = 'fawaz:' . $tag . ':' . $lowerBase;

        if (!isset($this->memoryCache[$memoKey])) {
            $primaryUrl = sprintf('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@%s/v1/currencies/%s.json', $tag, rawurlencode($lowerBase));
            $res = $this->http->getJson($primaryUrl);
            if (!$res['ok']) {
                $mirrorUrl = sprintf('https://%s.currency-api.pages.dev/v1/currencies/%s.json', $tag, rawurlencode($lowerBase));
                $res = $this->http->getJson($mirrorUrl);
            }

            $effectiveDate = is_array($res['data']) && valid_date((string) ($res['data']['date'] ?? ''))
                ? (string) $res['data']['date']
                : null;
            $baseMap = is_array($res['data'][$lowerBase] ?? null) ? $res['data'][$lowerBase] : [];
            $ok = $res['ok'] && $effectiveDate !== null && $baseMap !== [];

            $this->logHealth(
                self::SOURCE_FAWAZ,
                $date !== null ? 'historical' : 'latest',
                $res['status'],
                $res['latency_ms'],
                $effectiveDate,
                $ok ? 'ok' : 'error',
                $ok ? null : ($res['error'] ?? 'fawazahmed0 response missing base currency map.')
            );

            $this->memoryCache[$memoKey] = [
                'ok' => $ok,
                'date' => $effectiveDate,
                'map' => $baseMap,
                'latency_ms' => $res['latency_ms'],
                'status' => $res['status'],
                'error' => $res['error'],
            ];
        }

        $cached = $this->memoryCache[$memoKey];
        if (!$cached['ok']) {
            return ['ok' => false, 'rate' => null, 'effective_date' => null, 'latency_ms' => $cached['latency_ms'], 'status' => $cached['status'], 'error' => $cached['error']];
        }

        $val = isset($cached['map'][$lowerQuote]) ? (float) $cached['map'][$lowerQuote] : 0.0;
        if ($val <= 0) {
            return ['ok' => false, 'rate' => null, 'effective_date' => $cached['date'], 'latency_ms' => $cached['latency_ms'], 'status' => $cached['status'], 'error' => 'Quote currency missing in fawazahmed0 feed.'];
        }

        return [
            'ok' => true,
            'rate' => $val,
            'effective_date' => $cached['date'],
            'latency_ms' => $cached['latency_ms'],
            'status' => $cached['status'],
            'error' => null,
        ];
    }

    /**
     * Fetch & normalize Czech National Bank daily.txt (normalizing Amount column e.g. 100 JPY/HUF/KRW).
     *
     * @return array{ok:bool,date:?string,rates:array<string,float>,latency_ms:int,status:int,error:?string}
     */
    public function fetchCnbDaily(?string $date = null): array
    {
        $url = self::CNB_DAILY_URL;
        if ($date !== null && valid_date($date)) {
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
            if ($dt instanceof DateTimeImmutable) {
                $url .= '?date=' . $dt->format('d.m.Y');
            }
        }

        $memoKey = 'cnb:' . ($date ?? 'latest');
        if (isset($this->memoryCache[$memoKey])) {
            return $this->memoryCache[$memoKey];
        }

        $res = $this->http->get($url, ['text/plain']);
        if (!$res['ok']) {
            $this->logHealth(self::SOURCE_CNB, 'daily_txt', $res['status'], $res['latency_ms'], null, 'error', $res['error']);
            return ['ok' => false, 'date' => null, 'rates' => [], 'latency_ms' => $res['latency_ms'], 'status' => $res['status'], 'error' => $res['error']];
        }

        $parsed = $this->parseCnbDailyTxt($res['body']);
        if ($parsed === null) {
            $this->logHealth(self::SOURCE_CNB, 'daily_txt', $res['status'], $res['latency_ms'], null, 'error', 'Malformed CNB daily.txt format.');
            return ['ok' => false, 'date' => null, 'rates' => [], 'latency_ms' => $res['latency_ms'], 'status' => $res['status'], 'error' => 'Malformed CNB feed.'];
        }

        $result = [
            'ok' => true,
            'date' => $parsed['date'],
            'rates' => $parsed['rates'],
            'latency_ms' => $res['latency_ms'],
            'status' => $res['status'],
            'error' => null,
        ];
        $this->logHealth(self::SOURCE_CNB, 'daily_txt', $res['status'], $res['latency_ms'], $parsed['date'], 'ok', null);
        $this->memoryCache[$memoKey] = $result;
        return $result;
    }

    /**
     * Parse CNB pipe-delimited daily.txt normalizing rate / amount into CZK per 1 unit.
     *
     * @return array{date:string,fixing:?string,rates:array<string,float>}|null
     */
    public function parseCnbDailyTxt(string $body): ?array
    {
        $lines = preg_split('/\r?\n/', trim($body));
        if (!is_array($lines) || count($lines) < 3) {
            return null;
        }

        $headerLine = trim($lines[0]);
        $fixing = null;
        if (str_contains($headerLine, '#')) {
            [$datePart, $fixingPart] = explode('#', $headerLine, 2);
            $fixing = '#' . trim($fixingPart);
        } else {
            $datePart = $headerLine;
        }

        $dt = DateTimeImmutable::createFromFormat('!j M Y', trim($datePart), new DateTimeZone('UTC'));
        if (!$dt instanceof DateTimeImmutable) {
            return null;
        }

        $czkPerUnit = ['CZK' => 1.0];
        for ($i = 2, $len = count($lines); $i < $len; $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            $cols = explode('|', $line);
            if (count($cols) !== 5) {
                continue;
            }
            $amount = (float) trim($cols[2]);
            $code = normalize_currency($cols[3]);
            $rate = (float) str_replace(',', '.', trim($cols[4]));
            if ($code !== null && $amount > 0 && $rate > 0) {
                $czkPerUnit[$code] = $rate / $amount;
            }
        }

        if (count($czkPerUnit) < 5) {
            return null;
        }

        return [
            'date' => $dt->format('Y-m-d'),
            'fixing' => $fixing,
            'rates' => $czkPerUnit,
        ];
    }

    /**
     * Probe one provider for the live cross-source comparison matrix.
     *
     * @return array<string, mixed>
     */
    private function probeProviderForComparison(string $provider, string $base, string $quote): array
    {
        $rate = null;
        $effectiveDate = null;
        $latencyMs = 0;
        $httpStatus = 0;
        $status = 'error';
        $error = null;

        if ($provider === self::SOURCE_CNB) {
            $cnb = $this->fetchCnbDaily(null);
            $latencyMs = $cnb['latency_ms'];
            $httpStatus = $cnb['status'];
            $effectiveDate = $cnb['date'];
            if ($cnb['ok']) {
                if (isset($cnb['rates'][$base], $cnb['rates'][$quote]) && $cnb['rates'][$quote] > 0) {
                    $rate = round($cnb['rates'][$base] / $cnb['rates'][$quote], 8);
                    $status = 'ok';
                } else {
                    $status = 'degraded';
                    $error = 'Pair not published in CNB daily fixing.';
                }
            } else {
                $error = $cnb['error'];
            }
        } else {
            $fetched = $this->fetchFromSource($provider, $base, $quote, gmdate('Y-m-d'), false);
            if ($fetched !== null) {
                $latencyMs = $fetched['latency_ms'];
                $httpStatus = $fetched['status'];
                $effectiveDate = $fetched['effective_date'];
                if ($fetched['ok'] && $fetched['rate'] !== null) {
                    $rate = round((float) $fetched['rate'], 8);
                    $status = 'ok';
                    $this->storeCachedRate($provider, $base, $quote, gmdate('Y-m-d'), (string) $effectiveDate, (float) $fetched['rate'], false, utc_now());
                } else {
                    $status = ($httpStatus >= 200 && $httpStatus < 300) ? 'degraded' : 'error';
                    $error = $fetched['error'];
                }
            }
        }

        return [
            'source' => $provider,
            'label' => self::sourceLabel($provider),
            'badge' => self::sourceBadge($provider),
            'status' => $status,
            'http_status' => $httpStatus,
            'latency_ms' => $latencyMs,
            'effective_date' => $effectiveDate,
            'rate' => $rate,
            'spread_bps' => null,
            'spread_pct' => null,
            'error' => $error,
        ];
    }

    /**
     * Compute real summary statistics from an ordered time series.
     *
     * @param list<array{date:string,rate:float}> $series
     * @return array<string, mixed>|null
     */
    private function computeSeriesStats(array $series): ?array
    {
        if ($series === []) {
            return null;
        }

        $rates = array_map(static fn (array $p): float => (float) $p['rate'], $series);
        $count = count($rates);
        $sorted = $rates;
        sort($sorted);

        $mid = intdiv($count, 2);
        $median = ($count % 2 === 0) ? ($sorted[$mid - 1] + $sorted[$mid]) / 2 : $sorted[$mid];
        $mean = array_sum($rates) / $count;
        $high = $sorted[$count - 1];
        $low = $sorted[0];
        $startRate = $rates[0];
        $current = $rates[$count - 1];

        $belowOrEqual = count(array_filter($rates, static fn (float $r): bool => $r <= $current));
        $percentile = round(($belowOrEqual / $count) * 100, 1);

        $deltaAbs = $current - $startRate;
        $deltaPct = $startRate > 0 ? ($deltaAbs / $startRate) * 100 : 0.0;

        // Compute ~30-day delta from point closest to 30 days before end.
        $endDate = $series[$count - 1]['date'];
        $target30 = gmdate('Y-m-d', strtotime($endDate . ' UTC') - 30 * 86400);
        $rate30 = $startRate;
        foreach ($series as $point) {
            if ($point['date'] <= $target30) {
                $rate30 = $point['rate'];
            } else {
                break;
            }
        }
        $delta30Pct = $rate30 > 0 ? (($current - $rate30) / $rate30) * 100 : 0.0;

        return [
            'current' => round($current, 6),
            'start_rate' => round($startRate, 6),
            'high' => round($high, 6),
            'low' => round($low, 6),
            'median' => round($median, 6),
            'mean' => round($mean, 6),
            'delta_period_abs' => round($deltaAbs, 6),
            'delta_period_pct' => round($deltaPct, 4),
            'delta_30d_pct' => round($delta30Pct, 4),
            'percentile_rank' => $percentile,
            'points' => $count,
            'effective_start' => $series[0]['date'],
            'effective_end' => $endDate,
        ];
    }

    /**
     * Read JSON cache record from api_cache if not expired.
     *
     * @return array<string, mixed>|null
     */
    private function getApiCache(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT payload_json FROM api_cache WHERE cache_key = ? AND expires_at > ? LIMIT 1');
        $stmt->execute([$key, utc_now()]);
        $json = $stmt->fetchColumn();
        if (!is_string($json) || $json === '') {
            return null;
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Write JSON cache record to api_cache.
     *
     * @param array<string, mixed> $payload
     */
    private function setApiCache(string $key, array $payload, int $ttlSeconds, string $source): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return;
        }
        $now = utc_now();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttlSeconds);

        $stmt = $this->pdo->prepare(
            'INSERT INTO api_cache (cache_key, payload_json, http_status, source, fetched_at, expires_at)
             VALUES (?, ?, 200, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               payload_json = VALUES(payload_json),
               source = VALUES(source),
               fetched_at = VALUES(fetched_at),
               expires_at = VALUES(expires_at)'
        );
        $stmt->execute([$key, $encoded, $source, $now, $expiresAt]);
    }

    /**
     * Log upstream provider health & latency telemetry.
     */
    private function logHealth(
        string $source,
        string $endpointType,
        int $httpStatus,
        int $latencyMs,
        ?string $latestRateDate,
        string $status,
        ?string $errorMessage
    ): void {
        try {
            $safeStatus = in_array($status, ['ok', 'degraded', 'error'], true) ? $status : 'error';
            $stmt = $this->pdo->prepare(
                'INSERT INTO source_health_log (source, endpoint_type, http_status, latency_ms, latest_rate_date, status, error_message, checked_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                mb_substr($source, 0, 32),
                mb_substr($endpointType, 0, 40),
                $httpStatus > 0 ? $httpStatus : null,
                $latencyMs >= 0 ? $latencyMs : null,
                ($latestRateDate !== null && valid_date($latestRateDate)) ? $latestRateDate : null,
                $safeStatus,
                $errorMessage !== null ? mb_substr($errorMessage, 0, 255) : null,
                utc_now(),
            ]);
        } catch (Throwable $e) {
            error_log('[RateDrift] Failed to log source health: ' . $e->getMessage());
        }
    }

    /**
     * Standardized error payload when a rate cannot be resolved.
     *
     * @return array<string, mixed>
     */
    private function emptyRateError(string $base, string $quote, string $requestedDate, string $message): array
    {
        return [
            'ok' => false,
            'base' => strtoupper(trim($base)),
            'quote' => strtoupper(trim($quote)),
            'rate' => null,
            'source' => null,
            'source_label' => null,
            'source_badge' => null,
            'requested_date' => $requestedDate,
            'effective_date' => null,
            'is_immutable' => false,
            'is_weekend_fallback' => false,
            'stale' => false,
            'fetched_at' => null,
            'cached' => false,
            'error' => $message,
        ];
    }
}
