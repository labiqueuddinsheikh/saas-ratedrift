<?php

declare(strict_types=1);

/**
 * Hardened outbound HTTPS-only cURL client enforcing strict SSRF allowlists,
 * TLS verification, manual per-hop redirect validation, timeouts, response size caps,
 * and Content-Type validation.
 */
final class HttpClient
{
    private const MAX_BYTES = 2097152; // 2 MB hard cap
    private const MAX_REDIRECTS = 3;
    private const CONNECT_TIMEOUT = 4;
    private const REQUEST_TIMEOUT = 8;
    private const USER_AGENT = 'RateDrift/1.0 (+https://github.com/labiqueuddinsheikh/saas-ratedrift)';

    /**
     * Exact host allowlist mapped to permitted path prefixes.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_HOST_PATHS = [
        'api.frankfurter.dev' => ['/v1/'],
        'www.ecb.europa.eu' => ['/stats/eurofxref/'],
        'api.vatcomply.com' => ['/rates', '/vat'],
        'cdn.jsdelivr.net' => ['/npm/@fawazahmed0/currency-api@'],
        'latest.currency-api.pages.dev' => ['/v1/'],
        'www.cnb.cz' => ['/en/financial-markets/foreign-exchange-market/central-bank-exchange-rate-fixing/central-bank-exchange-rate-fixing/daily.txt'],
        'ec.europa.eu' => ['/taxation_customs/vies/rest-api/'],
        'checkvatnumber.co.uk' => ['/api/v1/'],
    ];

    /**
     * Allowed response media types (prefix match before semicolon).
     *
     * @var list<string>
     */
    private const ALLOWED_CONTENT_TYPES = [
        'application/json',
        'text/xml',
        'application/xml',
        'text/plain',
    ];

    /**
     * Validate a URL strictly against HTTPS-only scheme, host allowlist, and path prefixes.
     * Permits ".." strictly inside Frankfurter date-range queries (/v1/YYYY-MM-DD..YYYY-MM-DD).
     */
    public function isAllowedUrl(string $url): bool
    {
        if ($url === '' || str_contains($url, "\0") || str_contains($url, '\\')) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return false;
        }

