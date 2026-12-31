<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/partials/icons.php';

$allCurrencies = is_array($currencies ?? null) ? $currencies : [];
$ecbList = [];
$globalList = [];
foreach ($allCurrencies as $c) {
    if (!empty($c['is_ecb'])) {
        $ecbList[] = $c;
    } else {
        $globalList[] = $c;
    }
}

$quickPairs = [
    ['EUR', 'USD'],
    ['GBP', 'USD'],
    ['EUR', 'GBP'],
    ['USD', 'JPY'],
    ['USD', 'CAD'],
    ['USD', 'PKR'],
];
?>

<div class="page-shell">
    <div class="container">
        <header class="page-header page-header-row">
            <div class="page-header-copy">
                <span class="badge badge-official caption-3">Market monitor and failover</span>
                <h1 class="heading-4">Live rates and source health</h1>
                <p class="body-3 text-muted">
                    Inspect historical exchange rate series, compare quotes across five independent public feeds, and manage target rate alerts.
                </p>
            </div>
            <div class="page-header-actions">
                <button type="button" class="btn btn-secondary button-sm" id="refresh-sources-btn">
                    <?= rd_icon('refresh', 16) ?>
                    <span>Refresh sources</span>
                </button>
            </div>
        </header>

        <section class="chart-panel mb-6" aria-label="Historical exchange rate chart">
            <div class="chart-controls-top">
                <div class="chart-pair-selectors">
                    <div class="field">
                        <label class="field-label title-5" for="rates-base">Base</label>
                        <select class="control control-mono" id="rates-base">
                            <?php if ($ecbList !== []): ?>
                                <optgroup label="Official ECB currencies">
                                    <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                        <option value="<?= e($code) ?>"<?= $code === 'EUR' ? ' selected' : '' ?>><?= e($code) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if ($globalList !== []): ?>
                                <optgroup label="Global market currencies">
                                    <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                        <option value="<?= e($code) ?>"><?= e($code) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>

                    <button type="button" class="btn btn-secondary btn-icon" id="rates-swap-btn" aria-label="Swap base and quote currencies">
                        <?= rd_icon('swap', 18) ?>
                    </button>

                    <div class="field">
                        <label class="field-label title-5" for="rates-quote">Quote</label>
                        <select class="control control-mono" id="rates-quote">
                            <?php if ($ecbList !== []): ?>
                                <optgroup label="Official ECB currencies">
                                    <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                        <option value="<?= e($code) ?>"<?= $code === 'USD' ? ' selected' : '' ?>><?= e($code) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if ($globalList !== []): ?>
                                <optgroup label="Global market currencies">
                                    <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                        <option value="<?= e($code) ?>"><?= e($code) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

                <div class="tabs" role="tablist" aria-label="Chart timeframe">
                    <button type="button" class="tab-btn button-sm mono-num" role="tab" data-days="30" aria-selected="false">30d</button>
                    <button type="button" class="tab-btn button-sm mono-num is-active" role="tab" data-days="90" aria-selected="true">90d</button>
                    <button type="button" class="tab-btn button-sm mono-num" role="tab" data-days="180" aria-selected="false">180d</button>
                    <button type="button" class="tab-btn button-sm mono-num" role="tab" data-days="365" aria-selected="false">365d</button>
                </div>
            </div>

            <div class="chip-row" aria-label="Quick currency pairs">
                <?php foreach ($quickPairs as $p): ?>
                    <button
                        type="button"
                        class="pair-chip button-xsm mono-num"
                        data-quick-base="<?= e($p[0]) ?>"
                        data-quick-quote="<?= e($p[1]) ?>"
                    >
                        <?= e($p[0]) ?> / <?= e($p[1]) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="row-between">
                <div class="stack-sm">
                    <div class="row-wrap">
                        <h2 class="heading-5 mono-num" id="rates-pair-heading">EUR / USD</h2>
                        <span class="badge badge-official caption-4" id="rates-source-badge">Loading</span>
                    </div>
                    <p class="heading-3 mono-num" id="rates-current-value">—</p>
                </div>
                <div class="stack-sm text-right">
                    <span class="caption-4 text-muted" id="rates-source-label">Fetching reference data</span>
                    <span class="caption-5 text-subtle mono-num" id="rates-range-meta">—</span>
                </div>
            </div>

            <div id="rates-note-banner" class="banner banner-brass hidden" role="status">
                <?= rd_icon('info', 18) ?>
                <p class="body-6" id="rates-note-text"></p>
            </div>

            <div id="rates-error-banner" class="banner banner-danger hidden" role="alert">
                <?= rd_icon('x-circle', 18) ?>
                <p class="body-6" id="rates-error-text"></p>
            </div>

            <div class="chart-stage" id="rates-chart-mount" aria-label="Interactive exchange rate history chart">
                <div class="skeleton skeleton-chart"></div>
            </div>

            <div class="kpi-grid kpi-grid-5" aria-label="Period rate statistics">
                <div class="kpi-card">
                    <span class="caption-5 text-muted">Period high</span>
                    <span class="body-4 mono-num" id="stat-high">—</span>
                </div>
                <div class="kpi-card">
                    <span class="caption-5 text-muted">Period low</span>
                    <span class="body-4 mono-num" id="stat-low">—</span>
                </div>
                <div class="kpi-card">
                    <span class="caption-5 text-muted">Median</span>
                    <span class="body-4 mono-num" id="stat-median">—</span>
                </div>
                <div class="kpi-card">
                    <span class="caption-5 text-muted">Percentile rank</span>
                    <span class="body-4 mono-num" id="stat-percentile">—</span>
                </div>
                <div class="kpi-card">
                    <span class="caption-5 text-muted">Period change</span>
                    <span class="body-4 mono-num" id="stat-change">—</span>
                </div>
            </div>
        </section>

        <section class="table-card mb-6" id="source-health" aria-label="Cross source comparison">
            <div class="table-card-head">
                <div class="stack-sm">
                    <h2 class="title-2">Cross source rate comparison</h2>
                    <p class="caption-2 text-muted">Side by side health, latency, effective fixing date, and basis point spread across all five feeds.</p>
                </div>
                <span class="badge badge-neutral caption-3 mono-num" id="sources-summary-badge">Checking</span>
            </div>
            <div class="table-scroll" id="sources-table-mount">
                <div class="card card-compact stack-sm">
                    <div class="skeleton skeleton-line"></div>
                    <div class="skeleton skeleton-line"></div>
                    <div class="skeleton skeleton-line"></div>
                </div>
            </div>
        </section>

        <section class="grid-2" aria-label="Target rate watchlist alerts">
            <div class="card stack-md">
                <div class="stack-sm">
                    <h2 class="title-2">Add target rate alert</h2>
                    <p class="caption-2 text-muted">Flag when a currency pair crosses above or below your target fixing.</p>
                </div>

                <form id="alert-form" class="stack-md" novalidate>
                    <div class="form-grid form-grid-2">
                        <div class="field">
                            <label class="field-label title-4" for="alert-base">Base</label>
                            <select class="control control-mono" id="alert-base" name="base_currency" required>
                                <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === 'EUR' ? ' selected' : '' ?>><?= e($code) ?></option>
                                <?php endforeach; ?>
                                <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"><?= e($code) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="alert-quote">Quote</label>
                            <select class="control control-mono" id="alert-quote" name="quote_currency" required>
                                <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === 'USD' ? ' selected' : '' ?>><?= e($code) ?></option>
                                <?php endforeach; ?>
                                <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"><?= e($code) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid form-grid-2">
                        <div class="field">
                            <label class="field-label title-4" for="alert-direction">Condition</label>
                            <select class="control" id="alert-direction" name="direction">
                                <option value="above">Crosses above</option>
                                <option value="below">Crosses below</option>
                            </select>
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="alert-target">Target rate</label>
                            <input class="control control-mono" id="alert-target" name="target_rate" type="number" step="0.0001" min="0.0001" required placeholder="1.1050">
                        </div>
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="alert-note">
                            <span>Note</span>
                            <span class="caption-5 text-subtle">Optional</span>
                        </label>
                        <input class="control" id="alert-note" name="note" type="text" maxlength="200" placeholder="Convert quarterly USD balance">
                    </div>

                    <div id="alert-form-error" class="banner banner-danger hidden" role="alert">
                        <?= rd_icon('x-circle', 18) ?>
                        <p class="body-6" id="alert-form-error-text"></p>
                    </div>

                    <button type="submit" class="btn btn-primary button-sm" id="alert-submit-btn">
                        <?= rd_icon('bell', 16) ?>
                        <span>Save alert</span>
                    </button>
                </form>
            </div>

            <div class="table-card">
                <div class="table-card-head">
                    <h2 class="title-3">Saved watchlist alerts</h2>
                    <span class="caption-4 text-subtle mono-num" id="alerts-count-badge">0</span>
                </div>
                <div id="alerts-list-mount">
                    <div class="card card-compact stack-sm">
                        <div class="skeleton skeleton-line"></div>
                        <div class="skeleton skeleton-line"></div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
