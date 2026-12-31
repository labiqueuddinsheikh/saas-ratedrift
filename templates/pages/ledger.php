<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/partials/icons.php';

$allCurrencies = is_array($currencies ?? null) ? $currencies : [];
$homeDefault = strtoupper((string) ($defaultHome ?? 'USD'));
$defaultInvoiceCurrency = $homeDefault === 'EUR' ? 'USD' : 'EUR';
$currentYear = (int) gmdate('Y');
$todayIso = gmdate('Y-m-d');

$ecbList = [];
$globalList = [];
foreach ($allCurrencies as $c) {
    if (!empty($c['is_ecb'])) {
        $ecbList[] = $c;
    } else {
        $globalList[] = $c;
    }
}
?>

<div class="page-shell">
    <div class="container">
        <header class="page-header page-header-row">
            <div class="page-header-copy">
                <span class="badge badge-official caption-3">Tax period audit trail</span>
                <h1 class="heading-4">Multi currency invoice ledger</h1>
                <p class="body-3 text-muted">
                    Track open and settled invoices pinned to official central bank issue and payment rates. All figures are recomputed server side on every save.
                </p>
            </div>
            <div class="page-header-actions">
                <a class="btn btn-secondary button-sm" id="ledger-export-btn" href="/api/ledger/export">
                    <?= rd_icon('download', 16) ?>
                    <span>Export CSV</span>
                </a>
                <button type="button" class="btn btn-primary button-sm" id="ledger-add-btn">
                    <?= rd_icon('plus', 16) ?>
                    <span>Record invoice</span>
                </button>
            </div>
        </header>

        <section class="kpi-grid kpi-grid-5" aria-label="Ledger rollup totals" id="ledger-kpis">
            <div class="kpi-card">
                <span class="caption-4 text-muted">Total invoiced basis</span>
                <span class="heading-6 mono-num" id="kpi-total-basis">—</span>
                <span class="caption-5 text-subtle" id="kpi-count-note">Loading records</span>
            </div>
            <div class="kpi-card">
                <span class="caption-4 text-muted">Realized FX drift</span>
                <span class="heading-6 mono-num" id="kpi-realized-drift">—</span>
                <span class="caption-5 text-subtle">Settled invoices</span>
            </div>
            <div class="kpi-card">
                <span class="caption-4 text-muted">Total spreads paid</span>
                <span class="heading-6 mono-num" id="kpi-total-spread">—</span>
                <span class="caption-5 text-subtle">Versus official rate</span>
            </div>
            <div class="kpi-card">
                <span class="caption-4 text-muted">Average spread</span>
                <span class="heading-6 mono-num" id="kpi-avg-spread">—</span>
                <span class="caption-5 text-subtle">Across payouts</span>
            </div>
            <div class="kpi-card">
                <span class="caption-4 text-muted">Open mark to market</span>
                <span class="heading-6 mono-num" id="kpi-open-mtm">—</span>
                <span class="caption-5 text-subtle">Unpaid receivables</span>
            </div>
        </section>

        <div id="ledger-mixed-warning" class="banner banner-brass mb-4 hidden" role="status">
            <?= rd_icon('warning', 18) ?>
            <p class="body-6">Ledger rows span multiple home currencies. Filter by currency before using rolled up totals for tax filing.</p>
        </div>

        <form class="filter-bar" id="ledger-filter-form" aria-label="Filter invoices">
            <div class="filter-controls">
                <div class="field filter-field">
                    <label class="field-label title-5" for="filter-year">Year</label>
                    <select class="control control-mono" id="filter-year" name="year">
                        <option value="">All years</option>
                        <?php for ($y = $currentYear; $y >= $currentYear - 4; $y--): ?>
                            <option value="<?= $y ?>"><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="field filter-field">
                    <label class="field-label title-5" for="filter-quarter">Quarter</label>
                    <select class="control" id="filter-quarter" name="quarter">
                        <option value="">All quarters</option>
                        <option value="1">Q1 (Jan to Mar)</option>
                        <option value="2">Q2 (Apr to Jun)</option>
                        <option value="3">Q3 (Jul to Sep)</option>
                        <option value="4">Q4 (Oct to Dec)</option>
                    </select>
                </div>

                <div class="field filter-field">
                    <label class="field-label title-5" for="filter-status">Status</label>
                    <select class="control" id="filter-status" name="status">
                        <option value="">All statuses</option>
                        <option value="open">Open</option>
                        <option value="paid">Paid</option>
                        <option value="void">Void</option>
                    </select>
                </div>

                <div class="field filter-field">
                    <label class="field-label title-5" for="filter-currency">Currency</label>
                    <select class="control control-mono" id="filter-currency" name="currency">
                        <option value="">All currencies</option>
                        <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                            <option value="<?= e($code) ?>"><?= e($code) ?></option>
                        <?php endforeach; ?>
                        <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                            <option value="<?= e($code) ?>"><?= e($code) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <button type="button" class="btn btn-ghost button-sm" id="ledger-reset-filters">Clear filters</button>
        </form>

        <div id="ledger-error" class="banner banner-danger mb-4 hidden" role="alert">
            <?= rd_icon('x-circle', 18) ?>
            <p class="body-6" id="ledger-error-text"></p>
        </div>

        <section class="table-card" aria-label="Invoice audit table">
            <div class="table-card-head">
                <h2 class="title-3">Recorded entries</h2>
                <span class="caption-4 text-subtle mono-num" id="ledger-table-meta">Loading</span>
            </div>

            <div id="ledger-content-mount">
                <div class="stack-md card card-compact">
                    <div class="skeleton skeleton-line"></div>
                    <div class="skeleton skeleton-box"></div>
                    <div class="skeleton skeleton-box"></div>
                </div>
            </div>
        </section>
    </div>
