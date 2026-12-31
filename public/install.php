<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

$projectRoot = dirname(__DIR__);
$envFile = $projectRoot . DIRECTORY_SEPARATOR . '.env';
$configDir = $projectRoot . DIRECTORY_SEPARATOR . 'config';
$lockFile = $configDir . DIRECTORY_SEPARATOR . 'installed.lock';

require_once $configDir . '/app.php';
require_once $projectRoot . '/database/migrate.php';
require_once $projectRoot . '/templates/partials/icons.php';

send_security_headers(false);
if (!headers_sent()) {
    header('Cache-Control: no-store, private');
}

/**
 * Check if .env exists, DB connects, and core tables are already present.
 */
function rd_installer_already_installed(string $envPath): bool
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return false;
    }

    try {
        $pdo = db();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $tableSet = array_map('strtolower', array_map('strval', $tables));
        foreach (['app_settings', 'fx_rates_cache', 'invoice_ledger'] as $requiredTable) {
            if (!in_array($requiredTable, $tableSet, true)) {
                return false;
            }
        }
        return true;
    } catch (Throwable) {
        return false;
    }
}

/**
 * Strip CR, LF, and NUL bytes to neutralize .env / header injection.
 */
function rd_strip_ctl(string $value): string
{
    return str_replace(["\r", "\n", "\0"], '', $value);
}

/**
 * Format a value safely for .env double-quoted storage (round-trips via config/env.php).
 */
function rd_format_env_value(string $value): string
{
    $clean = rd_strip_ctl($value);
    $escaped = str_replace(['\\', '"', "\t"], ['\\\\', '\\"', '\\t'], $clean);
    return '"' . $escaped . '"';
}

/**
 * Build a safe default app origin from the current request without trusting arbitrary host strings.
 */
function rd_detect_app_url(): string
{
    $scheme = is_https_request() ? 'https' : 'http';
    $rawHost = (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000');
    $safeHost = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $rawHost);
    if (!is_string($safeHost) || $safeHost === '') {
        $safeHost = '127.0.0.1:8000';
    }
    return $scheme . '://' . $safeHost;
}

/**
 * Return a safe human-readable PDO error message with zero credential leakage.
 */
function rd_safe_db_error(PDOException $e): string
{
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    return match ($driverCode) {
        1044, 1045 => 'Access denied. Verify the database username and password.',
        1049 => 'Database not found. Create the database first or double-check its name.',
        2002, 2003, 2005 => 'Could not reach the database server. Verify the host and port.',
        2006 => 'Database server closed the connection unexpectedly.',
        default => 'Database connection failed. Confirm credentials and server availability.',
    };
}

/**
 * Atomic file write using temp file in target directory + rename().
 */
function rd_atomic_write_file(string $targetPath, string $contents, int $mode): bool
{
    $dir = dirname($targetPath);
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }

    try {
        $suffix = bin2hex(random_bytes(8));
    } catch (Throwable) {
        $suffix = uniqid('', true);
    }

    $tmpPath = $targetPath . '.tmp.' . $suffix;
    $bytes = @file_put_contents($tmpPath, $contents, LOCK_EX);
    if ($bytes === false || $bytes !== strlen($contents)) {
        if (is_file($tmpPath)) {
            @unlink($tmpPath);
        }
        return false;
    }

    @chmod($tmpPath, $mode);

    if (!@rename($tmpPath, $targetPath)) {
        @unlink($tmpPath);
        return false;
    }

    @chmod($targetPath, $mode);
    return true;
}

/**
 * Render the standalone, strictly CSP-compliant installer document.
 */
function rd_render_installer_page(string $title, string $bodyHtml): never
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <header class="site-header">
        <div class="site-header-inner">
            <a class="brand-link" href="/" aria-label="RateDrift home">
                <img class="brand-logo" src="/assets/img/logo.svg" alt="RateDrift" width="132" height="42">
            </a>
            <span class="badge badge-neutral caption-3">Setup Installer</span>
        </div>
    </header>

    <main id="main-content" class="page-shell">
        <div class="container">
            <?= $bodyHtml ?>
        </div>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-bottom caption-5">
                <span>RateDrift 1-Click Deployment Installer</span>
                <span>Zero third-party API keys required</span>
            </div>
        </div>
    </footer>
</body>
</html><?php
    exit;
}

