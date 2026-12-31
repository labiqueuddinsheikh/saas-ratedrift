<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/database.php';

load_env(dirname(__DIR__) . '/.env');

date_default_timezone_set('UTC');

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

$appName = (string) env_get('APP_NAME', 'RateDrift');
if ($appName === '') {
    $appName = 'RateDrift';
}

$timestamp = gmdate('c');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    $check = db_health_check();
    $isOk = !empty($check['ok']);
} catch (Throwable) {
    $check = ['ok' => false, 'table_count' => 0];
    $isOk = false;
}

if ($isOk) {
    $status = 200;
    $payload = [
        'status' => 'ok',
        'app' => $appName,
        'php' => PHP_VERSION,
        'database' => 'connected',
        'tables' => (int) ($check['table_count'] ?? 0),
        'timestamp' => $timestamp,
    ];
} else {
    $status = 503;
    $payload = [
        'status' => 'error',
        'app' => $appName,
        'php' => PHP_VERSION,
        'database' => 'unavailable',
        'timestamp' => $timestamp,
    ];
}

if (!headers_sent()) {
    http_response_code($status);
}

if ($method === 'HEAD') {
    exit;
}

echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
