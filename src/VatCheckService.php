<?php

declare(strict_types=1);

/**
 * EU & UK B2B VAT Pre-Check Service.
 * Primary: Official EC VIES REST API
 * Fallback #1: VATComply VAT Proxy
 * Fallback #2: CheckVAT (strictly capped at < 18 live calls/hr locally)
 * UK (GB) / Format-only: CheckVAT /format + local deterministic modulus check-digit validation
 */
final class VatCheckService
{
    private const LIVE_CACHE_TTL_SECONDS = 86400;    // 24 hours
    private const FORMAT_CACHE_TTL_SECONDS = 604800; // 7 days
    private const TRANSIENT_ERR_TTL_SECONDS = 120;   // 2 minutes
    private const CHECKVAT_HOURLY_CAP = 18;

    /** @var list<string> EU member states + Northern Ireland (XI) supported by VIES (Greece is EL) */
    private const EU_VIES_CODES = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES',
        'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT',
        'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI',
    ];

    /** @var array<string, string> Basic EU/UK structural syntax patterns */
    private const FORMAT_PATTERNS = [
        'AT' => '/^U\d{8}$/',
        'BE' => '/^[01]\d{9}$/',
        'BG' => '/^\d{9,10}$/',
        'CY' => '/^\d{8}[A-Z]$/',
        'CZ' => '/^\d{8,10}$/',
        'DE' => '/^\d{9}$/',
        'DK' => '/^\d{8}$/',
        'EE' => '/^\d{9}$/',
        'EL' => '/^\d{9}$/',
        'ES' => '/^[A-Z0-9]\d{7}[A-Z0-9]$/',
        'FI' => '/^\d{8}$/',
        'FR' => '/^[A-HJ-NP-Z0-9]{2}\d{9}$/',
        'GB' => '/^(\d{9}|\d{12}|GD\d{3}|HA\d{3})$/',
        'HR' => '/^\d{11}$/',
        'HU' => '/^\d{8}$/',
        'IE' => '/^(\d{7}[A-W]{1,2}|\d[A-Z+*]\d{5}[A-W])$/',
        'IT' => '/^\d{11}$/',
        'LT' => '/^(\d{9}|\d{12})$/',
        'LU' => '/^\d{8}$/',
        'LV' => '/^\d{11}$/',
        'MT' => '/^\d{8}$/',
        'NL' => '/^\d{9}B\d{2}$/',
        'PL' => '/^\d{10}$/',
        'PT' => '/^\d{9}$/',
        'RO' => '/^\d{2,10}$/',
        'SE' => '/^\d{12}$/',
        'SI' => '/^\d{8}$/',
        'SK' => '/^\d{10}$/',
        'XI' => '/^(\d{9}|\d{12}|GD\d{3}|HA\d{3})$/',
    ];

    /** @var list<string> Transient VIES error codes that must NEVER be reported as invalid */
    private const TRANSIENT_VIES_ERRORS = [
        'MS_UNAVAILABLE',
        'GLOBAL_MAX_CONCURRENT_REQ',
        'MS_MAX_CONCURRENT_REQ',
        'SERVICE_UNAVAILABLE',
        'SERVER_BUSY',
        'TIMEOUT',
    ];

    private PDO $pdo;
    private HttpClient $http;

    public function __construct(?PDO $pdo = null, ?HttpClient $http = null)
    {
        $this->pdo = $pdo ?? db();
        $this->http = $http ?? new HttpClient();
    }

    /**
     * Normalize and validate a client VAT number, persisting scoped audit evidence.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>
     */
    public function checkVat(string $rawInput, array $scope, bool $forceRefresh = false): array
    {
        $normalized = $this->normalizeInput($rawInput);
        if (!$normalized['ok']) {
            return [
                'ok' => false,
                'status' => 'invalid_input',
                'normalized_vat' => $normalized['cleaned'],
                'country_code' => $normalized['country_code'],
                'vat_number' => $normalized['vat_number'],
                'check_mode' => 'format_only',
                'is_valid' => false,
                'format_valid' => false,
                'trader_name' => null,
                'trader_address' => null,
                'consultation_number' => null,
                'raw_source' => 'local_syntax',
                'cached' => false,
                'checked_at' => utc_now(),
                'expires_at' => null,
                'message' => $normalized['error'],
                'checkvat_remaining_hourly' => $this->remainingCheckVatQuota(),
            ];
        }

        $cc = $normalized['country_code'];
        $vatNum = $normalized['vat_number'];
        $fullVat = $cc . $vatNum;
        $isEuVies = in_array($cc, self::EU_VIES_CODES, true);
        $localFormatValid = $this->checkLocalFormat($cc, $vatNum);

        // 1. Check active cache in vat_checks (shared read across non-expired audit cache, copy scoped log row if requested for a different user)
        if (!$forceRefresh) {
            $cached = $this->findCachedCheck($fullVat, $scope);
            if ($cached !== null) {
                $cached['checkvat_remaining_hourly'] = $this->remainingCheckVatQuota();
                return $cached;
            }
        }

        // 2. Non-EU / UK (GB): route to CheckVAT /format + local modulus check-digit verification.
        if (!$isEuVies) {
            return $this->runFormatOnlyCheck($cc, $vatNum, $fullVat, $localFormatValid, $scope);
        }

        // 3. EU VAT number: guard against hammering temporarily unavailable member state
        $errCacheKey = 'vat_err:' . $fullVat;
        $recentErr = $this->getApiCache($errCacheKey);
        if (!$forceRefresh && $recentErr !== null) {
            $recentErr['cached'] = true;
            $recentErr['checkvat_remaining_hourly'] = $this->remainingCheckVatQuota();
            return $recentErr;
        }

        // 4. Primary: Official European Commission VIES REST API
        $vies = $this->queryEcVies($cc, $vatNum);
        if ($vies['outcome'] === 'resolved') {
            $expiresAt = gmdate('Y-m-d H:i:s', time() + self::LIVE_CACHE_TTL_SECONDS);
            $record = $this->persistCheck([
                'country_code' => $cc,
                'vat_number' => $vatNum,
                'normalized_vat' => $fullVat,
                'check_mode' => 'live_vies',
                'is_valid' => $vies['is_valid'],
                'format_valid' => $vies['is_valid'] ? true : $localFormatValid,
                'trader_name' => $vies['trader_name'],
                'trader_address' => $vies['trader_address'],
                'consultation_number' => $vies['consultation_number'],
                'raw_source' => 'ec_vies',
                'expires_at' => $expiresAt,
            ], $scope);

            $record['ok'] = true;
            $record['status'] = $vies['is_valid'] ? 'valid' : ($vies['user_error'] === 'INVALID_INPUT' ? 'invalid_input' : 'invalid');
            $record['user_error'] = $vies['user_error'];
            $record['cached'] = false;
            $record['message'] = $vies['message'];
            $record['checkvat_remaining_hourly'] = $this->remainingCheckVatQuota();
            return $record;
        }

        // 5. Fallback #1: VATComply VAT Proxy
        $vc = $this->queryVatComply($fullVat);
        if ($vc['outcome'] === 'resolved') {
            $expiresAt = gmdate('Y-m-d H:i:s', time() + self::LIVE_CACHE_TTL_SECONDS);
            $record = $this->persistCheck([
                'country_code' => $cc,
                'vat_number' => $vatNum,
                'normalized_vat' => $fullVat,
                'check_mode' => 'fallback_vatcomply',
                'is_valid' => $vc['is_valid'],
                'format_valid' => $vc['is_valid'] ? true : $localFormatValid,
                'trader_name' => $vc['trader_name'],
                'trader_address' => $vc['trader_address'],
                'consultation_number' => null,
                'raw_source' => 'vatcomply',
                'expires_at' => $expiresAt,
            ], $scope);

            $record['ok'] = true;
            $record['status'] = $vc['is_valid'] ? 'valid' : 'invalid';
            $record['cached'] = false;
            $record['message'] = $vc['is_valid']
                ? 'Active EU VAT confirmed via VATComply VIES mirror.'
                : 'VAT number not registered as active in VIES (via VATComply mirror).';
            $record['checkvat_remaining_hourly'] = $this->remainingCheckVatQuota();
            return $record;
        }

        // 6. Fallback #2: CheckVAT (ONLY if local hourly usage < 18)
        if ($this->remainingCheckVatQuota() > 0) {
            $cv = $this->queryCheckVatLive($fullVat);
            if ($cv['outcome'] === 'resolved') {
                $expiresAt = gmdate('Y-m-d H:i:s', time() + self::LIVE_CACHE_TTL_SECONDS);
                $record = $this->persistCheck([
                    'country_code' => $cc,
                    'vat_number' => $vatNum,
                    'normalized_vat' => $fullVat,
                    'check_mode' => 'checkvat',
                    'is_valid' => $cv['is_valid'],
                    'format_valid' => $cv['format_valid'] ?? $localFormatValid,
                    'trader_name' => $cv['trader_name'],
                    'trader_address' => $cv['trader_address'],
                    'consultation_number' => $cv['consultation_number'],
                    'raw_source' => 'checkvat',
                    'expires_at' => $expiresAt,
                ], $scope);

                $record['ok'] = true;
                $record['status'] = $cv['is_valid'] ? 'valid' : 'invalid';
                $record['cached'] = false;
                $record['message'] = $cv['message'];
                $record['checkvat_remaining_hourly'] = $this->remainingCheckVatQuota();
                return $record;
            }
        }

        // 7. Honest indeterminate result (NEVER fabricate valid/invalid!).
        $unavailablePayload = [
            'ok' => false,
            'status' => 'unavailable',
            'country_code' => $cc,
            'vat_number' => $vatNum,
            'normalized_vat' => $fullVat,
            'check_mode' => 'unavailable',
            'is_valid' => null,
            'format_valid' => $localFormatValid,
            'trader_name' => null,
            'trader_address' => null,
            'consultation_number' => null,
            'raw_source' => 'ec_vies',
            'checked_at' => utc_now(),
            'expires_at' => null,
            'cached' => false,
            'message' => 'Live EU VIES verification is temporarily unavailable (' . ($vies['user_error'] ?? 'upstream timeout') . '). Do not treat this as invalid; please retry shortly.',
            'checkvat_remaining_hourly' => $this->remainingCheckVatQuota(),
        ];
        $this->setApiCache($errCacheKey, $unavailablePayload, self::TRANSIENT_ERR_TTL_SECONDS, 'ec_vies');
        return $unavailablePayload;
    }

    /**
     * List scoped past VAT checks for the current user or guest session.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return list<array<string, mixed>>
     */
    public function getHistory(array $scope, int $limit = 50): array
    {
        $where = scope_where_clause($scope);
        $safeLimit = max(1, min(100, $limit));

        $sql = sprintf(
            'SELECT id, country_code, vat_number, normalized_vat, check_mode, is_valid, format_valid,
                    trader_name, trader_address, consultation_number, raw_source, checked_at, expires_at
             FROM vat_checks
             WHERE %s
             ORDER BY checked_at DESC, id DESC
             LIMIT %d',
            $where['sql'],
            $safeLimit
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($where['params']);
        $rows = $stmt->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'country_code' => (string) $row['country_code'],
                'vat_number' => (string) $row['vat_number'],
                'normalized_vat' => (string) $row['normalized_vat'],
                'check_mode' => (string) $row['check_mode'],
                'status' => $row['check_mode'] === 'format_only'
                    ? 'format_only'
                    : (((int) $row['is_valid'] === 1) ? 'valid' : 'invalid'),
                'is_valid' => $row['check_mode'] === 'format_only' ? null : (bool) $row['is_valid'],
                'format_valid' => (bool) $row['format_valid'],
                'trader_name' => $row['trader_name'],
                'trader_address' => $row['trader_address'],
                'consultation_number' => $row['consultation_number'],
                'raw_source' => (string) $row['raw_source'],
                'checked_at' => (string) $row['checked_at'],
                'expires_at' => (string) $row['expires_at'],
            ];
        }

        return $out;
    }

    /**
     * Return remaining hourly free-tier safety quota for CheckVAT calls (live + format).
     */
    public function remainingCheckVatQuota(): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - 3600);
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM source_health_log
             WHERE source = 'checkvat' AND endpoint_type IN ('vat_check', 'vat_format') AND checked_at >= ?"
        );
        $stmt->execute([$cutoff]);
        $used = (int) $stmt->fetchColumn();
        return max(0, self::CHECKVAT_HOURLY_CAP - $used);
    }

    /**
     * Normalize raw user VAT input and handle Greece (GR -> EL) hint cleanly.
     *
     * @return array{ok:bool,cleaned:string,country_code:string,vat_number:string,error:?string}
     */
    private function normalizeInput(string $raw): array
    {
        $cleaned = strtoupper((string) preg_replace('/[\s.\-_,]+/', '', trim($raw)));
        if ($cleaned === '' || preg_match('/^([A-Z]{2})([A-Z0-9+*]{2,14})$/', $cleaned, $m) !== 1) {
            return [
                'ok' => false,
                'cleaned' => $cleaned,
                'country_code' => '',
                'vat_number' => '',
                'error' => 'Enter a 2-letter country prefix followed by the VAT number (for example IE6388047V or DE123456789).',
            ];
        }

        $cc = $m[1];
        $num = $m[2];
        // EU VIES uses EL for Greece instead of ISO GR.
        if ($cc === 'GR') {
            $cc = 'EL';
            $cleaned = $cc . $num;
        }

        return [
            'ok' => true,
            'cleaned' => $cleaned,
            'country_code' => $cc,
            'vat_number' => $num,
            'error' => null,
        ];
    }

    /**
     * Query Official European Commission VIES REST endpoint.
     *
     * @return array{outcome:string,is_valid:bool,user_error:string,trader_name:?string,trader_address:?string,consultation_number:?string,message:string}
     */
    private function queryEcVies(string $cc, string $vatNum): array
    {
        $url = sprintf(
            'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/%s/vat/%s',
            rawurlencode($cc),
            rawurlencode($vatNum)
        );
        $res = $this->http->getJson($url);

        if (!$res['ok'] || !is_array($res['data'])) {
            $this->logHealth('ec_vies', 'vat_check', $res['status'], $res['latency_ms'], 'error', $res['error']);
            return [
                'outcome' => 'unavailable',
                'is_valid' => false,
                'user_error' => 'HTTP_' . $res['status'],
                'trader_name' => null,
                'trader_address' => null,
                'consultation_number' => null,
                'message' => $res['error'] ?? 'EC VIES request failed.',
            ];
        }

        $data = $res['data'];
        $userError = strtoupper(trim((string) ($data['userError'] ?? '')));
        $isValidRaw = (bool) ($data['isValid'] ?? false);

        if (in_array($userError, self::TRANSIENT_VIES_ERRORS, true)) {
            $this->logHealth('ec_vies', 'vat_check', $res['status'], $res['latency_ms'], 'degraded', $userError);
            return [
                'outcome' => 'unavailable',
                'is_valid' => false,
                'user_error' => $userError,
                'trader_name' => null,
                'trader_address' => null,
                'consultation_number' => null,
                'message' => 'Member state VIES service busy (' . $userError . ').',
            ];
        }

        $isValid = ($isValidRaw === true && $userError === 'VALID');
        $name = $this->cleanDashNull($data['name'] ?? null);
        $address = $this->cleanDashNull($data['address'] ?? null);
        $reqId = trim((string) ($data['requestIdentifier'] ?? ''));
        $consultation = $reqId !== '' ? mb_substr($reqId, 0, 128) : null;

        $this->logHealth('ec_vies', 'vat_check', $res['status'], $res['latency_ms'], 'ok', null);

        $message = match (true) {
            $isValid && $consultation === null => 'Valid active EU VAT number verified live via official European Commission VIES. Note: the EC VIES consultation ID is only issued when a requester VAT number is supplied.',
            $isValid => 'Valid active EU VAT number verified live via official European Commission VIES.',
            $userError === 'INVALID_INPUT' => 'Country code or VAT syntax was rejected as invalid input by EU VIES.',
            default => 'VAT number is not registered or not active for cross border EU B2B transactions.',
        };

        return [
            'outcome' => 'resolved',
            'is_valid' => $isValid,
            'user_error' => $userError !== '' ? $userError : ($isValid ? 'VALID' : 'INVALID'),
            'trader_name' => $name !== null ? mb_substr($name, 0, 255) : null,
            'trader_address' => $address,
            'consultation_number' => $consultation,
            'message' => $message,
        ];
    }

    /**
     * Query VATComply VAT Proxy fallback.
     *
     * @return array{outcome:string,is_valid:bool,trader_name:?string,trader_address:?string}
     */
    private function queryVatComply(string $fullVat): array
    {
        $url = 'https://api.vatcomply.com/vat?vat_number=' . rawurlencode($fullVat);
        $res = $this->http->getJson($url);

        if (!$res['ok'] || !is_array($res['data']) || !array_key_exists('valid', $res['data'])) {
            $this->logHealth('vatcomply', 'vat_check', $res['status'], $res['latency_ms'], 'error', $res['error']);
            return ['outcome' => 'unavailable', 'is_valid' => false, 'trader_name' => null, 'trader_address' => null];
        }

        $this->logHealth('vatcomply', 'vat_check', $res['status'], $res['latency_ms'], 'ok', null);
        $name = $this->cleanDashNull($res['data']['name'] ?? null);
        $address = $this->cleanDashNull($res['data']['address'] ?? null);

        return [
            'outcome' => 'resolved',
            'is_valid' => (bool) $res['data']['valid'],
            'trader_name' => $name !== null ? mb_substr($name, 0, 255) : null,
            'trader_address' => $address,
        ];
    }

    /**
     * Query CheckVAT live fallback (strictly respecting free-tier cap and aborting on 402/429).
     *
     * @return array{outcome:string,is_valid:bool,format_valid:?bool,trader_name:?string,trader_address:?string,consultation_number:?string,message:string}
     */
    private function queryCheckVatLive(string $fullVat): array
    {
        $url = 'https://checkvatnumber.co.uk/api/v1/check/' . rawurlencode($fullVat);
        $res = $this->http->getJson($url);

        // Immediately record every outbound attempt so hourly cap cannot be exceeded.
        if ($res['status'] === 402 || $res['status'] === 429) {
            $this->logHealth('checkvat', 'vat_check', $res['status'], $res['latency_ms'], 'degraded', 'Rate cap or payment gate reached.');
            return ['outcome' => 'unavailable', 'is_valid' => false, 'format_valid' => null, 'trader_name' => null, 'trader_address' => null, 'consultation_number' => null, 'message' => 'CheckVAT rate limit reached.'];
        }

        if (!$res['ok'] || !is_array($res['data']) || !array_key_exists('valid', $res['data'])) {
            $this->logHealth('checkvat', 'vat_check', $res['status'], $res['latency_ms'], 'error', $res['error']);
            return ['outcome' => 'unavailable', 'is_valid' => false, 'format_valid' => null, 'trader_name' => null, 'trader_address' => null, 'consultation_number' => null, 'message' => 'CheckVAT unavailable.'];
        }

        $this->logHealth('checkvat', 'vat_check', $res['status'], $res['latency_ms'], 'ok', null);
        $data = $res['data'];

        return [
            'outcome' => 'resolved',
            'is_valid' => (bool) $data['valid'],
            'format_valid' => isset($data['formatValid']) ? (bool) $data['formatValid'] : null,
            'trader_name' => $this->cleanDashNull($data['name'] ?? null),
            'trader_address' => $this->cleanDashNull($data['address'] ?? null),
            'consultation_number' => $this->cleanDashNull($data['consultationNumber'] ?? null),
            'message' => (string) ($data['message'] ?? ((bool) $data['valid'] ? 'Valid VAT via CheckVAT.' : 'Invalid VAT via CheckVAT.')),
        ];
    }

    /**
     * Format & check-digit validation for UK (GB) or non-VIES prefixes.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>
     */
    private function runFormatOnlyCheck(string $cc, string $vatNum, string $fullVat, bool $localFormatValid, array $scope): array
    {
        $formatValid = $localFormatValid;
        $rawSource = 'local_format';
        $message = $cc === 'GB'
            ? ($formatValid
                ? 'UK VAT format and check digits look valid. Live HMRC registration lookup is outside EU VIES.'
                : 'UK VAT number failed format or modulus check digit verification.')
            : ($formatValid
                ? 'VAT syntax matches standard pattern. Live registry lookup covers EU member states and XI.'
                : 'Unrecognized country prefix or invalid VAT format.');

        // Optionally verify UK/other formats via CheckVAT stateless /format endpoint if quota allows.
        if ($this->remainingCheckVatQuota() > 0) {
            $url = 'https://checkvatnumber.co.uk/api/v1/format/' . rawurlencode($fullVat);
            $res = $this->http->getJson($url);
            if ($res['status'] === 402 || $res['status'] === 429) {
                $this->logHealth('checkvat', 'vat_format', $res['status'], $res['latency_ms'], 'degraded', 'Rate cap reached.');
            } elseif ($res['ok'] && is_array($res['data']) && array_key_exists('formatValid', $res['data'])) {
                $this->logHealth('checkvat', 'vat_format', $res['status'], $res['latency_ms'], 'ok', null);
                $formatValid = (bool) $res['data']['formatValid'];
                $rawSource = 'checkvat_format';
                $upstreamMsg = trim((string) ($res['data']['message'] ?? ''));
                if ($upstreamMsg !== '') {
                    $message = $upstreamMsg . ' (Format and check digit validation only; live UK HMRC registration check is outside EU VIES.)';
                }
            } else {
                $this->logHealth('checkvat', 'vat_format', $res['status'], $res['latency_ms'], 'error', $res['error']);
            }
        }

        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::FORMAT_CACHE_TTL_SECONDS);
        $record = $this->persistCheck([
            'country_code' => $cc,
            'vat_number' => $vatNum,
            'normalized_vat' => $fullVat,
            'check_mode' => 'format_only',
            'is_valid' => false,
            'format_valid' => $formatValid,
            'trader_name' => null,
            'trader_address' => null,
            'consultation_number' => null,
            'raw_source' => $rawSource,
            'expires_at' => $expiresAt,
        ], $scope);

        $record['ok'] = true;
        $record['status'] = 'format_only';
        $record['is_valid'] = null;
        $record['cached'] = false;
        $record['message'] = $message;
        $record['checkvat_remaining_hourly'] = $this->remainingCheckVatQuota();
        return $record;
    }

    /**
     * Local structural regex + UK modulus-97 check-digit verifier.
     */
    private function checkLocalFormat(string $cc, string $vatNum): bool
    {
        if (!isset(self::FORMAT_PATTERNS[$cc])) {
            return false;
        }
        if (preg_match(self::FORMAT_PATTERNS[$cc], $vatNum) !== 1) {
            return false;
        }

        if (($cc === 'GB' || $cc === 'XI') && preg_match('/^\d{9}(\d{3})?$/', $vatNum) === 1) {
            $digits = substr($vatNum, 0, 9);
            $weights = [8, 7, 6, 5, 4, 3, 2];
            $sum = 0;
            for ($i = 0; $i < 7; $i++) {
                $sum += ((int) $digits[$i]) * $weights[$i];
            }
            $check = (int) substr($digits, 7, 2);
            $rem = $sum + $check;
            return ($rem % 97 === 0) || (($rem + 55) % 97 === 0);
        }

        return true;
    }

    /**
     * Find non-expired cached check in vat_checks scoped strictly to owner OR global non-expired reference.
     * Wait: to guarantee zero cross-visitor history leakage while respecting 24h EC cache limits,
     * we read an existing non-expired row for the SAME normalized_vat from vat_checks ONLY for
     * technical cache hit (never exposing another user's row id), and persist a fresh owner-scoped log copy if new owner.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>|null
     */
    private function findCachedCheck(string $fullVat, array $scope): ?array
    {
        $now = utc_now();
        $where = scope_where_clause($scope);

        $stmt = $this->pdo->prepare(sprintf(
            'SELECT id, country_code, vat_number, normalized_vat, check_mode, is_valid, format_valid,
                    trader_name, trader_address, consultation_number, raw_source, checked_at, expires_at
             FROM vat_checks
             WHERE normalized_vat = ? AND expires_at > ? AND %s
             ORDER BY checked_at DESC, id DESC
             LIMIT 1',
            $where['sql']
        ));
        $stmt->execute(array_merge([$fullVat, $now], $where['params']));
        $row = $stmt->fetch();

        if (is_array($row)) {
            $isFormatOnly = $row['check_mode'] === 'format_only';
            return [
                'ok' => true,
                'id' => (int) $row['id'],
                'country_code' => (string) $row['country_code'],
                'vat_number' => (string) $row['vat_number'],
                'normalized_vat' => (string) $row['normalized_vat'],
                'check_mode' => (string) $row['check_mode'],
                'status' => $isFormatOnly ? 'format_only' : (((int) $row['is_valid'] === 1) ? 'valid' : 'invalid'),
                'is_valid' => $isFormatOnly ? null : (bool) $row['is_valid'],
                'format_valid' => (bool) $row['format_valid'],
                'trader_name' => $row['trader_name'],
                'trader_address' => $row['trader_address'],
                'consultation_number' => $row['consultation_number'],
                'raw_source' => (string) $row['raw_source'],
                'checked_at' => (string) $row['checked_at'],
                'expires_at' => (string) $row['expires_at'],
                'cached' => true,
                'message' => $isFormatOnly
                    ? 'Served from 7 day format validation cache.'
                    : 'Served from 24 hour verified VIES cache.',
            ];
        }

        // Secondary: check shared technical api_cache so two different visitors checking IE6388047V within 24h don't hammer EC.
        $shared = $this->getApiCache('vat_shared:' . $fullVat);
        if ($shared !== null) {
            $record = $this->persistCheck([
                'country_code' => (string) $shared['country_code'],
                'vat_number' => (string) $shared['vat_number'],
                'normalized_vat' => (string) $shared['normalized_vat'],
                'check_mode' => (string) $shared['check_mode'],
                'is_valid' => (bool) ($shared['is_valid_bool'] ?? false),
                'format_valid' => (bool) $shared['format_valid'],
                'trader_name' => $shared['trader_name'],
                'trader_address' => $shared['trader_address'],
                'consultation_number' => $shared['consultation_number'],
                'raw_source' => (string) $shared['raw_source'],
                'expires_at' => (string) $shared['expires_at'],
            ], $scope);

            $isFormatOnly = $record['check_mode'] === 'format_only';
            $record['ok'] = true;
            $record['status'] = $isFormatOnly ? 'format_only' : (((bool) $shared['is_valid_bool']) ? 'valid' : 'invalid');
            $record['is_valid'] = $isFormatOnly ? null : (bool) $shared['is_valid_bool'];
            $record['cached'] = true;
            $record['message'] = $isFormatOnly
                ? 'Served from 7 day format validation cache.'
                : 'Served from 24 hour verified VIES cache.';
            return $record;
        }

        return null;
    }

    /**
     * Persist an owner-scoped VAT verification row and refresh technical shared cache.
     *
     * @param array<string, mixed> $data
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>
     */
    private function persistCheck(array $data, array $scope): array
    {
        $checkedAt = utc_now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO vat_checks (
                user_id, session_key, country_code, vat_number, normalized_vat,
                check_mode, is_valid, format_valid, trader_name, trader_address,
                consultation_number, raw_source, checked_at, expires_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $scope['user_id'],
            $scope['session_key'],
            $data['country_code'],
            $data['vat_number'],
            $data['normalized_vat'],
            $data['check_mode'],
            !empty($data['is_valid']) ? 1 : 0,
            !empty($data['format_valid']) ? 1 : 0,
            $data['trader_name'],
            $data['trader_address'],
            $data['consultation_number'],
            $data['raw_source'],
            $checkedAt,
            $data['expires_at'],
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $ttl = max(60, strtotime((string) $data['expires_at'] . ' UTC') - time());

        $this->setApiCache('vat_shared:' . $data['normalized_vat'], [
            'country_code' => $data['country_code'],
            'vat_number' => $data['vat_number'],
            'normalized_vat' => $data['normalized_vat'],
            'check_mode' => $data['check_mode'],
            'is_valid_bool' => !empty($data['is_valid']),
            'format_valid' => !empty($data['format_valid']),
            'trader_name' => $data['trader_name'],
            'trader_address' => $data['trader_address'],
            'consultation_number' => $data['consultation_number'],
            'raw_source' => $data['raw_source'],
            'expires_at' => $data['expires_at'],
        ], $ttl, (string) $data['raw_source']);

        return [
            'id' => $id,
            'country_code' => $data['country_code'],
            'vat_number' => $data['vat_number'],
            'normalized_vat' => $data['normalized_vat'],
            'check_mode' => $data['check_mode'],
            'is_valid' => !empty($data['is_valid']),
            'format_valid' => !empty($data['format_valid']),
            'trader_name' => $data['trader_name'],
            'trader_address' => $data['trader_address'],
            'consultation_number' => $data['consultation_number'],
            'raw_source' => $data['raw_source'],
            'checked_at' => $checkedAt,
            'expires_at' => $data['expires_at'],
        ];
    }

    /**
     * Treat literal VIES "---" placeholders as null.
     */
    private function cleanDashNull(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '---' || $trimmed === '-') {
            return null;
        }
        return $trimmed;
    }

    /**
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

    private function logHealth(string $source, string $endpointType, int $httpStatus, int $latencyMs, string $status, ?string $error): void
    {
        try {
            $safeStatus = in_array($status, ['ok', 'degraded', 'error'], true) ? $status : 'error';
            $stmt = $this->pdo->prepare(
                'INSERT INTO source_health_log (source, endpoint_type, http_status, latency_ms, latest_rate_date, status, error_message, checked_at)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, ?)'
            );
            $stmt->execute([
                mb_substr($source, 0, 32),
                mb_substr($endpointType, 0, 40),
                $httpStatus > 0 ? $httpStatus : null,
                $latencyMs >= 0 ? $latencyMs : null,
                $safeStatus,
                $error !== null ? mb_substr($error, 0, 255) : null,
                utc_now(),
            ]);
        } catch (Throwable $e) {
            error_log('[RateDrift] Failed to log VAT source health: ' . $e->getMessage());
        }
    }
}