        // Disallow credentials or non-standard ports.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        if ($host === '' || $path === '' || str_contains($path, '\\') || stripos($path, '%2e') !== false || stripos($path, '%5c') !== false) {
            return false;
        }

        // Reject path-segment traversal ('.' or '..' segments).
        $segments = explode('/', $path);
        if (in_array('..', $segments, true) || in_array('.', $segments, true)) {
            return false;
        }

        // Reject literal '..' anywhere EXCEPT strict Frankfurter date range endpoint.
        if (str_contains($path, '..')) {
            if ($host !== 'api.frankfurter.dev') {
                return false;
            }
            if (preg_match('#^/v1/\d{4}-\d{2}-\d{2}\.\.\d{4}-\d{2}-\d{2}$#', $path) !== 1) {
                return false;
            }
        }

        if (isset(self::ALLOWED_HOST_PATHS[$host])) {
            foreach (self::ALLOWED_HOST_PATHS[$host] as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    return true;
                }
            }
            return false;
        }

        // Allow dated fawazahmed0 Cloudflare Pages mirrors: YYYY-MM-DD.currency-api.pages.dev/v1/...
        if (preg_match('/^\d{4}-\d{2}-\d{2}\.currency-api\.pages\.dev$/', $host) === 1) {
            return str_starts_with($path, '/v1/');
        }

        return false;
    }

    /**
     * Resolve a redirect Location header relative to the current HTTPS URL.
     */
    public function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        $loc = trim($location);
        if ($loc === '' || str_contains($loc, "\r") || str_contains($loc, "\n") || str_contains($loc, "\0")) {
            return '';
        }

        // Absolute URL with scheme.
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $loc) === 1) {
            return $loc;
        }

        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return '';
        }

        $scheme = strtolower((string) $base['scheme']);
        $host = (string) $base['host'];
        $port = isset($base['port']) ? ':' . (int) $base['port'] : '';

        // Protocol-relative redirect (//host/path).
        if (str_starts_with($loc, '//')) {
            return $scheme . ':' . $loc;
        }

        // Root-relative redirect (/path).
        if (str_starts_with($loc, '/')) {
            return $scheme . '://' . $host . $port . $loc;
        }

        // Relative path redirect.
        $basePath = (string) ($base['path'] ?? '/');
        $dir = substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
        return $scheme . '://' . $host . $port . $dir . $loc;
    }

    /**
     * Perform a hardened HTTPS GET request with manual per-hop redirect allowlist validation.
     *
     * @param list<string>|null $allowedContentTypes Optional tighter content-type allowlist.
     * @return array{ok:bool,status:int,content_type:string,body:string,latency_ms:int,error:?string,final_url:string}
     */
    public function get(string $url, ?array $allowedContentTypes = null, int $timeoutSeconds = self::REQUEST_TIMEOUT): array
    {
        $overallStart = microtime(true);
        $totalBudget = max(2, min(self::REQUEST_TIMEOUT, $timeoutSeconds));
        $allowedTypes = $allowedContentTypes ?? self::ALLOWED_CONTENT_TYPES;
        $currentUrl = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (!$this->isAllowedUrl($currentUrl)) {
                return [
                    'ok' => false,
                    'status' => 0,
                    'content_type' => '',
                    'body' => '',
                    'latency_ms' => (int) round((microtime(true) - $overallStart) * 1000),
                    'error' => $hop === 0
                        ? 'Outbound URL rejected by host/path allowlist.'
                        : 'Redirect destination rejected by allowlist.',
                    'final_url' => $currentUrl,
                ];
            }

            $elapsed = microtime(true) - $overallStart;
            $remaining = (int) ceil($totalBudget - $elapsed);
            if ($hop > 0 && $remaining <= 0) {
                return [
                    'ok' => false,
                    'status' => 0,
                    'content_type' => '',
                    'body' => '',
                    'latency_ms' => (int) round($elapsed * 1000),
                    'error' => 'Request timed out while following redirects.',
                    'final_url' => $currentUrl,
                ];
            }
            $hopTimeout = max(2, min(self::REQUEST_TIMEOUT, $remaining > 0 ? $remaining : 2));

            $body = '';
            $overflow = false;
            $locationHeader = '';

            $ch = curl_init($currentUrl);
            if ($ch === false) {
                return [
                    'ok' => false,
                    'status' => 0,
                    'content_type' => '',
                    'body' => '',
                    'latency_ms' => (int) round((microtime(true) - $overallStart) * 1000),
                    'error' => 'Failed to initialize cURL handle.',
                    'final_url' => $currentUrl,
                ];
            }

            $opts = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false, // Manual hop-by-hop validation
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_CONNECTTIMEOUT => min(self::CONNECT_TIMEOUT, $hopTimeout),
                CURLOPT_TIMEOUT => $hopTimeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => [
                    'User-Agent: ' . self::USER_AGENT,
                    'Accept: application/json, application/xml, text/xml, text/plain',
                ],
                CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$locationHeader): int {
                    $len = strlen($headerLine);
                    $parts = explode(':', $headerLine, 2);
                    if (count($parts) === 2 && strtolower(trim($parts[0])) === 'location') {
                        $locationHeader = trim($parts[1]);
                    }
                    return $len;
                },
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$overflow): int {
                    $len = strlen($chunk);
                    if (strlen($body) + $len > self::MAX_BYTES) {
                        $overflow = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return $len;
                },
            ];

            if (defined('CURLSSLOPT_NATIVE_CA') && defined('CURLOPT_SSL_OPTIONS')) {
                $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }

            curl_setopt_array($ch, $opts);
            $execResult = curl_exec($ch);
            $errno = curl_errno($ch);
            $curlError = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $rawContentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $finalUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_close($ch);

            $latencyMs = (int) round((microtime(true) - $overallStart) * 1000);
            $contentType = strtolower(trim(explode(';', $rawContentType, 2)[0]));

            if ($overflow) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'content_type' => $contentType,
                    'body' => '',
                    'latency_ms' => $latencyMs,
                    'error' => 'Upstream response exceeded 2 MB safety limit.',
                    'final_url' => $finalUrl !== '' ? $finalUrl : $currentUrl,
                ];
            }

            if ($execResult === false || $errno !== 0) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'content_type' => $contentType,
                    'body' => '',
                    'latency_ms' => $latencyMs,
                    'error' => $curlError !== '' ? $curlError : 'Network request failed (cURL error ' . $errno . ').',
                    'final_url' => $finalUrl !== '' ? $finalUrl : $currentUrl,
                ];
            }

            // Handle HTTP redirects manually so EVERY intermediate hop passes allowlist verification.
            if (in_array($status, [301, 302, 303, 307, 308], true) && $locationHeader !== '') {
                if ($hop >= self::MAX_REDIRECTS) {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'content_type' => $contentType,
                        'body' => '',
                        'latency_ms' => $latencyMs,
                        'error' => 'Too many upstream redirects.',
                        'final_url' => $currentUrl,
                    ];
                }

                $nextUrl = $this->resolveRedirectUrl($currentUrl, $locationHeader);
                if ($nextUrl === '' || !$this->isAllowedUrl($nextUrl)) {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'content_type' => $contentType,
                        'body' => '',
                        'latency_ms' => $latencyMs,
                        'error' => 'Redirect destination rejected by allowlist.',
                        'final_url' => $nextUrl !== '' ? $nextUrl : $currentUrl,
                    ];
                }

                $currentUrl = $nextUrl;
                continue;
            }

            // Verify Content-Type allowlist on 2xx responses.
            $ctAllowed = false;
            if ($contentType !== '') {
                foreach ($allowedTypes as $type) {
                    if ($contentType === strtolower($type) || str_starts_with($contentType, strtolower($type) . '+')) {
                        $ctAllowed = true;
                        break;
                    }
                }
            }

            if ($status >= 200 && $status < 300) {
                if (!$ctAllowed) {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'content_type' => $contentType,
                        'body' => '',
                        'latency_ms' => $latencyMs,
                        'error' => 'Unexpected Content-Type from upstream: ' . ($contentType !== '' ? $contentType : 'empty'),
                        'final_url' => $finalUrl !== '' ? $finalUrl : $currentUrl,
                    ];
                }

                return [
                    'ok' => true,
                    'status' => $status,
                    'content_type' => $contentType,
                    'body' => $body,
                    'latency_ms' => $latencyMs,
                    'error' => null,
                    'final_url' => $finalUrl !== '' ? $finalUrl : $currentUrl,
                ];
            }

            return [
                'ok' => false,
                'status' => $status,
                'content_type' => $contentType,
                'body' => $body,
                'latency_ms' => $latencyMs,
                'error' => 'Upstream returned HTTP ' . $status,
                'final_url' => $finalUrl !== '' ? $finalUrl : $currentUrl,
            ];
        }

        return [
            'ok' => false,
            'status' => 0,
            'content_type' => '',
            'body' => '',
            'latency_ms' => (int) round((microtime(true) - $overallStart) * 1000),
            'error' => 'Too many upstream redirects.',
            'final_url' => $currentUrl,
        ];
    }

    /**
     * Convenience JSON GET helper decoding safely into an associative array.
     *
     * @return array{ok:bool,status:int,data:?array<string,mixed>,latency_ms:int,error:?string,final_url:string}
     */
    public function getJson(string $url, int $timeoutSeconds = self::REQUEST_TIMEOUT): array
    {
        $res = $this->get($url, ['application/json'], $timeoutSeconds);
        if (!$res['ok']) {
            return [
                'ok' => false,
                'status' => $res['status'],
                'data' => null,
                'latency_ms' => $res['latency_ms'],
                'error' => $res['error'],
                'final_url' => $res['final_url'],
            ];
        }

        $decoded = json_decode($res['body'], true);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'status' => $res['status'],
                'data' => null,
                'latency_ms' => $res['latency_ms'],
                'error' => 'Invalid JSON returned by upstream.',
                'final_url' => $res['final_url'],
            ];
        }

        return [
            'ok' => true,
            'status' => $res['status'],
            'data' => $decoded,
            'latency_ms' => $res['latency_ms'],
            'error' => null,
            'final_url' => $res['final_url'],
        ];
    }
}
