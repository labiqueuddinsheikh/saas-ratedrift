<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/partials/icons.php';

$strip = $latestStrip ?? [];
$stripRates = is_array($strip['rates'] ?? null) ? $strip['rates'] : [];
$stripBase = (string) ($strip['base'] ?? 'USD');
$effectiveDate = (string) ($strip['effective_date'] ?? ($freshness['latest_effective_date'] ?? ''));
$allCurrencies = is_array($currencies ?? null) ? $currencies : [];
$homeDefault = strtoupper((string) ($defaultHome ?? 'USD'));
$defaultInvoiceCurrency = $homeDefault === 'EUR' ? 'USD' : 'EUR';
$defaultPaidDate = gmdate('Y-m-d');
$defaultIssueDate = gmdate('Y-m-d', strtotime('-30 days'));

$ecbList = [];
$globalList = [];
foreach ($allCurrencies as $c) {
    if (!empty($c['is_ecb'])) {
        $ecbList[] = $c;
    } else {
        $globalList[] = $c;
    }
}

$providerLabels = [
    'frankfurter' => ['name' => 'Frankfurter', 'badge' => 'ECB official'],
    'ecb_xml' => ['name' => 'ECB direct XML', 'badge' => 'Central bank'],
    'vatcomply' => ['name' => 'VATComply', 'badge' => 'ECB mirror'],
    'cnb' => ['name' => 'Czech National Bank', 'badge' => 'Central bank'],
    'fawazahmed0' => ['name' => 'fawazahmed0', 'badge' => 'Global market'],
];

$healthBySource = [];
foreach (($freshness['provider_health'] ?? []) as $h) {
    if (isset($h['source']) && !isset($healthBySource[$h['source']])) {
        $healthBySource[$h['source']] = $h;
    }
}

$taglineSentence = "Most bookkeeping tools rewrite your past with today's exchange rate. RateDrift locks every invoice to official central bank history so market drift and bank spreads stand apart.";
$taglineWords = preg_split('/\s+/', $taglineSentence) ?: [];
$auditsList = is_array($recentAudits ?? null) ? $recentAudits : [];

$formatSignedMoney = static function (float|int|string|null $amount, string $currency, int $decimals = 2): string {
    if ($amount === null || $amount === '') {
        return '—';
    }
    $num = (float) $amount;
    $sign = $num < 0 ? '−' : ($num > 0 ? '+' : '');
    return $sign . number_format(abs($num), $decimals, '.', ',') . ' ' . strtoupper($currency);
};
?>

