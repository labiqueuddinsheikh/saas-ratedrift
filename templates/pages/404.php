<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/partials/icons.php';
?>
<div class="page-shell">
    <div class="container">
        <section class="status-page-wrap card">
            <span class="badge badge-brass caption-3 mono-num">404</span>
            <h1 class="heading-4">That ledger sheet could not be found.</h1>
            <p class="body-3 text-muted">
                <?= e((string) ($notFoundMessage ?? 'The page or audit receipt link may have been removed, mistyped, or made private.')) ?>
            </p>
            <div class="row-wrap">
                <a class="btn btn-primary button-md" href="/">
                    <?= rd_icon('calculator', 18) ?>
                    <span>Open auditor</span>
                </a>
                <a class="btn btn-secondary button-md" href="/ledger">
                    <?= rd_icon('ledger', 18) ?>
                    <span>View ledger</span>
                </a>
            </div>
        </section>
    </div>
</div>