// Guard 1: Permanently locked once config/installed.lock exists.
if (is_file($lockFile)) {
    if (!headers_sent()) {
        http_response_code(403);
    }

    ob_start();
    ?>
    <section class="card status-page-wrap">
        <span class="badge badge-danger caption-3">HTTP 403 &middot; Locked</span>
        <h1 class="heading-4">Installer permanently disabled</h1>
        <p class="body-3 text-muted">
            RateDrift is already configured and locked via <span class="mono-num">config/installed.lock</span>. To protect your environment, the web installer can no longer be executed.
        </p>
        <div class="row-wrap">
            <a class="btn btn-primary button-md" href="/">Open RateDrift</a>
            <a class="btn btn-secondary button-md" href="/health.php">Check health</a>
        </div>
    </section>
    <?php
    rd_render_installer_page('Installer Locked | RateDrift', (string) ob_get_clean());
}

// Guard 2: Never expose installer when .env exists, DB is reachable, and core tables are migrated.
if (rd_installer_already_installed($envFile)) {
    if (!headers_sent()) {
        header('Location: /', true, 302);
    }
    exit;
}

bootstrap_session();
$csrf = csrf_token();

// Environment requirement checks.
$requiredExtensions = [
    'pdo_mysql' => 'MySQL / MariaDB PDO driver',
    'curl' => 'Outbound HTTPS client for official FX & VAT feeds',
    'json' => 'JSON encoding and API parsing',
    'mbstring' => 'Multibyte UTF-8 text handling',
    'openssl' => 'TLS verification & cryptographic primitives',
    'simplexml' => 'European Central Bank XML feed parsing',
    'libxml' => 'XML parser foundation',
];

$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
$extensionChecks = [];
$allExtensionsOk = true;
foreach ($requiredExtensions as $ext => $purpose) {
    $loaded = extension_loaded($ext);
    if (!$loaded) {
        $allExtensionsOk = false;
    }
    $extensionChecks[] = [
        'name' => $ext,
        'purpose' => $purpose,
        'ok' => $loaded,
    ];
}

$envWritable = is_file($envFile) ? is_writable($envFile) : is_writable($projectRoot);
$configWritable = is_dir($configDir) && is_writable($configDir);
$requirementsMet = $phpOk && $allExtensionsOk && $envWritable && $configWritable;

$allowedCharsets = ['utf8mb4', 'utf8'];
$allowedHomeCurrencies = ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'CHF', 'JPY', 'SGD', 'NZD', 'SEK', 'NOK', 'DKK', 'CZK', 'PLN'];

$currentDb = db_config();
$form = [
    'app_name' => rd_strip_ctl((string) env_get('APP_NAME', 'RateDrift')),
    'app_url' => rd_strip_ctl((string) env_get('APP_URL', rd_detect_app_url())),
    'default_home_currency' => 'USD',
    'db_host' => rd_strip_ctl($currentDb['host']),
    'db_port' => (string) $currentDb['port'],
    'db_name' => rd_strip_ctl($currentDb['name']),
    'db_user' => rd_strip_ctl($currentDb['user'] !== 'root' || !is_file($envFile) ? $currentDb['user'] : ''),
    'db_charset' => in_array($currentDb['charset'], $allowedCharsets, true) ? $currentDb['charset'] : 'utf8mb4',
];

