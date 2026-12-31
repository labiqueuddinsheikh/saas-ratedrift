<?php

declare(strict_types=1);

/**
 * Windows-compatible PHP built-in CLI server router for RateDrift.
 * Streams static assets in 8 KB chunks with strict path traversal protection.
 *
 * Usage:
 *   C:\xampp\php\php.exe -S 127.0.0.1:8000 router.php
 */

$projectRoot = __DIR__;
$publicDir = realpath($projectRoot . DIRECTORY_SEPARATOR . 'public');

if ($publicDir === false) {
    http_response_code(500);
    echo 'Public web root missing.';
    exit(1);
}

$assetsDir = realpath($publicDir . DIRECTORY_SEPARATOR . 'assets');

$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$requestPath = (string) parse_url($requestUri, PHP_URL_PATH);
$decodedPath = rawurldecode($requestPath);
$doubleDecodedPath = rawurldecode($decodedPath);

// Block null bytes, backslashes (raw or encoded), dot-segments, and hidden/dot files.
if (
    str_contains($requestPath, "\0")
    || str_contains($decodedPath, "\0")
    || str_contains($doubleDecodedPath, "\0")
    || str_contains($requestPath, '\\')
    || str_contains($decodedPath, '\\')
    || str_contains($doubleDecodedPath, '\\')
    || stripos($requestPath, '%5c') !== false
    || stripos($decodedPath, '%5c') !== false
    || preg_match('#(^|/)\.#', $decodedPath) === 1
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Forbidden';
    exit;
}

// Forward dedicated standalone scripts (/install.php, /health.php) when they exist.
$standaloneScripts = ['/install.php', '/health.php'];
if (in_array($decodedPath, $standaloneScripts, true)) {
    $scriptPath = realpath($publicDir . str_replace('/', DIRECTORY_SEPARATOR, $decodedPath));
    if ($scriptPath !== false && str_starts_with($scriptPath, $publicDir . DIRECTORY_SEPARATOR) && is_file($scriptPath)) {
        require $scriptPath;
        exit;
    }
}

$rootStaticFiles = ['/favicon.ico', '/robots.txt', '/sitemap.xml'];
$isAssetPath = str_starts_with($decodedPath, '/assets/');
$isRootStatic = in_array($decodedPath, $rootStaticFiles, true);

if ($isAssetPath || $isRootStatic) {
    $blockedExtensions = ['php', 'phtml', 'phar', 'env', 'sql', 'log', 'lock', 'ini', 'sh', 'bat', 'cmd', 'htaccess'];
    $requestedExt = strtolower(pathinfo($decodedPath, PATHINFO_EXTENSION));
    if (in_array($requestedExt, $blockedExtensions, true)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo 'Forbidden';
        exit;
    }

    $mimeMap = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'mjs' => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'ttf' => 'font/ttf',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'txt' => 'text/plain; charset=utf-8',
        'xml' => 'application/xml; charset=utf-8',
    ];

    $baseDir = $isAssetPath ? $assetsDir : $publicDir;
    if ($baseDir === false) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Asset not found';
        exit;
    }

    $candidate = realpath($publicDir . str_replace('/', DIRECTORY_SEPARATOR, $decodedPath));
    if ($candidate !== false && str_starts_with($candidate, $baseDir . DIRECTORY_SEPARATOR) && is_file($candidate)) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        if (in_array($ext, $blockedExtensions, true)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo 'Forbidden';
            exit;
        }

        // Strict MIME allowlist — never serve arbitrary unknown file types as octet-stream.
        if (!isset($mimeMap[$ext])) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo 'Asset not found';
            exit;
        }

        $contentType = $mimeMap[$ext];
        $size = (int) filesize($candidate);
        $mtime = (int) filemtime($candidate);

        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . $size);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('Cache-Control: public, max-age=3600');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
            exit;
        }

        // Stream cleanly in 8 KB chunks to avoid buffering bugs on Windows PHP CLI server.
        $handle = fopen($candidate, 'rb');
        if ($handle !== false) {
            while (!feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false) {
                    break;
                }
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            }
            fclose($handle);
        }
        exit;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Asset not found';
    exit;
}

// Route everything else through public/index.php.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $publicDir . DIRECTORY_SEPARATOR . 'index.php';
require $publicDir . DIRECTORY_SEPARATOR . 'index.php';
