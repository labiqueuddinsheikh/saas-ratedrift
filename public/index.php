<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

register_error_handlers();
bootstrap_session();

$path = request_path();
$method = request_method();
$isApi = is_api_request();

send_security_headers($isApi);

$fx = new FxRateService();
$vat = new VatCheckService();
$audits = new AuditService();
$auth = new AuthService();
$ledger = new LedgerService(null, $fx, $audits);
$alerts = new AlertService(null, $fx);
$limiter = new RateLimiter();
$router = new Router();

/**
 * Helper to execute an FX slippage calculation from validated request payload.
 *
 * @param array<string, mixed> $body
 * @return array{ok:bool,status?:int,error?:string,result?:array<string,mixed>,calc?:array<string,mixed>,issue_meta?:array<string,mixed>,paid_meta?:array<string,mixed>,label?:?string}
 */
$runAuditCalc = static function (array $body) use ($fx, $auth): array {
    $prefs = $auth->preferences();
    $preferredSource = $prefs['preferred_source'];

    $amount = isset($body['invoice_amount']) ? (float) $body['invoice_amount'] : 0.0;
    $invCurrency = normalize_currency((string) ($body['invoice_currency'] ?? ''));
    $homeCurrency = normalize_currency((string) ($body['home_currency'] ?? $prefs['home_currency']));
    $issueDate = trim((string) ($body['issue_date'] ?? ''));
    $isOpen = !empty($body['is_open']);
    $paidDate = $isOpen ? gmdate('Y-m-d') : trim((string) ($body['paid_date'] ?? gmdate('Y-m-d')));
    $actualRaw = $body['actual_received_home'] ?? null;
    $actualReceived = (!$isOpen && $actualRaw !== null && $actualRaw !== '') ? (float) $actualRaw : null;
    $labelRaw = trim((string) ($body['reference_label'] ?? ''));
    $label = $labelRaw !== '' ? mb_substr($labelRaw, 0, 160) : null;

    if ($amount <= 0 || !is_finite($amount)) {
        return ['ok' => false, 'status' => 422, 'error' => 'Invoice amount must be greater than zero.'];
    }
    if ($invCurrency === null || $homeCurrency === null) {
        return ['ok' => false, 'status' => 422, 'error' => 'Select valid 3-letter ISO currency codes.'];
    }
    if (!valid_date($issueDate) || is_future_date($issueDate)) {
        return ['ok' => false, 'status' => 422, 'error' => 'Issue date must be a valid YYYY-MM-DD date not in the future.'];
    }
    if (!valid_date($paidDate) || is_future_date($paidDate)) {
        return ['ok' => false, 'status' => 422, 'error' => 'Payment date must be a valid YYYY-MM-DD date not in the future.'];
    }
    if ($paidDate < $issueDate) {
        return ['ok' => false, 'status' => 422, 'error' => 'Payment date cannot be earlier than the invoice issue date.'];
    }
    if ($actualReceived !== null && ($actualReceived < 0 || !is_finite($actualReceived))) {
        return ['ok' => false, 'status' => 422, 'error' => 'Actual received amount must be zero or positive.'];
    }

    $issueMeta = $fx->getRate($invCurrency, $homeCurrency, $issueDate, $preferredSource);
    if (!$issueMeta['ok'] || $issueMeta['rate'] === null) {
        return ['ok' => false, 'status' => 502, 'error' => $issueMeta['error'] ?? 'Could not retrieve issue-date exchange rate.'];
    }

    $paidMeta = $fx->getRate($invCurrency, $homeCurrency, $isOpen ? null : $paidDate, $preferredSource);
    if (!$paidMeta['ok'] || $paidMeta['rate'] === null) {
        return ['ok' => false, 'status' => 502, 'error' => $paidMeta['error'] ?? 'Could not retrieve payment-date exchange rate.'];
    }

    $calc = AuditCalculator::calculate(
        $amount,
        $invCurrency,
        $homeCurrency,
        $issueDate,
        $paidDate,
        (float) $issueMeta['rate'],
        (float) $paidMeta['rate'],
        $actualReceived,
        $isOpen
    );

    $result = array_merge($calc, [
        'reference_label' => $label,
        'issue_rate_source' => $issueMeta['source'],
        'issue_rate_source_label' => $issueMeta['source_label'],
        'issue_rate_source_badge' => $issueMeta['source_badge'],
        'issue_effective_date' => $issueMeta['effective_date'],
        'issue_is_immutable' => $issueMeta['is_immutable'],
        'is_weekend_issue_fallback' => $issueMeta['is_weekend_fallback'],
        'issue_stale' => $issueMeta['stale'],
        'paid_rate_source' => $paidMeta['source'],
        'paid_rate_source_label' => $paidMeta['source_label'],
        'paid_rate_source_badge' => $paidMeta['source_badge'],
        'paid_effective_date' => $paidMeta['effective_date'],
        'paid_is_immutable' => $paidMeta['is_immutable'],
        'is_weekend_paid_fallback' => $paidMeta['is_weekend_fallback'],
        'paid_stale' => $paidMeta['stale'],
        'mixed_sources' => $issueMeta['source'] !== $paidMeta['source'],
    ]);

    return [
        'ok' => true,
        'result' => $result,
        'calc' => $calc,
        'issue_meta' => $issueMeta,
        'paid_meta' => $paidMeta,
        'label' => $label,
    ];
};