$errors = [];
$installedResult = null;
$httpStatus = 200;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!csrf_verify()) {
        $httpStatus = 403;
        $errors[] = 'Invalid or expired security token. Refresh this page and submit again.';
    } elseif (!$requirementsMet) {
        $httpStatus = 422;
        $errors[] = 'Resolve the failing environment checks below before running installation.';
    } else {
        $rawAppName = (string) ($_POST['app_name'] ?? 'RateDrift');
        $rawAppUrl = (string) ($_POST['app_url'] ?? rd_detect_app_url());
        $rawHomeCurr = (string) ($_POST['default_home_currency'] ?? 'USD');
        $rawDbHost = (string) ($_POST['db_host'] ?? '');
        $rawDbPort = (string) ($_POST['db_port'] ?? '3306');
        $rawDbName = (string) ($_POST['db_name'] ?? '');
        $rawDbUser = (string) ($_POST['db_user'] ?? '');
        $rawDbPass = (string) ($_POST['db_pass'] ?? '');
        $rawDbCharset = (string) ($_POST['db_charset'] ?? 'utf8mb4');

        // Reject control characters / newline injection attempts in non-password fields.
        $controlCheckFields = [
            'Application name' => $rawAppName,
            'Application URL' => $rawAppUrl,
            'Database host' => $rawDbHost,
            'Database port' => $rawDbPort,
            'Database name' => $rawDbName,
            'Database username' => $rawDbUser,
            'Database charset' => $rawDbCharset,
        ];
        foreach ($controlCheckFields as $label => $rawVal) {
            if (preg_match('/[\r\n\0]/', $rawVal) === 1) {
                $errors[] = $label . ' cannot contain line breaks or control characters.';
            }
        }

        $form['app_name'] = trim(rd_strip_ctl($rawAppName));
        $form['app_url'] = rtrim(trim(rd_strip_ctl($rawAppUrl)), '/');
        $form['default_home_currency'] = strtoupper(trim(rd_strip_ctl($rawHomeCurr)));
        $form['db_host'] = trim(rd_strip_ctl($rawDbHost));
        $form['db_port'] = trim(rd_strip_ctl($rawDbPort));
        $form['db_name'] = trim(rd_strip_ctl($rawDbName));
        $form['db_user'] = trim(rd_strip_ctl($rawDbUser));
        $form['db_charset'] = trim(rd_strip_ctl($rawDbCharset));
        $dbPass = rd_strip_ctl($rawDbPass);

        if ($form['app_name'] === '' || mb_strlen($form['app_name']) > 80) {
            $errors[] = 'Application name must be between 1 and 80 characters.';
        }

        $urlParts = parse_url($form['app_url']);
        $urlScheme = strtolower((string) ($urlParts['scheme'] ?? ''));
        if (
            !filter_var($form['app_url'], FILTER_VALIDATE_URL)
            || !in_array($urlScheme, ['http', 'https'], true)
        ) {
            $errors[] = 'Application URL must be a valid http:// or https:// URL.';
        }

        if (!in_array($form['default_home_currency'], $allowedHomeCurrencies, true)) {
            $form['default_home_currency'] = 'USD';
        }

        if ($form['db_host'] === '' || strlen($form['db_host']) > 253 || preg_match('/\s/', $form['db_host']) === 1) {
            $errors[] = 'Enter a valid database hostname or IP address.';
        }

        $dbPortInt = filter_var($form['db_port'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        if ($dbPortInt === false) {
            $errors[] = 'Database port must be a number between 1 and 65535.';
        }

        if ($form['db_name'] === '' || strlen($form['db_name']) > 64 || preg_match('/^[A-Za-z0-9_$-]+$/', $form['db_name']) !== 1) {
            $errors[] = 'Database name may contain only letters, numbers, underscores, hyphens, or $.';
        }

        if ($form['db_user'] === '' || strlen($form['db_user']) > 128) {
            $errors[] = 'Database username is required (max 128 characters).';
        }

        if (strlen($rawDbPass) > 256 || preg_match('/[\r\n\0]/', $rawDbPass) === 1) {
            $errors[] = 'Database password contains invalid characters or exceeds 256 characters.';
        }

        if (!in_array($form['db_charset'], $allowedCharsets, true)) {
            $form['db_charset'] = 'utf8mb4';
        }

        if ($errors === []) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $form['db_host'],
                (int) $dbPortInt,
                $form['db_name'],
                $form['db_charset']
            );

            try {
                $pdo = new PDO($dsn, $form['db_user'], $dbPass, db_pdo_options($form['db_charset']));
                $migration = run_migrations($pdo, $projectRoot . '/database/schema.sql');

                $stmt = $pdo->prepare(
                    'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (:k, :v)
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)'
                );
                $stmt->execute([
                    ':k' => 'default_home_currency',
                    ':v' => $form['default_home_currency'],
                ]);

                $appKey = bin2hex(random_bytes(32));
                $envLines = [
                    '# RateDrift Production Environment (generated by install.php)',
                    'APP_NAME=' . rd_format_env_value($form['app_name']),
                    'APP_ENV=production',
                    'APP_DEBUG=false',
                    'APP_URL=' . rd_format_env_value($form['app_url']),
                    'APP_KEY=' . $appKey,
                    'SESSION_NAME=ratedrift_sid',
                    '',
                    '# Database Connection (MySQL 8.0+ / MariaDB 10.4+)',
                    'DB_HOST=' . rd_format_env_value($form['db_host']),
                    'DB_PORT=' . (int) $dbPortInt,
                    'DB_NAME=' . rd_format_env_value($form['db_name']),
                    'DB_USER=' . rd_format_env_value($form['db_user']),
                    'DB_PASS=' . rd_format_env_value($dbPass),
                    'DB_CHARSET=' . $form['db_charset'],
                    '',
                    '# Workspace Default Currency (NO_KEY_REQUIRED for all FX & VAT data APIs)',
                    'DEFAULT_HOME_CURRENCY=' . $form['default_home_currency'],
                    '',
                ];

                $envContent = implode("\n", $envLines);
                if (!rd_atomic_write_file($envFile, $envContent, 0600)) {
                    $errors[] = 'Database migrated, but writing .env failed. Verify project root write permissions.';
                } else {
                    $lockPayload = json_encode([
                        'app' => $form['app_name'],
                        'installed_at' => gmdate('c'),
                        'schema_version' => '1.0.0',
                        'tables' => $migration['table_count'],
                    ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";

                    if (!rd_atomic_write_file($lockFile, $lockPayload, 0640)) {
                        $errors[] = '.env saved and tables migrated, but writing config/installed.lock failed. Create config/installed.lock manually to lock this installer.';
                    } else {
                        if (session_status() === PHP_SESSION_ACTIVE) {
                            @session_regenerate_id(true);
                        }
                        $installedResult = [
                            'app_name' => $form['app_name'],
                            'app_url' => $form['app_url'],
                            'database' => $migration['database'],
                            'table_count' => $migration['table_count'],
                            'statements_executed' => $migration['statements_executed'],
                            'home_currency' => $form['default_home_currency'],
                        ];
                    }
                }
            } catch (PDOException $e) {
                error_log('[RateDrift Installer] PDOException code=' . (string) ($e->errorInfo[1] ?? 'unknown'));
                $errors[] = rd_safe_db_error($e);
            } catch (Throwable $e) {
                error_log('[RateDrift Installer] Setup failure: ' . get_class($e));
                $errors[] = 'Installation could not be completed. Confirm database permissions and schema availability.';
            }
        }

        if ($installedResult === null && $httpStatus === 200) {
            $httpStatus = 422;
        }
    }
}

