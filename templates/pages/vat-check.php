<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/partials/icons.php';

$history = is_array($vatHistory ?? null) ? $vatHistory : [];
$remaining = (int) ($checkvatRemaining ?? 0);

$formatMode = static function (string $mode): string {
    return match ($mode) {
        'live_vies' => 'EU VIES live',
        'fallback_vatcomply' => 'VATComply mirror',
        'checkvat' => 'CheckVAT live',
        'format_only' => 'Format only',
        'unavailable' => 'Unavailable',
        default => str_replace('_', ' ', $mode),
    };
};

$statusMeta = static function (string $status): array {
    return match ($status) {
        'valid' => ['label' => 'Valid', 'class' => 'badge-official'],
        'invalid' => ['label' => 'Invalid', 'class' => 'badge-danger'],
        'format_only' => ['label' => 'Format only', 'class' => 'badge-brass'],
        default => ['label' => 'Unavailable', 'class' => 'badge-neutral'],
    };
};
?>

<div class="page-shell">
    <div class="container">
        <header class="page-header page-header-row">
            <div class="page-header-copy">
                <span class="badge badge-official caption-3">Reverse charge evidence</span>
                <h1 class="heading-4">EU and UK client VAT check</h1>
                <p class="body-3 text-muted">
                    Validate EU member state VAT registrations live against official European Commission VIES and retain timestamped consultation identifiers.
                </p>
            </div>
            <div class="page-header-actions">
                <span class="badge badge-neutral caption-3 mono-num" id="vat-quota-badge">
                    CheckVAT fallback quota <?= $remaining ?> / 18 hourly
                </span>
            </div>
        </header>

        <section class="grid-2 mb-6">
            <div class="card stack-md">
                <div class="stack-sm">
                    <h2 class="title-2">Verify a VAT registration</h2>
                    <p class="caption-2 text-muted">Enter a two letter country prefix and registration number. Greece accepts either GR or EL.</p>
                </div>

                <form id="vat-form" class="stack-md" novalidate>
                    <div class="form-grid form-grid-2">
                        <div class="field">
                            <label class="field-label title-4" for="vat-country">
                                <span>Country hint</span>
                                <span class="caption-5 text-subtle">Optional</span>
                            </label>
                            <select class="control control-mono" id="vat-country" name="country_hint">
                                <option value="">Auto detect</option>
                                <option value="AT">AT · Austria</option>
                                <option value="BE">BE · Belgium</option>
                                <option value="BG">BG · Bulgaria</option>
                                <option value="CY">CY · Cyprus</option>
                                <option value="CZ">CZ · Czechia</option>
                                <option value="DE">DE · Germany</option>
                                <option value="DK">DK · Denmark</option>
                                <option value="EE">EE · Estonia</option>
                                <option value="EL">EL · Greece</option>
                                <option value="ES">ES · Spain</option>
                                <option value="FI">FI · Finland</option>
                                <option value="FR">FR · France</option>
                                <option value="GB">GB · United Kingdom</option>
                                <option value="HR">HR · Croatia</option>
                                <option value="HU">HU · Hungary</option>
                                <option value="IE">IE · Ireland</option>
                                <option value="IT">IT · Italy</option>
                                <option value="LT">LT · Lithuania</option>
                                <option value="LU">LU · Luxembourg</option>
                                <option value="LV">LV · Latvia</option>
                                <option value="MT">MT · Malta</option>
                                <option value="NL">NL · Netherlands</option>
                                <option value="PL">PL · Poland</option>
                                <option value="PT">PT · Portugal</option>
                                <option value="RO">RO · Romania</option>
                                <option value="SE">SE · Sweden</option>
                                <option value="SI">SI · Slovenia</option>
                                <option value="SK">SK · Slovakia</option>
                                <option value="XI">XI · Northern Ireland</option>
                            </select>
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="vat-number">VAT number</label>
                            <input
                                class="control control-mono"
                                id="vat-number"
                                name="vat_number"
                                type="text"
                                maxlength="32"
                                required
                                placeholder="IE6388047V or GB123456789"
                                autocomplete="off"
                            >
                        </div>
                    </div>

                    <label class="checkbox-row body-6" for="vat-force-refresh">
                        <input class="checkbox-input" id="vat-force-refresh" name="force_refresh" type="checkbox">
                        <span>Bypass 24 hour cache and query registry directly</span>
                    </label>

                    <div id="vat-form-error" class="banner banner-danger hidden" role="alert">
                        <?= rd_icon('x-circle', 18) ?>
                        <p class="body-6" id="vat-form-error-text"></p>
                    </div>

                    <button type="submit" class="btn btn-primary button-md" id="vat-submit-btn">
                        <?= rd_icon('shield-check', 18) ?>
                        <span>Verify VAT number</span>
                    </button>
                </form>

                <div class="banner banner-brass" role="note">
                    <?= rd_icon('info', 18) ?>
                    <p class="caption-2">
                        UK registrations starting with GB run format and modulus check digit verification only because HMRC lies outside the EU VIES registry.
                    </p>
                </div>
            </div>

            <div class="card stack-md" id="vat-result-card" aria-live="polite">
                <div class="empty-state empty-state-inner">
                    <?= rd_icon('shield-check', 32, 'text-accent') ?>
                    <div class="empty-copy">
                        <h2 class="heading-6">Ready for verification</h2>
                        <p class="body-6 text-muted">
                            Results display official active status, registered trader name, address, consultation identifier, and cache expiry timestamp. Public EC VIES checks omit a consultation ID unless a requester VAT number is supplied.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="table-card" aria-label="Workspace VAT verification history">
            <div class="table-card-head">
                <div class="stack-sm">
                    <h2 class="title-3">Verification history log</h2>
                    <p class="caption-2 text-muted">Strictly scoped to this browser session or signed in workspace.</p>
                </div>
                <span class="badge badge-neutral caption-4 mono-num" id="vat-history-count"><?= count($history) ?></span>
            </div>

            <div id="vat-history-mount">
                <?php if ($history !== []): ?>
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th class="title-4">VAT number</th>
                                    <th class="title-4">Status</th>
                                    <th class="title-4">Mode</th>
                                    <th class="title-4">Trader name</th>
                                    <th class="title-4">Consultation ID</th>
                                    <th class="title-4">Checked UTC</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($history as $item): ?>
                                    <?php $st = $statusMeta((string) ($item['status'] ?? '')); ?>
                                    <tr>
                                        <td class="body-4 mono-num"><?= e((string) $item['normalized_vat']) ?></td>
                                        <td><span class="badge <?= e($st['class']) ?> caption-4"><?= e($st['label']) ?></span></td>
                                        <td class="caption-4 text-muted"><?= e($formatMode((string) ($item['check_mode'] ?? ''))) ?></td>
                                        <td class="body-6"><?= e((string) ($item['trader_name'] ?? '—')) ?></td>
                                        <td class="caption-5 mono-num text-subtle"><?= e((string) ($item['consultation_number'] ?? '—')) ?></td>
                                        <td class="caption-5 mono-num text-subtle"><?= e((string) $item['checked_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state empty-state-inner">
                        <svg width="64" height="48" viewBox="0 0 64 48" fill="none" aria-hidden="true">
                            <rect x="4" y="6" width="56" height="36" rx="6" fill="#FAFAF6" stroke="#C6C6BA" stroke-width="1.5"/>
                            <line x1="12" y1="16" x2="36" y2="16" stroke="#8A8A7D" stroke-width="1.5" stroke-linecap="round"/>
                            <line x1="12" y1="24" x2="28" y2="24" stroke="#DEDED5" stroke-width="1.5" stroke-linecap="round"/>
                            <circle cx="48" cy="28" r="7" fill="#E8F0EC" stroke="#164E3B" stroke-width="1.5"/>
                            <polyline points="45 28 47.2 30.2 51.2 26" stroke="#164E3B" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <div class="empty-copy">
                            <h3 class="title-2">No VAT checks recorded yet</h3>
                            <p class="body-6 text-muted">Run a verification above to log timestamped reverse charge evidence inside this workspace.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>
