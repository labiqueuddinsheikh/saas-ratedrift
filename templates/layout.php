<?php

declare(strict_types=1);

require_once __DIR__ . '/partials/icons.php';

$navKey = (string) ($activeNav ?? '');
$pathNow = (string) ($currentPath ?? '/');
$userNow = $currentUser ?? null;
$freshNow = $freshness ?? [];
$latestRefDate = !empty($freshNow['latest_effective_date']) ? (string) $freshNow['latest_effective_date'] : '';

$appUrl = function_exists('app_config') ? (string) (app_config()['url'] ?? '') : '';
$canonicalUrl = $appUrl !== '' ? rtrim($appUrl, '/') . $pathNow : $pathNow;
$ogImageUrl = $appUrl !== '' ? rtrim($appUrl, '/') . '/assets/img/logo.svg' : '/assets/img/logo.svg';

$pageScript = null;
if ($pathNow === '/') {
    $pageScript = '/assets/js/home.js';
} elseif ($pathNow === '/ledger') {
    $pageScript = '/assets/js/ledger.js';
} elseif ($pathNow === '/rates') {
    $pageScript = '/assets/js/rates.js';
} elseif ($pathNow === '/vat-check') {
    $pageScript = '/assets/js/vat.js';
} elseif (str_starts_with($pathNow, '/receipt/')) {
    $pageScript = '/assets/js/receipt.js';
} elseif ($pathNow === '/auth') {
    $pageScript = '/assets/js/auth.js';
} elseif ($pathNow === '/settings') {
    $pageScript = '/assets/js/settings.js';
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'RateDrift | Official central bank FX audit') ?></title>
    <meta name="description" content="<?= e($pageDescription ?? 'Official central bank exchange rates pinned to exact invoice and payout dates, plus EU and UK VAT verification.') ?>">
    <meta name="csrf-token" content="<?= e($csrfToken ?? '') ?>">
    <meta property="og:title" content="<?= e($pageTitle ?? 'RateDrift') ?>">
    <meta property="og:description" content="<?= e($pageDescription ?? 'Audit invoice to payout FX drift using official central bank reference rates.') ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta property="og:image" content="<?= e($ogImageUrl) ?>">
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <a class="skip-link button-sm" href="#main-content">Skip to content</a>

    <header class="site-header">
        <div class="site-header-inner">
            <a class="brand-link" href="/" aria-label="RateDrift home">
                <img class="brand-logo" src="/assets/img/logo.svg" alt="RateDrift" width="132" height="42">
            </a>

            <nav class="nav-desktop" aria-label="Primary">
                <a class="nav-link title-4" href="/"<?= $navKey === 'home' ? ' aria-current="page"' : '' ?>>Auditor</a>
                <a class="nav-link title-4" href="/ledger"<?= $navKey === 'ledger' ? ' aria-current="page"' : '' ?>>Ledger</a>
                <a class="nav-link title-4" href="/rates"<?= $navKey === 'rates' ? ' aria-current="page"' : '' ?>>Rates</a>
                <a class="nav-link title-4" href="/vat-check"<?= $navKey === 'vat' ? ' aria-current="page"' : '' ?>>VAT check</a>
            </nav>

            <div class="nav-actions-desktop">
                <a class="nav-link title-4" href="/settings"<?= $navKey === 'settings' ? ' aria-current="page"' : '' ?>>
                    <?= rd_icon('settings', 16) ?>
                    <span>Settings</span>
                </a>
                <?php if (!empty($userNow)): ?>
                    <a class="btn btn-secondary button-sm" href="/settings" aria-label="Account settings for <?= e((string) $userNow['name']) ?>">
                        <?= rd_icon('user', 16) ?>
                        <span><?= e((string) $userNow['name']) ?></span>
                    </a>
                <?php else: ?>
                    <a class="btn btn-primary button-sm" href="/auth"<?= $navKey === 'auth' ? ' aria-current="page"' : '' ?>>
                        <span>Sign in</span>
                    </a>
                <?php endif; ?>
            </div>

            <button
                type="button"
                class="nav-toggle"
                id="mobile-menu-toggle"
                aria-label="Open navigation menu"
                aria-expanded="false"
                aria-controls="mobile-drawer"
            >
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true">
                    <line class="menu-line menu-line-top" x1="5" y1="8" x2="19" y2="8"/>
                    <line class="menu-line menu-line-bottom" x1="5" y1="16" x2="19" y2="16"/>
                </svg>
            </button>
        </div>
    </header>

    <div class="mobile-drawer" id="mobile-drawer" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Navigation menu">
        <div class="mobile-drawer-head">
            <a class="brand-link" href="/" aria-label="RateDrift home">
                <img class="brand-logo" src="/assets/img/logo.svg" alt="RateDrift" width="132" height="42">
            </a>
            <button type="button" class="nav-toggle" id="mobile-menu-close" aria-label="Close navigation menu">
                <?= rd_icon('close', 20) ?>
            </button>
        </div>

        <nav class="mobile-drawer-nav" aria-label="Mobile navigation">
            <a class="mobile-drawer-link title-2" href="/"<?= $navKey === 'home' ? ' aria-current="page"' : '' ?>>
                <span>Auditor</span>
                <?= rd_icon('calculator', 20) ?>
            </a>
            <a class="mobile-drawer-link title-2" href="/ledger"<?= $navKey === 'ledger' ? ' aria-current="page"' : '' ?>>
                <span>Ledger</span>
                <?= rd_icon('ledger', 20) ?>
            </a>
            <a class="mobile-drawer-link title-2" href="/rates"<?= $navKey === 'rates' ? ' aria-current="page"' : '' ?>>
                <span>Rates</span>
                <?= rd_icon('chart', 20) ?>
            </a>
            <a class="mobile-drawer-link title-2" href="/vat-check"<?= $navKey === 'vat' ? ' aria-current="page"' : '' ?>>
                <span>VAT check</span>
                <?= rd_icon('shield-check', 20) ?>
            </a>
            <a class="mobile-drawer-link title-2" href="/settings"<?= $navKey === 'settings' ? ' aria-current="page"' : '' ?>>
                <span>Settings</span>
                <?= rd_icon('settings', 20) ?>
            </a>
            <a class="mobile-drawer-link title-2" href="/auth"<?= $navKey === 'auth' ? ' aria-current="page"' : '' ?>>
                <span><?= !empty($userNow) ? e((string) $userNow['name']) : 'Sign in' ?></span>
                <?= rd_icon('user', 20) ?>
            </a>
        </nav>

        <div class="mobile-drawer-foot caption-2 text-muted">
            <span><?= $latestRefDate !== '' ? 'ECB fixing ' : 'Official public feeds' ?><?php if ($latestRefDate !== ''): ?><span class="mono-num"><?= e($latestRefDate) ?></span><?php endif; ?></span>
            <a href="/privacy">Privacy</a>
        </div>
    </div>

    <main id="main-content" tabindex="-1">
        <?= $content ?? '' ?>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-grid">
                <div class="stack-md">
                    <a class="brand-link" href="/" aria-label="RateDrift home">
                        <img class="brand-logo" src="/assets/img/logo.svg" alt="RateDrift" width="132" height="42">
                    </a>
                    <p class="body-6 text-muted copy-cap">
                        Official central bank exchange rates pinned to exact invoice and payout dates, with clear separation between market drift and processor spreads.
                    </p>
                    <?php if ($latestRefDate !== ''): ?>
                        <p class="caption-4 text-subtle">
                            Latest cached reference fixing: <span class="mono-num"><?= e($latestRefDate) ?></span>
                        </p>
                    <?php endif; ?>
                </div>

                <div class="stack-sm">
                    <h2 class="title-4">Workspace</h2>
                    <ul class="footer-links body-6">
                        <li><a href="/">Slippage auditor</a></li>
                        <li><a href="/ledger">Invoice ledger</a></li>
                        <li><a href="/rates">Live rates and health</a></li>
                        <li><a href="/vat-check">EU and UK VAT check</a></li>
                        <li><a href="/settings">Settings and freshness</a></li>
                    </ul>
                </div>

                <div class="stack-sm">
                    <h2 class="title-4">Verified data sources</h2>
                    <ul class="footer-links body-6">
                        <li><span>ECB reference via Frankfurter</span></li>
                        <li><span>European Central Bank XML</span></li>
                        <li><span>VATComply independent mirror</span></li>
                        <li><span>Czech National Bank fixing</span></li>
                        <li><span>fawazahmed0 global composite</span></li>
                        <li><span>European Commission VIES</span></li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom caption-5">
                <span>RateDrift archival treasury ledger. Built on public central bank and EC VIES feeds.</span>
                <div class="row-wrap">
                    <a href="/privacy">Privacy</a>
                    <a href="/terms">Terms</a>
                </div>
            </div>
        </div>
    </footer>

    <div class="toast-region" id="toast-region" aria-live="polite" aria-atomic="true"></div>

    <script src="/assets/js/core.js" defer></script>
    <?php if ($pageScript !== null): ?>
        <script src="<?= e($pageScript) ?>" defer></script>
    <?php endif; ?>
</body>
</html>