if ($httpStatus !== 200 && !headers_sent()) {
    http_response_code($httpStatus);
}

ob_start();

if ($installedResult !== null): ?>
    <div class="legal-wrap">
        <section class="card stack-md">
            <span class="badge badge-official caption-3">Installation complete</span>
            <h1 class="heading-4"><?= e($installedResult['app_name']) ?> is ready</h1>
            <p class="body-3 text-muted">
                Your database schema has been created, a 256-bit random <span class="mono-num">APP_KEY</span> has been written to <span class="mono-num">.env</span>, and <span class="mono-num">public/install.php</span> is now permanently locked via <span class="mono-num">config/installed.lock</span>.
            </p>

            <div class="receipt-dl">
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Database</span>
                    <span class="body-4 mono-num"><?= e($installedResult['database']) ?></span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Tables initialized</span>
                    <span class="body-4 mono-num"><?= (int) $installedResult['table_count'] ?> tables</span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Default home currency</span>
                    <span class="body-4 mono-num"><?= e($installedResult['home_currency']) ?></span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Application secret key</span>
                    <span class="body-4">Generated (256-bit CSPRNG)</span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Installer protection</span>
                    <span class="badge badge-official caption-3">Locked (HTTP 403)</span>
                </div>
            </div>

            <div class="banner banner-success" role="status">
                <?= rd_icon('check-circle', 18) ?>
                <p class="body-6">No external API keys are required. RateDrift connects directly to official ECB, Frankfurter, VATComply, CNB, and EC VIES public endpoints.</p>
            </div>

            <div class="row-wrap">
                <a class="btn btn-primary button-md" href="/">Open RateDrift</a>
                <a class="btn btn-secondary button-md" href="/health.php">Verify health JSON</a>
            </div>
        </section>
    </div>
