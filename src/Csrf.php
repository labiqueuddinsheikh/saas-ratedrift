<?php

declare(strict_types=1);

/**
 * CSRF token generation and constant-time verification.
 */
function csrf_token(): string
{
    if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
        bootstrap_session();
    }

    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token']) || strlen($_SESSION['_csrf_token']) !== 64) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

/**
 * Extract candidate CSRF token from header or request payload.
 *
 * @param array<string, mixed>|null $body
 */
function csrf_extract_token(?string $explicitToken = null, ?array $body = null): ?string
{
    if ($explicitToken !== null && $explicitToken !== '') {
        return $explicitToken;
    }

    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (is_string($headerToken) && $headerToken !== '') {
        return trim($headerToken);
    }

    if (is_array($body) && isset($body['_csrf']) && is_string($body['_csrf']) && $body['_csrf'] !== '') {
        return trim($body['_csrf']);
    }

    if (isset($_POST['_csrf']) && is_string($_POST['_csrf']) && $_POST['_csrf'] !== '') {
        return trim($_POST['_csrf']);
    }

    return null;
}

/**
 * Verify a CSRF token in constant time using hash_equals().
 *
 * @param array<string, mixed>|null $body
 */
function csrf_verify(?string $token = null, ?array $body = null): bool
{
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($sessionToken) || strlen($sessionToken) !== 64) {
        return false;
    }

    $candidate = csrf_extract_token($token, $body);
    if ($candidate === null || $candidate === '') {
        return false;
    }

    return hash_equals($sessionToken, $candidate);
}

/**
 * Enforce CSRF validation on state-changing requests, returning HTTP 403 JSON on failure.
 *
 * @param array<string, mixed>|null $body
 */
function csrf_require(?array $body = null): void
{
    if (!csrf_verify(null, $body)) {
        json_response([
            'ok' => false,
            'error' => 'Invalid or missing CSRF security token. Please refresh the page and try again.',
            'code' => 'csrf_invalid',
        ], 403);
    }
}
