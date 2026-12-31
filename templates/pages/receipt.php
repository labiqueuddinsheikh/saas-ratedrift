<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/partials/icons.php';

$r = $receipt ?? [];
$invAmount = (float) ($r['invoice_amount'] ?? 0);
$invCurr = strtoupper((string) ($r['invoice_currency'] ?? 'EUR'));
$homeCurr = strtoupper((string) ($r['home_currency'] ?? 'USD'));
$issueExpected = (float) ($r['expected_home_issue'] ?? 0);
$paidExpected = (float) ($r['expected_home_paid'] ?? 0);
$marketDelta = (float) ($r['market_fx_delta'] ?? 0);
$marketDeltaPct = (float) ($r['market_fx_delta_pct'] ?? 0);
$actualReceived = $r['actual_received_home'] !== null ? (float) $r['actual_received_home'] : null;
$spreadAmount = $r['processor_spread_amount'] !== null ? (float) $r['processor_spread_amount'] : null;
$spreadPct = $r['processor_spread_pct'] !== null ? (float) $r['processor_spread_pct'] : null;
$annualizedSpread = $r['annualized_spread_pct'] !== null ? (float) $r['annualized_spread_pct'] : null;
$totalDrift = (float) ($r['total_drift_vs_issue'] ?? $marketDelta);
$totalDriftPct = (float) ($r['total_drift_pct'] ?? $marketDeltaPct);
$effectiveNet = $r['effective_net_rate'] !== null ? (float) $r['effective_net_rate'] : null;
$isOpen = !empty($r['is_open']);
$daysElapsed = (int) ($r['days_elapsed'] ?? 0);

$signedMoney = static function (?float $val, string $currency): string {
    if ($val === null) {
        return '—';
    }
    $sign = $val < 0 ? '−' : ($val > 0 ? '+' : '');
    return $sign . number_format(abs($val), 2, '.', ',') . ' ' . $currency;
};

$signedPct = static function (?float $val): string {
    if ($val === null) {
        return '—';
    }
    $sign = $val < 0 ? '−' : ($val > 0 ? '+' : '');
    return $sign . number_format(abs($val), 2, '.', ',') . '%';
};

// Proportion bar segments rendered cleanly with pure SVG geometry
$svgWidth = 600;
$baseMag = max(0.0, $actualReceived !== null ? min($issueExpected, $paidExpected, $actualReceived) : min($issueExpected, $paidExpected));
$driftMag = abs($marketDelta);
$spreadMag = $spreadAmount !== null ? abs($spreadAmount) : 0.0;
$barTotal = max(0.0001, $baseMag + $driftMag + $spreadMag);
$wBase = (int) round(($baseMag / $barTotal) * $svgWidth);
$wDrift = (int) round(($driftMag / $barTotal) * $svgWidth);
$wSpread = max(0, $svgWidth - $wBase - $wDrift);
if ($spreadMag === 0.0) {
    $wDrift = max(0, $svgWidth - $wBase);
    $wSpread = 0;
}
?>