<?php else: ?>
    <div class="legal-wrap">
        <div class="stack-sm">
            <span class="badge badge-official caption-3">1-Click Web Installer</span>
            <h1 class="heading-4">Configure RateDrift</h1>
            <p class="body-3 text-muted">
                Verify server requirements and connect your MySQL 8.0+ or MariaDB 10.4+ database. Tables are created automatically and no third-party API keys are required.
            </p>
        </div>

        <section class="card stack-md">
            <div class="row-between">
                <h2 class="title-2">Environment readiness</h2>
                <?php if ($requirementsMet): ?>
                    <span class="badge badge-official caption-3">All checks passed</span>
                <?php else: ?>
                    <span class="badge badge-danger caption-3">Action required</span>
                <?php endif; ?>
            </div>

            <div class="receipt-dl">
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">PHP version (8.0+ required)</span>
                    <span class="badge <?= $phpOk ? 'badge-official' : 'badge-danger' ?> caption-3 mono-num"><?= e(PHP_VERSION) ?></span>
                </div>
                <?php foreach ($extensionChecks as $check): ?>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">
                            <span class="mono-num"><?= e($check['name']) ?></span> &middot; <?= e($check['purpose']) ?>
                        </span>
                        <span class="badge <?= $check['ok'] ? 'badge-official' : 'badge-danger' ?> caption-3">
                            <?= $check['ok'] ? 'Ready' : 'Missing' ?>
                        </span>
                    </div>
                <?php endforeach; ?>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Project root writable (<span class="mono-num">.env</span>)</span>
                    <span class="badge <?= $envWritable ? 'badge-official' : 'badge-danger' ?> caption-3">
                        <?= $envWritable ? 'Writable' : 'Read-only' ?>
                    </span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Lock directory writable (<span class="mono-num">config/</span>)</span>
                    <span class="badge <?= $configWritable ? 'badge-official' : 'badge-danger' ?> caption-3">
                        <?= $configWritable ? 'Writable' : 'Read-only' ?>
                    </span>
                </div>
            </div>
        </section>

        <?php if ($errors !== []): ?>
            <div class="banner banner-danger" role="alert">
                <?= rd_icon('x-circle', 18) ?>
                <div class="stack-sm">
                    <?php foreach ($errors as $error): ?>
                        <p class="body-6"><?= e($error) ?></p>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <section class="card stack-md">
            <h2 class="title-2">Application &amp; database configuration</h2>

            <form method="post" action="/install.php" class="stack-lg" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

                <div class="form-grid form-grid-2">
                    <div class="field">
                        <label class="field-label title-4" for="app_name">Application name</label>
                        <input class="control" id="app_name" name="app_name" type="text" maxlength="80" required value="<?= e($form['app_name']) ?>">
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="default_home_currency">Default home currency</label>
                        <select class="control control-mono" id="default_home_currency" name="default_home_currency">
                            <?php foreach ($allowedHomeCurrencies as $code): ?>
                                <option value="<?= e($code) ?>"<?= $form['default_home_currency'] === $code ? ' selected' : '' ?>><?= e($code) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field field-full">
                        <label class="field-label title-4" for="app_url">Application URL</label>
                        <input class="control control-mono" id="app_url" name="app_url" type="url" required placeholder="https://ratedrift.example.com" value="<?= e($form['app_url']) ?>">
                    </div>
                </div>

                <div class="form-grid form-grid-2">
                    <div class="field">
                        <label class="field-label title-4" for="db_host">Database host</label>
                        <input class="control control-mono" id="db_host" name="db_host" type="text" maxlength="253" required placeholder="127.0.0.1" value="<?= e($form['db_host']) ?>">
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="db_port">Database port</label>
                        <input class="control control-mono" id="db_port" name="db_port" type="number" min="1" max="65535" required value="<?= e($form['db_port']) ?>">
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="db_name">Database name</label>
                        <input class="control control-mono" id="db_name" name="db_name" type="text" maxlength="64" required placeholder="ratedrift" value="<?= e($form['db_name']) ?>">
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="db_charset">Charset</label>
                        <select class="control control-mono" id="db_charset" name="db_charset">
                            <option value="utf8mb4"<?= $form['db_charset'] === 'utf8mb4' ? ' selected' : '' ?>>utf8mb4 (recommended)</option>
                            <option value="utf8"<?= $form['db_charset'] === 'utf8' ? ' selected' : '' ?>>utf8</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="db_user">Database username</label>
                        <input class="control control-mono" id="db_user" name="db_user" type="text" maxlength="128" required value="<?= e($form['db_user']) ?>">
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="db_pass">
                            <span>Database password</span>
                            <span class="caption-5 text-subtle">Optional if blank</span>
                        </label>
                        <input class="control control-mono" id="db_pass" name="db_pass" type="password" maxlength="256" autocomplete="new-password" value="">
                    </div>
                </div>

                <div class="banner banner-brass" role="note">
                    <?= rd_icon('lock', 18) ?>
                    <p class="body-6">On submit, RateDrift tests the database connection, runs <span class="mono-num">database/schema.sql</span>, writes <span class="mono-num">.env</span> with a random 64-hex <span class="mono-num">APP_KEY</span>, and permanently locks this installer.</p>
                </div>

                <button type="submit" class="btn btn-primary button-md btn-block"<?= !$requirementsMet ? ' disabled' : '' ?>>
                    <?= rd_icon('database', 18) ?>
                    <span>Install RateDrift &amp; lock setup</span>
                </button>
            </form>
        </section>
    </div>
<?php endif;

rd_render_installer_page('1-Click Installer | RateDrift', (string) ob_get_clean());