</div>

<!-- Create / Edit Invoice Modal -->
<div class="modal-backdrop" id="invoice-modal" role="dialog" aria-modal="true" aria-labelledby="invoice-modal-title" aria-hidden="true">
    <div class="modal-sheet">
        <div class="modal-head">
            <h2 class="heading-5" id="invoice-modal-title">Record invoice</h2>
            <button type="button" class="btn btn-ghost btn-icon-sm" data-modal-close="invoice-modal" aria-label="Close modal">
                <?= rd_icon('close', 18) ?>
            </button>
        </div>

        <form id="invoice-form" class="stack-md" novalidate>
            <input type="hidden" id="inv-id" value="">

            <div class="form-grid form-grid-2">
                <div class="field">
                    <label class="field-label title-4" for="inv-number">Invoice number</label>
                    <input class="control control-mono" id="inv-number" name="invoice_number" type="text" maxlength="64" required placeholder="INV 2026 042">
                </div>

                <div class="field">
                    <label class="field-label title-4" for="inv-status">Status</label>
                    <select class="control" id="inv-status" name="status">
                        <option value="open">Open</option>
                        <option value="paid">Paid</option>
                        <option value="void">Void</option>
                    </select>
                </div>
            </div>

            <div class="form-grid form-grid-2">
                <div class="field">
                    <label class="field-label title-4" for="inv-client">Client name</label>
                    <input class="control" id="inv-client" name="client_name" type="text" maxlength="160" required placeholder="Northwind GmbH">
                </div>

                <div class="field">
                    <label class="field-label title-4" for="inv-vat">
                        <span>Client VAT</span>
                        <span class="caption-5 text-subtle">Optional</span>
                    </label>
                    <input class="control control-mono" id="inv-vat" name="client_vat_number" type="text" maxlength="40" placeholder="DE123456789">
                </div>
            </div>

            <div class="form-grid form-grid-3">
                <div class="field">
                    <label class="field-label title-4" for="inv-amount">Invoice amount</label>
                    <input class="control control-mono" id="inv-amount" name="invoice_amount" type="number" step="0.01" min="0.01" required placeholder="4000.00">
                </div>

                <div class="field">
                    <label class="field-label title-4" for="inv-currency">Invoice currency</label>
                    <select class="control control-mono" id="inv-currency" name="invoice_currency" required>
                        <?php if ($ecbList !== []): ?>
                            <optgroup label="Official ECB currencies">
                                <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === $defaultInvoiceCurrency ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($globalList !== []): ?>
                            <optgroup label="Global market currencies">
                                <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === $defaultInvoiceCurrency ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="field">
                    <label class="field-label title-4" for="inv-home-currency">Home currency</label>
                    <select class="control control-mono" id="inv-home-currency" name="home_currency" required>
                        <?php if ($ecbList !== []): ?>
                            <optgroup label="Official ECB currencies">
                                <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === $homeDefault ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($globalList !== []): ?>
                            <optgroup label="Global market currencies">
                                <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === $homeDefault ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div class="form-grid form-grid-2">
                <div class="field">
                    <label class="field-label title-4" for="inv-issue-date">Issue date</label>
                    <input class="control control-mono" id="inv-issue-date" name="issue_date" type="date" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
                </div>

                <div class="field">
                    <label class="field-label title-4" for="inv-due-date">
                        <span>Due date</span>
                        <span class="caption-5 text-subtle">Optional</span>
                    </label>
                    <input class="control control-mono" id="inv-due-date" name="due_date" type="date">
                </div>
            </div>

            <div class="form-grid form-grid-2" id="inv-paid-fields">
                <div class="field">
                    <label class="field-label title-4" for="inv-paid-date">Payment date</label>
                    <input class="control control-mono" id="inv-paid-date" name="paid_date" type="date" max="<?= e($todayIso) ?>">
                </div>

                <div class="field">
                    <label class="field-label title-4" for="inv-actual">
                        <span>Actual received</span>
                        <span class="caption-5 text-subtle">Home currency</span>
                    </label>
                    <input class="control control-mono" id="inv-actual" name="actual_received_home" type="number" step="0.01" min="0" placeholder="Optional payout">
                </div>
            </div>

            <div class="field">
                <label class="field-label title-4" for="inv-notes">
                    <span>Private notes</span>
                    <span class="caption-5 text-subtle">Never shared publicly</span>
                </label>
                <textarea class="control control-textarea" id="inv-notes" name="notes" maxlength="2000" placeholder="Payment rail details or tax reference"></textarea>
            </div>

            <label class="checkbox-row body-6" for="inv-create-receipt">
                <input class="checkbox-input" id="inv-create-receipt" name="create_receipt" type="checkbox">
                <span>Generate a shareable public receipt link</span>
            </label>

            <div id="inv-form-error" class="banner banner-danger hidden" role="alert">
                <?= rd_icon('x-circle', 18) ?>
                <p class="body-6" id="inv-form-error-text"></p>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-secondary button-sm" data-modal-close="invoice-modal">Cancel</button>
                <button type="submit" class="btn btn-primary button-sm" id="inv-submit-btn">Save invoice</button>
            </div>
        </form>
    </div>