/**
 * Helper to render a view inside templates/layout.php.
 *
 * @param array<string, mixed> $viewData
 */
$renderPage = static function (string $view, array $viewData = [], int $status = 200) use ($auth, $fx): void {
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }

    $templatesDir = dirname(__DIR__) . '/templates';
    $viewFile = $templatesDir . '/pages/' . $view . '.php';
    if (!is_file($viewFile)) {
        http_response_code(404);
        $viewFile = $templatesDir . '/pages/404.php';
    }

    $csrfToken = csrf_token();
    $currentUser = $auth->currentUser();
    $preferences = $auth->preferences();
    $freshness = $fx->getCacheFreshness();
    $currentPath = request_path();

    $pageTitle = (string) ($viewData['title'] ?? 'RateDrift | Date Aware FX Slippage Auditor and EU VAT Check');
    $pageDescription = (string) ($viewData['description'] ?? 'Audit invoice to payout FX drift using official central bank rates and verify EU and UK client VAT numbers.');
    $activeNav = (string) ($viewData['activeNav'] ?? '');

    extract($viewData, EXTR_SKIP);

    ob_start();
    require $viewFile;
    $content = (string) ob_get_clean();

    require $templatesDir . '/layout.php';
};

// ============================================================================
// PAGE ROUTES (GET)
// ============================================================================

$router->get('/', static function () use ($renderPage, $fx, $audits, $auth): void {
    $prefs = $auth->preferences();
    $strip = $fx->getLatestStrip('USD', ['EUR', 'GBP', 'JPY', 'CAD', 'AUD', 'CHF', 'PKR', 'INR', 'AED']);
    $recentAudits = $audits->listScoped(owner_scope(), 6);
    $currencies = $fx->getCurrencies(false);

    $renderPage('home', [
        'title' => 'RateDrift | Date Aware FX Slippage Auditor',
        'activeNav' => 'home',
        'latestStrip' => $strip,
        'recentAudits' => $recentAudits,
        'currencies' => $currencies,
        'defaultHome' => $prefs['home_currency'],
    ]);
});

$router->get('/ledger', static function () use ($renderPage, $fx, $auth): void {
    $renderPage('ledger', [
        'title' => 'Invoice Audit Ledger | RateDrift',
        'activeNav' => 'ledger',
        'currencies' => $fx->getCurrencies(false),
        'defaultHome' => $auth->preferences()['home_currency'],
    ]);
});

$router->get('/rates', static function () use ($renderPage, $fx): void {
    $renderPage('rates', [
        'title' => 'Live FX Rates and Source Health | RateDrift',
        'activeNav' => 'rates',
        'currencies' => $fx->getCurrencies(false),
    ]);
});

$router->get('/vat-check', static function () use ($renderPage, $vat): void {
    $renderPage('vat-check', [
        'title' => 'EU and UK Client VAT Pre Check | RateDrift',
        'activeNav' => 'vat',
        'vatHistory' => $vat->getHistory(owner_scope(), 25),
        'checkvatRemaining' => $vat->remainingCheckVatQuota(),
    ]);
});

