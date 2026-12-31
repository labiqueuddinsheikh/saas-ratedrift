<?php

declare(strict_types=1);
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Server error | RateDrift</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <main class="page-shell">
        <div class="container">
            <section class="status-page-wrap card">
                <img class="brand-logo" src="/assets/img/logo.svg" alt="RateDrift" width="132" height="42">
                <span class="badge badge-danger caption-3 mono-num">500</span>
                <h1 class="heading-4">Unable to complete this request.</h1>
                <p class="body-3 text-muted">
                    <?= htmlspecialchars((string) ($errorMessage ?? 'An unexpected server issue occurred. Return to the auditor and try again.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                </p>
                <div class="row-wrap">
                    <a class="btn btn-primary button-md" href="/">Return to auditor</a>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
