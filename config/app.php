<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/database.php';

load_env(dirname(__DIR__) . '/.env');

date_default_timezone_set('UTC');

// Harden PHP error handling: log errors, never leak stack traces or credentials.
$isDebug = env_bool('APP_DEBUG', false);
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// Load core helper and service classes (zero Composer required).
$srcDir = dirname(__DIR__) . '/src';
foreach ([
    'Helpers.php',
    'Csrf.php',
    'RateLimiter.php',
    'HttpClient.php',
    'FxRateService.php',
    'VatCheckService.php',
    'AuditCalculator.php',
    'AuditService.php',
    'AuthService.php',
    'LedgerService.php',
    'AlertService.php',
    'Router.php',
] as $serviceFile) {
    $servicePath = $srcDir . '/' . $serviceFile;
    if (is_file($servicePath)) {
        require_once $servicePath;
    }
}

/**
 * Determine whether the current request arrived over HTTPS.
 */
function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }

    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($forwardedProto === 'https') {
        return true;
    }

    return false;
}

/**
 * Emit hardened HTTP security headers.
 */
function send_security_headers(bool $isApi = false): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    if (is_https_request()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    if ($isApi) {
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        header('Cache-Control: no-store, private');
    } else {
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' data:",
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
        header('Content-Security-Policy: ' . $csp);
    }
}

/**
 * Initialize a hardened PHP session for web/API requests.
 */
function bootstrap_session(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = is_https_request();
    $sessionName = (string) env_get('SESSION_NAME', 'ratedrift_sid');
    if (preg_match('/^[A-Za-z0-9_]{3,40}$/', $sessionName) !== 1) {
        $sessionName = 'ratedrift_sid';
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');

    session_name($sessionName);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Ensure every anonymous guest has a persistent, isolated random session scope key.
    if (empty($_SESSION['user_id']) && empty($_SESSION['rd_guest_key'])) {
        $_SESSION['rd_guest_key'] = bin2hex(random_bytes(32));
    }
}

/**
 * Return strict owner scoping parameters for DB queries.
 * Logged-in users are scoped strictly to user_id; anonymous guests strictly to session_key.
 *
 * @return array{user_id:?int,session_key:?string}
 */
function owner_scope(): array
{
    if (!empty($_SESSION['user_id'])) {
        return [
            'user_id' => (int) $_SESSION['user_id'],
            'session_key' => null,
        ];
    }

    if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
        bootstrap_session();
    }

    if (empty($_SESSION['rd_guest_key']) || !is_string($_SESSION['rd_guest_key']) || strlen($_SESSION['rd_guest_key']) !== 64) {
        $_SESSION['rd_guest_key'] = bin2hex(random_bytes(32));
    }

    return [
        'user_id' => null,
        'session_key' => (string) $_SESSION['rd_guest_key'],
    ];
}

/**
 * Return the application config array.
 *
 * @return array<string, mixed>
 */
function app_config(): array
{
    return [
        'name' => (string) env_get('APP_NAME', 'RateDrift'),
        'env' => (string) env_get('APP_ENV', 'production'),
        'debug' => env_bool('APP_DEBUG', false),
        'url' => rtrim((string) env_get('APP_URL', 'http://127.0.0.1:8000'), '/'),
        'version' => '1.0.0',
        'checkvat_hourly_cap' => 18,
    ];
}

/**
 * Global exception handler preventing credential/stack leaks.
 */
function register_error_handlers(): void
{
    set_exception_handler(static function (Throwable $e): void {
        error_log(sprintf(
            '[RateDrift] Uncaught %s: %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }

        $isApi = function_exists('is_api_request') ? is_api_request() : str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/');
        $message = env_bool('APP_DEBUG', false) ? $e->getMessage() : 'An unexpected server error occurred.';

        if (!headers_sent()) {
            http_response_code(500);
            send_security_headers($isApi);
        }

        if ($isApi) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok' => false,
                'error' => $message,
                'code' => 'server_error',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $template = dirname(__DIR__) . '/templates/pages/500.php';
        if (is_file($template)) {
            $errorMessage = $message;
            require $template;
            exit;
        }

        echo '<h1>500 Server Error</h1><p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        exit;
    });
}