$router->get('/receipt/{token}', static function (array $params) use ($renderPage, $audits): void {
    $token = strtolower(trim((string) ($params['token'] ?? '')));
    $receipt = $audits->getPublicByToken($token);

    if ($receipt === null) {
        $renderPage('404', [
            'title' => 'Receipt Not Found | RateDrift',
            'activeNav' => '',
            'notFoundMessage' => 'This FX audit receipt link is invalid or no longer public.',
        ], 404);
        return;
    }

    $renderPage('receipt', [
        'title' => 'FX Audit Receipt | RateDrift',
        'activeNav' => '',
        'receipt' => $receipt,
    ]);
});

$router->get('/auth', static function () use ($renderPage, $fx): void {
    $renderPage('auth', [
        'title' => 'Workspace Account | RateDrift',
        'activeNav' => 'auth',
        'currencies' => $fx->getCurrencies(false),
    ]);
});

$router->get('/settings', static function () use ($renderPage, $fx): void {
    $renderPage('settings', [
        'title' => 'Settings and Data Freshness | RateDrift',
        'activeNav' => 'settings',
        'currencies' => $fx->getCurrencies(false),
    ]);
});

$router->get('/privacy', static function () use ($renderPage): void {
    $renderPage('privacy', [
        'title' => 'Privacy Policy | RateDrift',
        'activeNav' => '',
    ]);
});

$router->get('/terms', static function () use ($renderPage): void {
    $renderPage('terms', [
        'title' => 'Terms of Service | RateDrift',
        'activeNav' => '',
    ]);
});

// ============================================================================
// JSON API ROUTES
// ============================================================================

$router->get('/api/bootstrap', static function () use ($auth, $fx, $audits): void {
    $freshness = $fx->getCacheFreshness();
    $eurUsd = $fx->getRate('EUR', 'USD', null, $auth->preferences()['preferred_source']);

    json_response([
        'ok' => true,
        'csrf_token' => csrf_token(),
        'user' => $auth->currentUser(),
        'preferences' => $auth->preferences(),
        'currencies' => $fx->getCurrencies(false),
        'freshness' => $freshness,
        'reference_eur_usd' => $eurUsd,
        'recent_audits' => $audits->listScoped(owner_scope(), 6),
        'server_utc' => utc_now(),
    ]);
});

$router->get('/api/currencies', static function () use ($fx): void {
    $ecbOnly = isset($_GET['ecb']) && ((string) $_GET['ecb'] === '1' || strtolower((string) $_GET['ecb']) === 'true');
    $query = (string) ($_GET['q'] ?? '');
    $list = $fx->getCurrencies($ecbOnly, $query);

    json_response([
        'ok' => true,
        'count' => count($list),
        'ecb_only' => $ecbOnly,
        'currencies' => $list,
    ]);
});

$router->get('/api/fx/latest', static function () use ($fx): void {
    $base = normalize_currency((string) ($_GET['base'] ?? 'USD')) ?? 'USD';
    $quotesParam = trim((string) ($_GET['quotes'] ?? 'EUR,GBP,JPY,CAD,AUD,CHF,PKR,INR,AED'));
    $quotes = $quotesParam !== ''
        ? array_values(array_filter(array_map('trim', explode(',', $quotesParam))))
        : ['EUR', 'GBP', 'JPY', 'CAD', 'AUD', 'CHF', 'PKR', 'INR', 'AED'];

    $strip = $fx->getLatestStrip($base, $quotes, false);
    json_response($strip, $strip['ok'] ? 200 : 503);
});

$router->get('/api/fx/rate', static function () use ($fx, $auth): void {
    $base = (string) ($_GET['base'] ?? '');
    $quote = (string) ($_GET['quote'] ?? '');
    $date = isset($_GET['date']) && trim((string) $_GET['date']) !== '' ? trim((string) $_GET['date']) : null;
    $preferred = isset($_GET['source']) && trim((string) $_GET['source']) !== ''
        ? trim((string) $_GET['source'])
        : $auth->preferences()['preferred_source'];

    $res = $fx->getRate($base, $quote, $date, $preferred, false);
    $status = 200;
    if (!$res['ok']) {
        $status = (str_contains((string) $res['error'], 'Invalid') || str_contains((string) $res['error'], 'Future')) ? 422 : 503;
    }
    json_response($res, $status);
});

