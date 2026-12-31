<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/partials/icons.php';

$prefs = is_array($preferences ?? null) ? $preferences : [];
$fresh = is_array($freshness ?? null) ? $freshness : [];
$allCurrencies = is_array($currencies ?? null) ? $currencies : [];
$homeCurr = strtoupper((string) ($prefs['home_currency'] ?? 'USD'));
$fiscalMonth = (int) ($prefs['fiscal_start_month'] ?? 1);
$prefSource = (string) ($prefs['preferred_source'] ?? 'frankfurter');

$months = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];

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
                <span class="badge badge-neutral caption-3">Workspace preferences</span>
                <h1 class="heading-4">Settings and data freshness</h1>
                <p class="body-3 text-muted">
                    Configure your default reporting currency, fiscal year start month, preferred central bank source order, and cache refresh controls.
                </p>
            </div>
            <div class="page-header-actions">
                <?php if (!empty($currentUser)): ?>
                    <button type="button" class="btn btn-danger-outline button-sm" id="logout-btn">Sign out</button>
                <?php else: ?>
                    <a class="btn btn-secondary button-sm" href="/auth">
                        <?= rd_icon('user', 16) ?>
                        <span>Sign in or register</span>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <div class="grid-2">
            <section class="card stack-md">
                <div class="stack-sm">
                    <h2 class="title-2">Audit defaults</h2>
                    <p class="caption-2 text-muted">
                        <?= !empty($currentUser)
                            ? 'Changes persist directly to your signed in account.'
                            : 'Changes persist in your HttpOnly browser session.' ?>
                    </p>
                </div>

                <form id="settings-form" class="stack-md" novalidate>
                    <div class="field">
                        <label class="field-label title-4" for="pref-home-currency">Home currency</label>
                        <select class="control control-mono" id="pref-home-currency" name="home_currency" required>
                            <?php if ($ecbList !== []): ?>
                                <optgroup label="Official ECB currencies">
                                    <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                        <option value="<?= e($code) ?>"<?= $code === $homeCurr ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <?php if ($globalList !== []): ?>
                                <optgroup label="Global market currencies">
                                    <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                        <option value="<?= e($code) ?>"<?= $code === $homeCurr ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="pref-fiscal-month">Fiscal year start month</label>
                        <select class="control" id="pref-fiscal-month" name="fiscal_start_month" required>
                            <?php foreach ($months as $num => $name): ?>
                                <option value="<?= $num ?>"<?= $num === $fiscalMonth ? ' selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label class="field-label title-4" for="pref-source">Preferred central bank source</label>
                        <select class="control" id="pref-source" name="preferred_source" required>
                            <option value="frankfurter"<?= $prefSource === 'frankfurter' ? ' selected' : '' ?>>Frankfurter (ECB official fixing)</option>
                            <option value="ecb_xml"<?= $prefSource === 'ecb_xml' ? ' selected' : '' ?>>European Central Bank direct XML</option>
                            <option value="vatcomply"<?= $prefSource === 'vatcomply' ? ' selected' : '' ?>>VATComply independent ECB mirror</option>
                            <option value="fawazahmed0"<?= $prefSource === 'fawazahmed0' ? ' selected' : '' ?>>fawazahmed0 global market composite</option>
                        </select>
                    </div>

                    <div id="settings-error" class="banner banner-danger hidden" role="alert">
                        <?= rd_icon('x-circle', 18) ?>
                        <p class="body-6" id="settings-error-text"></p>
                    </div>

                    <div id="settings-success" class="banner banner-success hidden" role="status">
                        <?= rd_icon('check-circle', 18) ?>
                        <p class="body-6" id="settings-success-text"></p>
                    </div>

                    <button type="submit" class="btn btn-primary button-md" id="settings-save-btn">Save preferences</button>
                </form>
            </section>

            <section class="card stack-md">
                <div class="row-between">
                    <div class="stack-sm">
                        <h2 class="title-2">Live cache freshness</h2>
                        <p class="caption-2 text-muted">Immutable historical rates stay cached permanently after publication.</p>
                    </div>
                    <button type="button" class="btn btn-secondary button-sm" id="settings-refresh-btn">
                        <?= rd_icon('refresh', 16) ?>
                        <span>Refresh live rates</span>
                    </button>
                </div>

                <div class="receipt-dl" id="freshness-dl">
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Latest effective rate date</span>
                        <span class="body-4 mono-num" id="fresh-latest-date"><?= e((string) ($fresh['latest_effective_date'] ?? 'Not fetched yet')) ?></span>
                    </div>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Last fetched UTC</span>
                        <span class="body-4 mono-num" id="fresh-last-fetched"><?= e((string) ($fresh['last_fetched_at'] ?? '—')) ?></span>
                    </div>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Total cached rate rows</span>
                        <span class="body-4 mono-num" id="fresh-total-rows"><?= (int) ($fresh['total_cached_rates'] ?? 0) ?></span>
                    </div>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Immutable historical rows</span>
                        <span class="body-4 mono-num" id="fresh-immutable-rows"><?= (int) ($fresh['immutable_historical_rows'] ?? 0) ?></span>
                    </div>
                    <div class="receipt-dl-row">
                        <span class="body-5 text-muted">Currencies cataloged</span>
                        <span class="body-4 mono-num" id="fresh-currencies"><?= (int) ($fresh['total_currencies'] ?? 0) ?> (<?= (int) ($fresh['ecb_currencies'] ?? 0) ?> official ECB)</span>
                    </div>
                </div>

                <?php if (!empty($currentUser)): ?>
                    <div class="banner banner-success" role="status">
                        <?= rd_icon('user', 18) ?>
                        <p class="body-6">Signed in as <strong><?= e((string) $currentUser['name']) ?></strong> (<span class="mono-num"><?= e((string) $currentUser['email']) ?></span>).</p>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