</div>

<!-- Mark Paid Modal -->
<div class="modal-backdrop" id="mark-paid-modal" role="dialog" aria-modal="true" aria-labelledby="mark-paid-title" aria-hidden="true">
    <div class="modal-sheet modal-sheet-sm">
        <div class="modal-head">
            <h2 class="heading-5" id="mark-paid-title">Mark invoice paid</h2>
            <button type="button" class="btn btn-ghost btn-icon-sm" data-modal-close="mark-paid-modal" aria-label="Close modal">
                <?= rd_icon('close', 18) ?>
            </button>
        </div>

        <form id="mark-paid-form" class="stack-md" novalidate>
            <input type="hidden" id="mp-id" value="">
            <p class="body-6 text-muted" id="mp-summary"></p>

            <div class="field">
                <label class="field-label title-4" for="mp-paid-date">Payment date</label>
                <input class="control control-mono" id="mp-paid-date" name="paid_date" type="date" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
            </div>

            <div class="field">
                <label class="field-label title-4" for="mp-actual">
                    <span>Actual received</span>
                    <span class="caption-5 text-subtle" id="mp-home-label">Home currency</span>
                </label>
                <input class="control control-mono" id="mp-actual" name="actual_received_home" type="number" step="0.01" min="0" placeholder="Optional net deposit">
            </div>

            <div id="mp-error" class="banner banner-danger hidden" role="alert">
                <?= rd_icon('x-circle', 18) ?>
                <p class="body-6" id="mp-error-text"></p>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-secondary button-sm" data-modal-close="mark-paid-modal">Cancel</button>
                <button type="submit" class="btn btn-primary button-sm" id="mp-submit-btn">Confirm payment</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal-backdrop" id="delete-modal" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title" aria-hidden="true">
    <div class="modal-sheet modal-sheet-sm">
        <div class="modal-head">
            <h2 class="heading-5" id="delete-modal-title">Remove invoice</h2>
            <button type="button" class="btn btn-ghost btn-icon-sm" data-modal-close="delete-modal" aria-label="Close modal">
                <?= rd_icon('close', 18) ?>
            </button>
        </div>

        <p class="body-3 text-muted" id="delete-modal-copy">Remove this invoice entry from your workspace ledger. This action cannot be undone.</p>

        <div class="modal-foot">
            <button type="button" class="btn btn-secondary button-sm" data-modal-close="delete-modal">Keep entry</button>
            <button type="button" class="btn btn-danger button-sm" id="delete-confirm-btn">Delete invoice</button>
        </div>
    </div>
</div>