$router->get('/api/fx/series', static function () use ($fx): void {
    $base = (string) ($_GET['base'] ?? 'EUR');
    $quote = (string) ($_GET['quote'] ?? 'USD');
    $days = isset($_GET['days']) ? (int) $_GET['days'] : 90;

    $series = $fx->getTimeSeries($base, $quote, $days, false);
    $status = $series['ok'] ? 200 : (str_contains((string) ($series['error'] ?? ''), 'Invalid') ? 422 : 503);
    json_response($series, $status);
});

$router->get('/api/fx/sources', static function () use ($fx): void {
    $base = (string) ($_GET['base'] ?? 'EUR');
    $quote = (string) ($_GET['quote'] ?? 'USD');

    $comp = $fx->getCrossSourceComparison($base, $quote, false);
    json_response($comp, $comp['ok'] ? 200 : 503);
});

$router->post('/api/fx/refresh', static function () use ($fx, $auth, $limiter): void {
    $body = read_json_body();
    csrf_require($body);
    $limiter->enforce('fx_refresh_ip', client_ip_hash(), 10, 300, 'Rate refresh limit reached. Please wait a few minutes.');

    $prefs = $auth->preferences();
    $base = normalize_currency((string) ($body['base'] ?? $prefs['home_currency'])) ?? 'USD';
    $quote = normalize_currency((string) ($body['quote'] ?? ($base === 'EUR' ? 'USD' : 'EUR'))) ?? 'EUR';

    $res = $fx->refreshAll($base, $quote);
    json_response([
        'ok' => $res['ok'],
        'refreshed_at' => $res['refreshed_at'],
        'currencies_synced' => $res['currencies_synced'],
        'latest_strip' => $res['latest_strip'],
        'source_health' => $res['source_health'],
        'freshness' => $fx->getCacheFreshness(),
    ], $res['ok'] ? 200 : 503);
});

// FX Audits (register static paths before {token})
$router->post('/api/audit/calculate', static function () use ($runAuditCalc, $audits, $limiter): void {
    $body = read_json_body();
    csrf_require($body);

    if (!empty($body['save'])) {
        $limiter->enforce('audit_save_ip', client_ip_hash(), 30, 600, 'Too many saved receipts created recently. Please wait before saving again.');
    }

    $outcome = $runAuditCalc($body);
    if (!$outcome['ok']) {
        json_response(['ok' => false, 'error' => $outcome['error']], (int) ($outcome['status'] ?? 422));
    }

    $result = $outcome['result'];
    if (!empty($body['save'])) {
        $saved = $audits->saveAudit(
            $outcome['calc'],
            $outcome['issue_meta'],
            $outcome['paid_meta'],
            owner_scope(),
            $outcome['label'],
            true
        );
        $result['share_token'] = $saved['share_token'] ?? null;
        $result['share_url'] = $saved['share_url'] ?? null;
    }

    json_response([
        'ok' => true,
        'audit' => $result,
    ], 200);
});

$router->post('/api/audit/save', static function () use ($runAuditCalc, $audits, $limiter): void {
    $body = read_json_body();
    csrf_require($body);
    $limiter->enforce('audit_save_ip', client_ip_hash(), 30, 600, 'Too many saved receipts created recently. Please wait before saving again.');

    $outcome = $runAuditCalc($body);
    if (!$outcome['ok']) {
        json_response(['ok' => false, 'error' => $outcome['error']], (int) ($outcome['status'] ?? 422));
    }

    $saved = $audits->saveAudit(
        $outcome['calc'],
        $outcome['issue_meta'],
        $outcome['paid_meta'],
        owner_scope(),
        $outcome['label'],
        true
    );

    json_response([
        'ok' => true,
        'receipt' => $saved,
        'share_token' => $saved['share_token'] ?? null,
        'share_url' => $saved['share_url'] ?? null,
    ], 201);
});

