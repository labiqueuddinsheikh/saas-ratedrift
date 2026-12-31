<?php

declare(strict_types=1);

/**
 * HTML-escape any scalar value for safe template output.
 */
function e(mixed $value): string
{
    if ($value === null) {
        return '';
    }

    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Encode data safely for embedding inside HTML <script type="application/json"> tags.
 */
function safe_json_for_html(mixed $data): string
{
    $json = json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    return $json !== false ? $json : '{}';
}

/**
 * Send a JSON HTTP response and terminate execution cleanly.
 */
function json_response(mixed $data, int $status = 200, array $extraHeaders = []): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        foreach ($extraHeaders as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    $json = json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    echo $json !== false ? $json : '{"ok":false,"error":"JSON encoding failure"}';
    exit;
}

/**
 * Parse a JSON request body or fallback to $_POST cleanly.
 * Enforces a 1 MB body cap to prevent memory exhaustion.
 *
 * @return array<string, mixed>
 */
function read_json_body(): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input', false, null, 0, 1024 * 1024 + 1);
        if ($raw === false || $raw === '') {
            return [];
        }
        if (strlen($raw) > 1024 * 1024) {
            json_response(['ok' => false, 'error' => 'Request body exceeds 1 MB limit.', 'code' => 'payload_too_large'], 413);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            json_response(['ok' => false, 'error' => 'Invalid JSON payload.', 'code' => 'invalid_json'], 400);
        }
        return $decoded;
    }

    $method = request_method();
    if ($method === 'PUT' || $method === 'PATCH' || $method === 'DELETE') {
        $raw = file_get_contents('php://input', false, null, 0, 1024 * 1024 + 1);
        if (is_string($raw) && $raw !== '' && strlen($raw) <= 1024 * 1024) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $parsed = [];
            parse_str($raw, $parsed);
            if (is_array($parsed)) {
                return $parsed;
            }
        }
    }

    return is_array($_POST) ? $_POST : [];
}

/**
 * Neutralize spreadsheet formula injection in CSV export cells.
 */
function csv_safe_cell(mixed $value): string
{
    if ($value === null) {
        return '';
    }

    $str = (string) $value;
    if ($str === '') {
        return '';
    }

    // Leave plain numeric values untouched so accountants can sum numeric columns cleanly.
    if (preg_match('/^-?\d+(\.\d+)?$/', $str) === 1) {
        return $str;
    }

    $triggers = ['=', '+', '-', '@', "\t", "\r", "\f", '|'];
    $first = $str[0];
    if (in_array($first, $triggers, true)) {
        return "'" . $str;
    }

    // Also guard against leading whitespace followed by formula trigger characters.
    $trimmedLeft = ltrim($str, " \n\x0B\0");
    if ($trimmedLeft !== '' && in_array($trimmedLeft[0], $triggers, true)) {
        return "'" . $str;
    }

    return $str;
}

/**
 * Validate and uppercase a 3-letter ISO currency code.
 */
function normalize_currency(?string $code): ?string
{
    if ($code === null) {
        return null;
    }

    $clean = strtoupper(trim($code));
    if (preg_match('/^[A-Z]{3}$/', $clean) !== 1) {
        return null;
    }

    return $clean;
}

/**
 * Strictly validate a YYYY-MM-DD calendar date.
 */
function valid_date(?string $date): bool
{
    if ($date === null) {
        return false;
    }

    $trimmed = trim($date);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $m) !== 1) {
        return false;
    }

    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/**
 * Return true if the validated YYYY-MM-DD date is strictly after today (UTC).
 */
function is_future_date(string $date): bool
{
    return $date > gmdate('Y-m-d');
}

/**
 * Return current UTC timestamp formatted for MySQL DATETIME.
 */
function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/**
 * Return a privacy-preserving SHA-256 hash of the client IP (never stored raw).
 */
function client_ip_hash(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $envKey = trim((string) env_get('APP_KEY', ''));

    if ($envKey !== '') {
        $salt = $envKey;
    } else {
        $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__));
        $host = (string) php_uname('n');
        $inode = @fileinode(__FILE__);
        $salt = hash('sha256', $docRoot . '|' . $host . '|' . __FILE__ . '|' . (string) ($inode !== false ? $inode : 0));
    }

    return hash('sha256', $ip . '|' . $salt);
}

/**
 * Format a monetary value with currency code and clean precision.
 */
function format_money(float|int|string|null $amount, string $currency = 'USD', int $decimals = 2, bool $showSign = false): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }

    $num = (float) $amount;
    $sign = '';
    if ($num < 0) {
        $sign = '-';
    } elseif ($showSign && $num > 0) {
        $sign = '+';
    }

    $code = strtoupper(trim($currency));
    return sprintf('%s%s %s', $sign, number_format(abs($num), $decimals, '.', ','), $code);
}

/**
 * Format an FX exchange rate cleanly (4 to 6 decimal places depending on magnitude).
 */
function format_rate(float|int|string|null $rate, ?int $decimals = null): string
{
    if ($rate === null || $rate === '') {
        return '—';
    }

    $val = (float) $rate;
    if ($decimals === null) {
        if ($val >= 100) {
            $decimals = 4;
        } elseif ($val >= 1) {
            $decimals = 6;
        } else {
            $decimals = 6;
        }
    }

    return number_format($val, $decimals, '.', ',');
}

/**
 * Generate a cryptographically random lowercase hex token.
 */
function random_hex_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

/**
 * Determine HTTP request method, supporting uppercase normalization.
 */
function request_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

/**
 * Determine normalized request path without query string or trailing slash.
 */
function request_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = (string) parse_url($uri, PHP_URL_PATH);
    $path = '/' . ltrim($path, '/');

    if ($path !== '/') {
        $path = rtrim($path, '/');
    }

    return $path === '' ? '/' : $path;
}

/**
 * Detect whether the current request targets the JSON API.
 */
function is_api_request(): bool
{
    $path = request_path();
    return $path === '/api' || str_starts_with($path, '/api/');
}

/**
 * Helper to fetch a single integer/string value safely for owner-scoped SQL WHERE clauses.
 *
 * @param array{user_id:?int,session_key:?string} $scope
 * @return array{sql:string,params:array<int,int|string>}
 */
function scope_where_clause(array $scope, string $alias = ''): array
{
    $prefix = $alias !== '' ? $alias . '.' : '';

    if ($scope['user_id'] !== null) {
        return [
            'sql' => $prefix . 'user_id = ?',
            'params' => [(int) $scope['user_id']],
        ];
    }

    return [
        'sql' => $prefix . 'user_id IS NULL AND ' . $prefix . 'session_key = ?',
        'params' => [(string) ($scope['session_key'] ?? '')],
    ];
}