<section class="hero-section">
    <div class="container">
        <div class="hero-grid">
            <div class="hero-copy-col">
                <div class="hero-eyebrow caption-3">
                    <?= rd_icon('check-circle', 16) ?>
                    <span>
                        <?php if ($effectiveDate !== ''): ?>
                            Official ECB reference data · <span class="mono-num"><?= e($effectiveDate) ?></span>
                        <?php else: ?>
                            Official central bank reference rates
                        <?php endif; ?>
                    </span>
                </div>

                <h1 class="heading-1 hero-title">
                    Audit the date.<br>
                    Expose the spread.
                </h1>

                <p class="body-3 hero-subtitle">
                    Compare official central bank rates on your invoice issue date and payment date, then separate real currency drift from hidden bank and processor spreads.
                </p>

                <div class="hero-cta-row">
                    <a class="btn btn-primary button-md btn-lg-pad" href="#auditor-workbench" data-focus-amount="1">
                        <?= rd_icon('calculator', 18) ?>
                        <span>Run audit</span>
                    </a>
                    <a class="btn btn-secondary button-md btn-lg-pad" href="/rates">
                        <?= rd_icon('chart', 18) ?>
                        <span>View live rates</span>
                    </a>
                </div>

                <div class="hero-proof-row caption-4">
                    <span>Verified public sources</span>
                    <div class="hero-proof-sources">
                        <span class="source-chip mono-num">ECB</span>
                        <span class="source-chip">Frankfurter</span>
                        <span class="source-chip mono-num">CNB</span>
                        <span class="source-chip">EU VIES</span>
                    </div>
                </div>
            </div>

            <div class="workbench-card" id="auditor-workbench">
                <div class="workbench-head">
                    <div class="stack-sm">
                        <h2 class="title-2">FX slippage auditor</h2>
                        <p class="caption-2 text-muted">Instant official rate lookup with no signup required.</p>
                    </div>
                    <span class="badge badge-official caption-3">Live feeds</span>
                </div>

                <form id="audit-form" class="stack-md" novalidate>
                    <div class="field">
                        <label class="field-label title-4" for="audit-label">
                            <span>Reference label</span>
                            <span class="caption-5 text-subtle">Optional</span>
                        </label>
                        <input
                            class="control"
                            id="audit-label"
                            name="reference_label"
                            type="text"
                            maxlength="160"
                            placeholder="Client invoice 042"
                            autocomplete="off"
                        >
                    </div>

                    <div class="form-grid form-grid-2">
                        <div class="field">
                            <label class="field-label title-4" for="audit-amount">Invoice amount</label>
                            <input
                                class="control control-mono"
                                id="audit-amount"
                                name="invoice_amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                placeholder="5000.00"
                            >
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="audit-actual">
                                <span>Actual received</span>
                                <span class="caption-5 text-subtle">Home currency</span>
                            </label>
                            <input
                                class="control control-mono"
                                id="audit-actual"
                                name="actual_received_home"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="Optional payout"
                            >
                        </div>
                    </div>

                    <div class="currency-pair-row">
                        <div class="field">
                            <label class="field-label title-4" for="audit-invoice-currency">Invoice currency</label>
                            <select class="control control-mono" id="audit-invoice-currency" name="invoice_currency" required>
                                <?php if ($ecbList !== []): ?>
                                    <optgroup label="Official ECB currencies">
                                        <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                            <option value="<?= e($code) ?>"<?= $code === $defaultInvoiceCurrency ? ' selected' : '' ?>>
                                                <?= e($code) ?> · <?= e((string) $c['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if ($globalList !== []): ?>
                                    <optgroup label="Global market currencies">
                                        <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                            <option value="<?= e($code) ?>"<?= $code === $defaultInvoiceCurrency ? ' selected' : '' ?>>
                                                <?= e($code) ?> · <?= e((string) $c['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if ($allCurrencies === []): ?>
                                    <option value="EUR" selected>EUR · Euro</option>
                                    <option value="USD">USD · US Dollar</option>
                                    <option value="GBP">GBP · British Pound</option>
                                <?php endif; ?>
                            </select>
                        </div>

                        <button
                            type="button"
                            class="btn btn-secondary btn-icon"
                            id="audit-swap-currencies"
                            aria-label="Swap invoice and home currencies"
                            title="Swap currencies"
                        >
                            <?= rd_icon('swap', 18) ?>
                        </button>

                        <div class="field">
                            <label class="field-label title-4" for="audit-home-currency">Home currency</label>
                            <select class="control control-mono" id="audit-home-currency" name="home_currency" required>
                                <?php if ($ecbList !== []): ?>
                                    <optgroup label="Official ECB currencies">
                                        <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                            <option value="<?= e($code) ?>"<?= $code === $homeDefault ? ' selected' : '' ?>>
                                                <?= e($code) ?> · <?= e((string) $c['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if ($globalList !== []): ?>
                                    <optgroup label="Global market currencies">
                                        <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                            <option value="<?= e($code) ?>"<?= $code === $homeDefault ? ' selected' : '' ?>>
                                                <?= e($code) ?> · <?= e((string) $c['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if ($allCurrencies === []): ?>
                                    <option value="USD" selected>USD · US Dollar</option>
                                    <option value="EUR">EUR · Euro</option>
                                    <option value="GBP">GBP · British Pound</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid form-grid-2">
                        <div class="field">
                            <label class="field-label title-4" for="audit-issue-date">Issue date</label>
                            <input
                                class="control control-mono"
                                id="audit-issue-date"
                                name="issue_date"
                                type="date"
                                value="<?= e($defaultIssueDate) ?>"
                                max="<?= e($defaultPaidDate) ?>"
                                required
                            >
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="audit-paid-date">Payment date</label>
                            <input
                                class="control control-mono"
                                id="audit-paid-date"
                                name="paid_date"
                                type="date"
                                value="<?= e($defaultPaidDate) ?>"
                                max="<?= e($defaultPaidDate) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="row-between">
                        <label class="checkbox-row body-6" for="audit-is-open">
                            <input class="checkbox-input" id="audit-is-open" name="is_open" type="checkbox">
                            <span>Still unpaid (mark to latest rate)</span>
                        </label>
                    </div>

                    <div id="audit-error" class="banner banner-danger hidden" role="alert">
                        <?= rd_icon('x-circle', 18) ?>
                        <p class="body-6" id="audit-error-text"></p>
                    </div>

                    <div class="workbench-actions">
                        <button type="submit" class="btn btn-primary button-md" id="audit-submit-btn">
                            <?= rd_icon('calculator', 18) ?>
                            <span>Run audit</span>
                        </button>
                        <button type="button" class="btn btn-secondary button-md" id="audit-save-btn">
                            <?= rd_icon('link', 18) ?>
                            <span>Save receipt</span>
                        </button>
                    </div>
                </form>

                <div id="audit-results-mount" aria-live="polite"></div>
            </div>
        </div>
    </div>
</section>

<section class="rate-strip-section" aria-label="Live reference exchange rates">
    <div class="container">
        <div class="rate-strip-head">
            <div class="row-wrap">
                <h2 class="title-3">Live reference strip</h2>
                <span class="badge badge-neutral caption-4 mono-num" id="strip-base-badge">Base <?= e($stripBase) ?></span>
                <?php if ($effectiveDate !== ''): ?>
                    <span class="caption-4 text-subtle">Fixing <span class="mono-num" id="strip-effective-date"><?= e($effectiveDate) ?></span></span>
                <?php endif; ?>
            </div>
            <a class="button-sm" href="/rates">
                <span>Compare all sources</span>
            </a>
        </div>

        <div class="rate-strip-grid" id="live-rate-strip">
            <?php if ($stripRates !== []): ?>
                <?php foreach (array_slice($stripRates, 0, 5) as $row): ?>
                    <?php
                    $quote = strtoupper((string) ($row['quote'] ?? ''));
                    $ok = !empty($row['ok']);
                    $badge = (string) ($row['source_badge'] ?? 'Reference');
                    $isEcb = stripos($badge, 'ECB') !== false || stripos($badge, 'CNB') !== false;
                    $compactBadge = stripos($badge, 'Composite') !== false ? 'Composite' : str_replace('-', ' ', $badge);
                    ?>
                    <a class="rate-tile" href="/rates?base=<?= e(rawurlencode($stripBase)) ?>&amp;quote=<?= e(rawurlencode($quote)) ?>">
                        <div class="rate-tile-top">
                            <span class="body-4 mono-num rate-tile-pair"><?= e($stripBase) ?> / <?= e($quote) ?></span>
                            <span class="badge <?= $isEcb ? 'badge-official' : 'badge-brass' ?> caption-5"><?= e($compactBadge) ?></span>
                        </div>
                        <span class="heading-6 mono-num"><?= e($ok ? format_rate($row['rate']) : 'Unavailable') ?></span>
                        <span class="caption-5 text-subtle mono-num"><?= e((string) ($row['effective_date'] ?? 'Pending')) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="rate-tile">
                    <span class="caption-2 text-muted">Loading live central bank rates</span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="section reveal-section">
    <div class="container">
        <div class="section-intro">
            <span class="badge badge-neutral caption-3">Why date accuracy matters</span>
            <h2 class="heading-3">One global current rate hides what actually happened.</h2>
            <p class="body-3 text-muted copy-cap">
                Most invoicing and bookkeeping apps overwrite historical transactions with today's exchange rate or fail silently when a single API feed stalls. RateDrift solves both problems with immutable central bank history and five source resilience.
            </p>
        </div>

        <div class="grid-3">
            <article class="feature-card">
                <div class="feature-icon-box">
                    <?= rd_icon('calendar', 20) ?>
                </div>
                <h3 class="heading-6">Date aware tax basis</h3>
                <p class="body-6 text-muted">
                    Lock every issued invoice to its official central bank publication date. Weekends and bank holidays automatically roll back to the preceding official business day and display the exact fixing date.
                </p>
            </article>

            <article class="feature-card">
                <div class="feature-icon-box feature-icon-brass">
                    <?= rd_icon('warning', 20) ?>
                </div>
                <h3 class="heading-6">Separate drift from fees</h3>
                <p class="body-6 text-muted">
                    Compare official value on the issue date, official value on the payment date, and actual home currency deposited so bank and payment processor spreads stand completely apart from market movement.
                </p>
            </article>

            <article class="feature-card">
                <div class="feature-icon-box">
                    <?= rd_icon('database', 20) ?>
                </div>
                <h3 class="heading-6">Multi source failover</h3>
                <p class="body-6 text-muted">
                    When one exchange rate feed stalls, RateDrift checks European Central Bank XML, VATComply, Czech National Bank, and fawazahmed0 automatically and preserves cached snapshots with clear timestamps.
                </p>
            </article>
        </div>

        <div class="evidence-row">
            <a class="evidence-link caption-4" href="https://github.com/firefly-iii/firefly-iii/issues/13003" target="_blank" rel="noopener noreferrer">
                <?= rd_icon('external', 14) ?>
                <span>Community issue: firefly iii sync failure 13003</span>
            </a>
            <a class="evidence-link caption-4" href="https://github.com/invoiceninja/invoiceninja/issues/12085" target="_blank" rel="noopener noreferrer">
                <?= rd_icon('external', 14) ?>
                <span>Community issue: invoiceninja historical rates 12085</span>
            </a>
        </div>
    </div>
</section>

<section class="section section-bordered reveal-section">
    <div class="container">
        <div class="section-intro">
            <span class="badge badge-neutral caption-3">How it works</span>
            <h2 class="heading-3">From invoice issue to verified proof in three steps.</h2>
        </div>

        <div class="grid-3">
            <article class="step-card">
                <span class="step-num heading-5 mono-num">01</span>
                <h3 class="heading-6">Enter invoice dates</h3>
                <p class="body-6 text-muted">
                    Provide the invoice amount, currency pair, issue date, settlement date, and optional home currency deposit received from your bank or processor.
                </p>
            </article>

            <article class="step-card">
                <span class="step-num heading-5 mono-num">02</span>
                <h3 class="heading-6">Lock official history</h3>
                <p class="body-6 text-muted">
                    RateDrift fetches and permanently caches the central bank rate for both dates, marking weekend fallbacks and separating market FX delta from hidden spread costs.
                </p>
            </article>

            <article class="step-card">
                <span class="step-num heading-5 mono-num">03</span>
                <h3 class="heading-6">Share audit proof</h3>
                <p class="body-6 text-muted">
                    Save a clean, printable audit statement with a unique receipt link for clients or accountants, or record invoices in your ledger and export formula safe CSV sheets.
                </p>
            </article>
        </div>
    </div>
</section>

<section class="tagline-reveal-section" aria-label="Core philosophy">
    <div class="container">
        <div class="tagline-reveal-wrap">
            <span class="badge badge-official caption-3">Archival ledger discipline</span>
            <p class="heading-3 tagline-reveal-text" data-tagline-reveal>
                <?php foreach ($taglineWords as $word): ?><span class="reveal-word"><?= e($word) ?></span> <?php endforeach; ?>
            </p>
        </div>
    </div>
</section>

<section class="section reveal-section">
    <div class="container">
        <div class="row-between mb-6">
            <div class="stack-sm copy-cap">
                <span class="badge badge-neutral caption-3">Resilience status</span>
                <h2 class="heading-4">Five verified rate sources working in sequence.</h2>
                <p class="body-6 text-muted">Live status snapshots recorded in MySQL across central bank and global market providers.</p>
            </div>
            <a class="btn btn-secondary button-sm" href="/rates#source-health">
                <?= rd_icon('database', 16) ?>
                <span>Inspect live comparison</span>
            </a>
        </div>

        <div class="health-list health-list-5" id="home-health-grid">
            <?php foreach ($providerLabels as $key => $meta): ?>
                <?php
                $row = $healthBySource[$key] ?? null;
                $status = (string) ($row['status'] ?? 'pending');
                $dotClass = $status === 'ok' ? 'status-dot-ok' : ($status === 'degraded' ? 'status-dot-degraded' : ($status === 'error' ? 'status-dot-error' : 'status-dot-degraded'));
                $statusLabel = $status === 'ok' ? 'Healthy' : ($status === 'degraded' ? 'Degraded' : ($status === 'error' ? 'Error' : 'Standby'));
                ?>
                <div class="health-card" data-source-card="<?= e($key) ?>">
                    <div class="health-card-top">
                        <span class="title-4"><?= e($meta['name']) ?></span>
                        <span class="status-dot <?= e($dotClass) ?>" title="<?= e($statusLabel) ?>"></span>
                    </div>
                    <span class="badge <?= str_contains($meta['badge'], 'market') ? 'badge-brass' : 'badge-official' ?> caption-5">
                        <?= e($meta['badge']) ?>
                    </span>
                    <div class="health-meta caption-5 text-subtle mono-num">
                        <span data-health-status><?= e($statusLabel) ?><?= isset($row['http_status']) && $row['http_status'] !== null ? ' · HTTP ' . (int) $row['http_status'] : '' ?></span>
                        <span data-health-latency><?= isset($row['latency_ms']) && $row['latency_ms'] !== null ? (int) $row['latency_ms'] . ' ms' : 'Awaiting probe' ?></span>
                        <span data-health-date><?= !empty($row['latest_rate_date']) ? e((string) $row['latest_rate_date']) : 'Cached on query' ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if ($auditsList !== []): ?>
<section class="section section-bordered reveal-section">
    <div class="container">
        <div class="row-between mb-4">
            <h2 class="heading-5">Recent audits in this workspace</h2>
            <a class="button-sm" href="/ledger">Open full ledger</a>
        </div>
        <div class="table-card">
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="title-4">Reference</th>
                            <th class="title-4">Amount</th>
                            <th class="title-4">Dates</th>
                            <th class="title-4 text-right">Market drift</th>
                            <th class="title-4 text-right">Spread</th>
                            <th class="title-4 text-right">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditsList as $a): ?>
                            <?php
                            $drift = (float) ($a['market_fx_delta'] ?? 0);
                            $spread = $a['processor_spread_amount'] ?? null;
                            $homeCurr = (string) ($a['home_currency'] ?? 'USD');
                            ?>
                            <tr>
                                <td class="body-5"><?= e((string) ($a['reference_label'] ?: 'Untitled audit')) ?></td>
                                <td class="body-5 mono-num"><?= e(number_format((float) $a['invoice_amount'], 2, '.', ',')) ?> <?= e((string) $a['invoice_currency']) ?></td>
                                <td class="caption-4 mono-num text-muted"><?= e((string) $a['issue_date']) ?> to <?= e((string) $a['paid_date']) ?></td>
                                <td class="body-4 mono-num text-right <?= $drift >= 0 ? 'text-success' : 'text-danger' ?>"><?= e($formatSignedMoney($drift, $homeCurr)) ?></td>
                                <td class="body-4 mono-num text-right <?= $spread !== null && (float) $spread < 0 ? 'text-brass' : 'text-muted' ?>"><?= $spread !== null ? e($formatSignedMoney((float) $spread, $homeCurr)) : '—' ?></td>
                                <td class="text-right">
                                    <a class="btn btn-secondary btn-compact button-xsm" href="<?= e((string) $a['share_url']) ?>">Open</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section reveal-section">
    <div class="container">
        <div class="cta-panel">
            <div class="stack-sm copy-cap">
                <h2 class="heading-4">Keep every tax quarter audit ready.</h2>
                <p class="body-3 text-muted">
                    Track open and settled invoices across currencies, export clean CSV sheets for your accountant, and log official EU VIES VAT consultations.
                </p>
            </div>
            <div class="row-wrap">
                <a class="btn btn-primary button-md btn-lg-pad" href="/ledger">
                    <?= rd_icon('ledger', 18) ?>
                    <span>Open your ledger</span>
                </a>
                <a class="btn btn-secondary button-md btn-lg-pad" href="/vat-check">
                    <?= rd_icon('shield-check', 18) ?>
                    <span>Verify client VAT</span>
                </a>
            </div>
        </div>
    </div>
</section>
