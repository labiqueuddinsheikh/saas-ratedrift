<?php

declare(strict_types=1);
?>
<div class="page-shell">
    <div class="container">
        <article class="legal-wrap card">
            <header class="stack-sm">
                <span class="badge badge-neutral caption-3">Privacy notice</span>
                <h1 class="heading-4">Privacy policy</h1>
                <p class="body-3 text-muted">How RateDrift handles workspace sessions, invoice records, and public share links.</p>
            </header>

            <section class="legal-section">
                <h2 class="heading-6">Owner scoped workspace storage</h2>
                <p class="body-3 text-muted">Invoice entries, rate alerts, and VAT check history stay strictly scoped to your signed in account or your isolated HttpOnly guest session cookie. Visitors cannot view another visitor's ledger rows, alert targets, or private verification logs.</p>
            </section>

            <section class="legal-section">
                <h2 class="heading-6">Public shareable receipt links</h2>
                <p class="body-3 text-muted">When you save and create a share receipt, RateDrift generates a random cryptographic token under the receipt path. Shared receipts display only the invoice currency, amounts, official central bank exchange rates, effective publication dates, and spread math. Account emails and private ledger notes are never exposed on public receipts.</p>
            </section>

            <section class="legal-section">
                <h2 class="heading-6">Cookies and security headers</h2>
                <p class="body-3 text-muted">RateDrift uses a single first party session cookie configured with HttpOnly and SameSite Lax protections strictly for workspace isolation, preferences, and request forgery verification. No third party advertising trackers or analytics scripts are loaded.</p>
            </section>

            <section class="legal-section">
                <h2 class="heading-6">Public upstream requests</h2>
                <p class="body-3 text-muted">Exchange rate lookups transmit only currency codes and calendar dates to Frankfurter, ECB, VATComply, Czech National Bank, or fawazahmed0. VAT checks transmit only the entered VAT identifier to European Commission VIES, VATComply, or CheckVAT. Your personal account identity is never sent upstream.</p>
            </section>

            <div class="row-wrap">
                <a class="btn btn-secondary button-sm" href="/">Return to auditor</a>
                <a class="btn btn-ghost button-sm" href="/terms">Read terms of service</a>
            </div>
        </article>
    </div>
</div>