<div class="page-shell">
    <div class="container">
        <div class="row-between mb-4 no-print">
            <a class="btn btn-ghost button-sm" href="/">
                <?= rd_icon('arrow-left', 16) ?>
                <span>New audit</span>
            </a>
            <div class="row-wrap">
                <button type="button" class="btn btn-secondary button-sm" id="copy-receipt-link" data-share-path="<?= e((string) ($r['share_url'] ?? '')) ?>">
                    <?= rd_icon('copy', 16) ?>
                    <span>Copy share link</span>
                </button>
                <button type="button" class="btn btn-primary button-sm" id="print-receipt-btn">
                    <?= rd_icon('printer', 16) ?>
                    <span>Print receipt</span>
                </button>
            </div>
        </div>

        <article class="receipt-sheet">
            <header class="receipt-header">
                <div class="stack-sm">
                    <img class="brand-logo" src="/assets/img/logo.svg" alt="RateDrift" width="132" height="42">
                    <h1 class="heading-4">FX audit statement</h1>
                    <?php if (!empty($r['reference_label'])): ?>
                        <p class="title-2 text-muted"><?= e((string) $r['reference_label']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="receipt-head-meta">
                    <span class="badge <?= $isOpen ? 'badge-brass' : 'badge-official' ?> caption-3">
                        <?= $isOpen ? 'Open receivable snapshot' : 'Settled audit receipt' ?>
                    </span>
                    <span class="caption-5 text-subtle mono-num">
                        Created <?= e((string) ($r['created_at'] ?? '')) ?> UTC
                    </span>
                    <span class="caption-5 text-subtle mono-num">
                        Window <?= $daysElapsed ?> <?= $daysElapsed === 1 ? 'day' : 'days' ?>
                    </span>
                </div>
            </header>

            <section class="summary-box">
                <div class="audit-kpi-grid">
                    <div class="summary-box-item stack-sm">
                        <span class="caption-4 text-muted">Invoice principal</span>
                        <span class="heading-5 mono-num"><?= e(number_format($invAmount, 2, '.', ',')) ?> <?= e($invCurr) ?></span>
                    </div>
                    <div class="summary-box-item stack-sm">
                        <span class="caption-4 text-muted">Tax basis at issue date</span>
                        <span class="heading-5 mono-num"><?= e(number_format($issueExpected, 2, '.', ',')) ?> <?= e($homeCurr) ?></span>
                    </div>
                    <div class="summary-box-item stack-sm">
                        <span class="caption-4 text-muted">Market FX drift</span>
                        <span class="heading-5 mono-num <?= $marketDelta >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= e($signedMoney($marketDelta, $homeCurr)) ?>
                        </span>
                        <span class="caption-4 mono-num text-subtle"><?= e($signedPct($marketDeltaPct)) ?></span>
                    </div>
                    <div class="summary-box-item stack-sm <?= $spreadAmount !== null && $spreadAmount < 0 ? 'audit-kpi-tile-brass' : '' ?>">
                        <span class="caption-4 <?= $spreadAmount !== null && $spreadAmount < 0 ? 'text-brass' : 'text-muted' ?>">Processor spread</span>
                        <span class="heading-5 mono-num <?= $spreadAmount !== null && $spreadAmount < 0 ? 'text-brass' : 'text-accent' ?>">
                            <?= e($signedMoney($spreadAmount, $homeCurr)) ?>
                        </span>
                        <span class="caption-4 mono-num text-subtle">
                            <?= $spreadPct !== null ? e($signedPct($spreadPct)) : 'No payout amount entered' ?>
                        </span>
                    </div>
                </div>
            </section>

            <section class="receipt-meta-grid" aria-label="Exchange rate sources">
                <div class="receipt-rate-card">
                    <div class="row-between">
                        <span class="title-4">Issue date fixing</span>
                        <span class="badge <?= str_contains((string) ($r['issue_rate_source_badge'] ?? ''), 'Market') ? 'badge-brass' : 'badge-official' ?> caption-5">
                            <?= e(str_replace('-', ' ', (string) ($r['issue_rate_source_badge'] ?? 'Reference'))) ?>
                        </span>
                    </div>
                    <span class="heading-6 mono-num">1 <?= e($invCurr) ?> = <?= e(format_rate($r['issue_rate'] ?? null)) ?> <?= e($homeCurr) ?></span>
                    <span class="caption-4 text-muted">
                        Requested <span class="mono-num"><?= e((string) ($r['issue_date'] ?? '')) ?></span>
                    </span>
                    <span class="caption-4 text-muted">
                        Effective publication <span class="mono-num"><?= e((string) ($r['issue_effective_date'] ?? '')) ?></span>
                    </span>
                    <span class="caption-5 text-subtle"><?= e((string) ($r['issue_rate_source_label'] ?? '')) ?></span>
                    <?php if (!empty($r['is_weekend_issue_fallback'])): ?>
                        <span class="badge badge-brass caption-5">Prior business day fallback</span>
                    <?php endif; ?>
                </div>

                <div class="receipt-rate-card">
                    <div class="row-between">
                        <span class="title-4"><?= $isOpen ? 'Latest reference fixing' : 'Payment date fixing' ?></span>
                        <span class="badge <?= str_contains((string) ($r['paid_rate_source_badge'] ?? ''), 'Market') ? 'badge-brass' : 'badge-official' ?> caption-5">
                            <?= e(str_replace('-', ' ', (string) ($r['paid_rate_source_badge'] ?? 'Reference'))) ?>
                        </span>
                    </div>
                    <span class="heading-6 mono-num">1 <?= e($invCurr) ?> = <?= e(format_rate($r['paid_rate'] ?? null)) ?> <?= e($homeCurr) ?></span>
                    <span class="caption-4 text-muted">
                        Requested <span class="mono-num"><?= e((string) ($r['paid_date'] ?? '')) ?></span>
                    </span>
                    <span class="caption-4 text-muted">
                        Effective publication <span class="mono-num"><?= e((string) ($r['paid_effective_date'] ?? '')) ?></span>
                    </span>
                    <span class="caption-5 text-subtle"><?= e((string) ($r['paid_rate_source_label'] ?? '')) ?></span>
                    <?php if (!empty($r['is_weekend_paid_fallback'])): ?>
                        <span class="badge badge-brass caption-5">Prior business day fallback</span>
                    <?php endif; ?>
                </div>
            </section>

            <section class="receipt-bar-box" aria-label="Value proportion breakdown">
                <div class="row-between">
                    <h2 class="title-4">Drift and spread composition</h2>
                    <span class="caption-4 mono-num text-muted">Total vs issue <?= e($signedMoney($totalDrift, $homeCurr)) ?> (<?= e($signedPct($totalDriftPct)) ?>)</span>
                </div>
                <svg class="receipt-bar-svg" viewBox="0 0 <?= $svgWidth ?> 24" preserveAspectRatio="none" role="img" aria-label="Horizontal proportion of preserved principal, market currency drift, and processor spread">
                    <rect x="0" y="0" width="<?= $wBase ?>" height="24" rx="4" fill="#164E3B"/>
                    <?php if ($wDrift > 0): ?>
                        <rect x="<?= $wBase ?>" y="0" width="<?= $wDrift ?>" height="24" fill="<?= $marketDelta >= 0 ? '#146346' : '#A62C2B' ?>"/>
                    <?php endif; ?>
                    <?php if ($wSpread > 0): ?>
                        <rect x="<?= $wBase + $wDrift ?>" y="0" width="<?= $wSpread ?>" height="24" fill="#9A6700"/>
                    <?php endif; ?>
                </svg>
                <div class="receipt-legend caption-4">
                    <span class="legend-item"><span class="legend-swatch swatch-pine"></span>Preserved basis</span>
                    <span class="legend-item"><span class="legend-swatch <?= $marketDelta >= 0 ? 'swatch-pine' : 'swatch-danger' ?>"></span>Market drift <?= e($signedMoney($marketDelta, $homeCurr)) ?></span>
                    <?php if ($spreadAmount !== null): ?>
                        <span class="legend-item"><span class="legend-swatch swatch-brass"></span>Processor spread <?= e($signedMoney($spreadAmount, $homeCurr)) ?></span>
                    <?php endif; ?>
                </div>
            </section>

            <section class="receipt-dl" aria-label="Full ledger line breakdown">
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Official value at issue date</span>
                    <span class="body-4 mono-num"><?= e(number_format($issueExpected, 2, '.', ',')) ?> <?= e($homeCurr) ?></span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Official value at <?= $isOpen ? 'latest snapshot' : 'payment date' ?></span>
                    <span class="body-4 mono-num"><?= e(number_format($paidExpected, 2, '.', ',')) ?> <?= e($homeCurr) ?></span>
                </div>
                <div class="receipt-dl-row">
                    <span class="body-5 text-muted">Market FX drift</span>
                    <span class="body-4 mono-num <?= $marketDelta >= 0 ? 'text-success' : 'text-danger' ?>"><?= e($signedMoney($marketDelta, $homeCurr)) ?> (<?= e($signedPct($marketDeltaPct)) ?>)</span>
                </div>
                <?php if ($actualReceived !== null): ?>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Actual deposit received</span>
                        <span class="body-4 mono-num"><?= e(number_format($actualReceived, 2, '.', ',')) ?> <?= e($homeCurr) ?></span>
                    </div>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Bank and processor spread</span>
                        <span class="body-4 mono-num <?= $spreadAmount !== null && $spreadAmount < 0 ? 'text-brass' : 'text-success' ?>"><?= e($signedMoney($spreadAmount, $homeCurr)) ?> (<?= e($signedPct($spreadPct)) ?>)</span>
                    </div>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Effective net conversion rate</span>
                        <span class="body-4 mono-num">1 <?= e($invCurr) ?> = <?= e(format_rate($effectiveNet)) ?> <?= e($homeCurr) ?></span>
                    </div>
                    <?php if ($annualizedSpread !== null): ?>
                        <div class="receipt-dl-row">
                            <span class="body-5 text-muted">Annualized spread rate</span>
                            <span class="body-4 mono-num text-brass"><?= e($signedPct($annualizedSpread)) ?></span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
                <div class="receipt-dl-row">
                    <span class="body-4">Total change versus issue basis</span>
                    <span class="body-4 mono-num <?= $totalDrift >= 0 ? 'text-success' : 'text-danger' ?>"><?= e($signedMoney($totalDrift, $homeCurr)) ?> (<?= e($signedPct($totalDriftPct)) ?>)</span>
                </div>
            </section>

            <footer class="stack-sm">
                <div class="receipt-token-box">
                    <div class="row-between">
                        <span class="caption-4 text-muted">Verification token</span>
                        <span class="caption-5 text-subtle">Public read only snapshot</span>
                    </div>
                    <span class="caption-4 mono-num"><?= e((string) ($r['share_token'] ?? '')) ?></span>
                </div>
                <p class="caption-5 text-subtle">
                    Generated by RateDrift from publicly published central bank or composite reference data. No account email or private ledger notes are included in this public statement.
                </p>
            </footer>
        </article>
    </div>
</div>