$router->get('/api/audit/{token}', static function (array $params) use ($audits): void {
    $token = strtolower(trim((string) ($params['token'] ?? '')));
    $receipt = $audits->getPublicByToken($token);
    if ($receipt === null) {
        json_response(['ok' => false, 'error' => 'Audit receipt not found.', 'code' => 'not_found'], 404);
    }

    json_response([
        'ok' => true,
        'receipt' => $receipt,
    ]);
});

// Ledger CSV export (MUST be registered before /api/ledger/{id})
$router->get('/api/ledger/export', static function () use ($ledger, $auth): void {
    $filters = [
        'year' => $_GET['year'] ?? null,
        'quarter' => $_GET['quarter'] ?? null,
        'status' => $_GET['status'] ?? null,
        'currency' => $_GET['currency'] ?? null,
    ];
    $csv = $ledger->exportCsv(owner_scope(), $filters, $auth->preferences()['preferred_source']);
    $filename = 'ratedrift-ledger-' . gmdate('Y-m-d') . '.csv';

    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
    }
    echo $csv;
    exit;
});

$router->get('/api/ledger', static function () use ($ledger, $auth): void {
    $filters = [
        'year' => $_GET['year'] ?? null,
        'quarter' => $_GET['quarter'] ?? null,
        'status' => $_GET['status'] ?? null,
        'currency' => $_GET['currency'] ?? null,
    ];
    json_response($ledger->list(owner_scope(), $filters, $auth->preferences()['preferred_source']));
});

$router->post('/api/ledger', static function () use ($ledger, $auth): void {
    $body = read_json_body();
    csrf_require($body);

    $res = $ledger->create($body, owner_scope(), $auth->preferences()['preferred_source']);
    json_response($res, (int) ($res['status'] ?? ($res['ok'] ? 201 : 422)));
});

$updateLedgerHandler = static function (array $params) use ($ledger, $auth): void {
    $id = ctype_digit((string) ($params['id'] ?? '')) ? (int) $params['id'] : 0;
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Invalid invoice ID.'], 400);
    }

    $body = read_json_body();
    csrf_require($body);

    $res = $ledger->update($id, $body, owner_scope(), $auth->preferences()['preferred_source']);
    json_response($res, (int) ($res['status'] ?? ($res['ok'] ? 200 : 422)));
};

$router->put('/api/ledger/{id}', $updateLedgerHandler);
$router->post('/api/ledger/{id}', $updateLedgerHandler);

$router->delete('/api/ledger/{id}', static function (array $params) use ($ledger): void {
    $id = ctype_digit((string) ($params['id'] ?? '')) ? (int) $params['id'] : 0;
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Invalid invoice ID.'], 400);
    }

    $body = read_json_body();
    csrf_require($body);

    $deleted = $ledger->delete($id, owner_scope());
    if (!$deleted) {
        json_response(['ok' => false, 'error' => 'Invoice entry not found.', 'code' => 'not_found'], 404);
    }

    json_response(['ok' => true, 'deleted_id' => $id]);
});

// Watchlist Alerts
$router->get('/api/alerts', static function () use ($alerts, $auth): void {
    $rows = $alerts->list(owner_scope(), $auth->preferences()['preferred_source']);
    json_response([
        'ok' => true,
        'count' => count($rows),
        'alerts' => $rows,
    ]);
});

$router->post('/api/alerts', static function () use ($alerts, $auth): void {
    $body = read_json_body();
    csrf_require($body);

    $res = $alerts->create($body, owner_scope(), $auth->preferences()['preferred_source']);
    json_response($res, (int) ($res['status'] ?? ($res['ok'] ? 201 : 422)));
});

$router->delete('/api/alerts/{id}', static function (array $params) use ($alerts): void {
    $id = ctype_digit((string) ($params['id'] ?? '')) ? (int) $params['id'] : 0;
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Invalid alert ID.'], 400);
    }

    $body = read_json_body();
    csrf_require($body);

    $deleted = $alerts->delete($id, owner_scope());
    if (!$deleted) {
        json_response(['ok' => false, 'error' => 'Alert not found.', 'code' => 'not_found'], 404);
    }

    json_response(['ok' => true, 'deleted_id' => $id]);
});

