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
?>

<div class="page-shell">
    <div class="container">
        <div class="auth-wrap stack-lg">
            <?php if (!empty($currentUser)): ?>
                <section class="card stack-md">
                    <span class="badge badge-official caption-3">Signed in</span>
                    <h1 class="heading-4"><?= e((string) $currentUser['name']) ?></h1>
                    <p class="body-3 text-muted mono-num"><?= e((string) $currentUser['email']) ?></p>
                    <p class="body-6 text-muted">Your invoice ledger, rate alerts, and VAT check history sync securely with this account.</p>
                    <div class="row-wrap">
                        <a class="btn btn-primary button-sm" href="/ledger">Open ledger</a>
                        <a class="btn btn-secondary button-sm" href="/settings">Workspace settings</a>
                    </div>
                </section>
            <?php else: ?>
                <div class="stack-sm">
                    <span class="badge badge-neutral caption-3">Optional workspace</span>
                    <h1 class="heading-4">Sync your ledger across devices</h1>
                    <p class="body-3 text-muted">
                        Guest audits, invoice entries, watchlist alerts, and VAT checks created in this browser transfer cleanly into your new workspace when you register.
                    </p>
                </div>

                <section class="card stack-md">
                    <div class="tabs" role="tablist" aria-label="Account mode">
                        <button type="button" class="tab-btn button-sm is-active" role="tab" id="tab-signin" aria-selected="true" aria-controls="panel-signin">Sign in</button>
                        <button type="button" class="tab-btn button-sm" role="tab" id="tab-register" aria-selected="false" aria-controls="panel-register">Create workspace</button>
                    </div>

                    <div id="auth-error" class="banner banner-danger hidden" role="alert">
                        <?= rd_icon('x-circle', 18) ?>
                        <p class="body-6" id="auth-error-text"></p>
                    </div>

                    <form id="panel-signin" class="stack-md" role="tabpanel" aria-labelledby="tab-signin" novalidate>
                        <div class="field">
                            <label class="field-label title-4" for="login-email">Email address</label>
                            <input class="control" id="login-email" name="email" type="email" autocomplete="email" required placeholder="you@studio.example">
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="login-password">Password</label>
                            <input class="control" id="login-password" name="password" type="password" autocomplete="current-password" required placeholder="Enter your password">
                        </div>

                        <button type="submit" class="btn btn-primary button-md btn-block" id="login-submit-btn">
                            <?= rd_icon('lock', 18) ?>
                            <span>Sign in</span>
                        </button>
                    </form>

                    <form id="panel-register" class="stack-md hidden" role="tabpanel" aria-labelledby="tab-register" novalidate>
                        <div class="field">
                            <label class="field-label title-4" for="reg-name">Full name</label>
                            <input class="control" id="reg-name" name="name" type="text" maxlength="120" autocomplete="name" required placeholder="Nadia Malik">
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="reg-email">Email address</label>
                            <input class="control" id="reg-email" name="email" type="email" autocomplete="email" required placeholder="you@studio.example">
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="reg-password">
                                <span>Password</span>
                                <span class="caption-5 text-subtle">Minimum 8 characters</span>
                            </label>
                            <input class="control" id="reg-password" name="password" type="password" minlength="8" autocomplete="new-password" required placeholder="Choose a strong password">
                        </div>

                        <div class="field">
                            <label class="field-label title-4" for="reg-home-currency">Default home currency</label>
                            <select class="control control-mono" id="reg-home-currency" name="home_currency">
                                <?php foreach ($ecbList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"<?= $code === 'USD' ? ' selected' : '' ?>><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                <?php endforeach; ?>
                                <?php foreach ($globalList as $c): $code = strtoupper((string) $c['code']); ?>
                                    <option value="<?= e($code) ?>"><?= e($code) ?> · <?= e((string) $c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary button-md btn-block" id="reg-submit-btn">
                            <?= rd_icon('user', 18) ?>
                            <span>Create workspace</span>
                        </button>
                    </form>

                    <p class="caption-5 text-subtle text-center">
                        Auditing rates and checking VAT always stay open without an account.
                    </p>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