// EU/UK VAT Checks
$router->get('/api/vat/history', static function () use ($vat): void {
    $history = $vat->getHistory(owner_scope(), 50);
    json_response([
        'ok' => true,
        'count' => count($history),
        'checkvat_remaining_hourly' => $vat->remainingCheckVatQuota(),
        'history' => $history,
    ]);
});

$router->post('/api/vat/check', static function () use ($vat, $limiter): void {
    $body = read_json_body();
    csrf_require($body);

    $ipHash = client_ip_hash();
    $force = !empty($body['force_refresh']);
    if ($force) {
        $limiter->enforce('vat_force_ip', $ipHash, 15, 600, 'Too many live VAT force refreshes. Please try again shortly.');
    } else {
        $limiter->enforce('vat_check_ip', $ipHash, 40, 600, 'Too many VAT check requests. Please wait before trying again.');
    }

    $rawVat = (string) ($body['vat_number'] ?? '');
    $res = $vat->checkVat($rawVat, owner_scope(), $force);

    $status = 200;
    if (($res['status'] ?? '') === 'invalid_input') {
        $status = 422;
    } elseif (($res['status'] ?? '') === 'unavailable') {
        $status = 503;
    }

    json_response($res, $status);
});

// Optional Workspace Auth
$router->post('/api/auth/register', static function () use ($auth, $limiter): void {
    $body = read_json_body();
    csrf_require($body);
    $limiter->enforce('auth_register_ip', client_ip_hash(), 6, 900, 'Too many signup attempts. Please wait before trying again.');

    $res = $auth->register(
        (string) ($body['name'] ?? ''),
        (string) ($body['email'] ?? ''),
        (string) ($body['password'] ?? ''),
        (string) ($body['home_currency'] ?? 'USD')
    );

    json_response($res, (int) ($res['status'] ?? ($res['ok'] ? 201 : 422)));
});

$router->post('/api/auth/login', static function () use ($auth, $limiter): void {
    $body = read_json_body();
    csrf_require($body);

    $ipHash = client_ip_hash();
    $emailHash = hash('sha256', strtolower(trim((string) ($body['email'] ?? ''))));
    $limiter->enforce('auth_login_ip', $ipHash, 10, 600, 'Too many sign in attempts. Please wait 10 minutes before trying again.');
    $limiter->enforce('auth_login_email', $emailHash, 10, 600, 'Too many sign in attempts for this account. Please wait 10 minutes before trying again.');

    $res = $auth->login(
        (string) ($body['email'] ?? ''),
        (string) ($body['password'] ?? '')
    );

    json_response($res, (int) ($res['status'] ?? ($res['ok'] ? 200 : 401)));
});

$router->post('/api/auth/logout', static function () use ($auth): void {
    $body = read_json_body();
    csrf_require($body);

    $newCsrf = $auth->logout();
    json_response(['ok' => true, 'csrf_token' => $newCsrf]);
});

// Settings & Cache Freshness
$router->get('/api/settings', static function () use ($auth, $fx): void {
    json_response([
        'ok' => true,
        'user' => $auth->currentUser(),
        'preferences' => $auth->preferences(),
        'freshness' => $fx->getCacheFreshness(),
    ]);
});

$router->post('/api/settings', static function () use ($auth): void {
    $body = read_json_body();
    csrf_require($body);

    $res = $auth->updateSettings(
        isset($body['home_currency']) ? (string) $body['home_currency'] : null,
        isset($body['fiscal_start_month']) ? (int) $body['fiscal_start_month'] : null,
        isset($body['preferred_source']) ? (string) $body['preferred_source'] : null
    );

    json_response($res, (int) ($res['status'] ?? ($res['ok'] ? 200 : 422)));
});

// Fallback 404
$router->setNotFound(static function () use ($renderPage): void {
    if (is_api_request()) {
        json_response(['ok' => false, 'error' => 'API endpoint not found.', 'code' => 'not_found'], 404);
    }
    $renderPage('404', [
        'title' => 'Page Not Found | RateDrift',
        'activeNav' => '',
    ], 404);
});

$router->dispatch($method, $path);
