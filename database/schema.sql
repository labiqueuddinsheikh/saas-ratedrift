-- RateDrift — Production MySQL / MariaDB Schema
-- Target: MySQL 8.0+ / MariaDB 10.4+
-- Charset: utf8mb4 / utf8mb4_unicode_ci
-- Notes:
--   1. Fully idempotent (CREATE TABLE IF NOT EXISTS, INSERT IGNORE defaults).
--   2. Database-name agnostic — select target database before running.
--   3. ZERO dummy/sample business rows. Only structural app_settings defaults.
--   4. All DATETIME columns are stored in UTC (connection sets time_zone = '+00:00').

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 1. Users (optional lightweight workspace accounts)
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(191) NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `home_currency` CHAR(3) NOT NULL DEFAULT 'USD',
    `fiscal_start_month` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `preferred_source` VARCHAR(32) NOT NULL DEFAULT 'frankfurter',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Official & global FX rate cache (immutable historical dates + latest rates)
CREATE TABLE IF NOT EXISTS `fx_rates_cache` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source` VARCHAR(32) NOT NULL,
    `base_currency` CHAR(3) NOT NULL,
    `quote_currency` CHAR(3) NOT NULL,
    `rate_date` DATE NOT NULL,
    `effective_date` DATE NOT NULL,
    `rate` DECIMAL(20,10) NOT NULL,
    `is_immutable` TINYINT(1) NOT NULL DEFAULT 0,
    `fetched_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_fx_rates_source_pair_date` (`source`, `base_currency`, `quote_currency`, `rate_date`),
    KEY `idx_fx_rates_pair_date` (`base_currency`, `quote_currency`, `rate_date`),
    KEY `idx_fx_rates_source_fetched` (`source`, `fetched_at`),
    KEY `idx_fx_rates_effective_date` (`effective_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Supported currency catalog metadata (populated from live APIs)
CREATE TABLE IF NOT EXISTS `currencies_meta` (
    `code` CHAR(3) NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `is_ecb` TINYINT(1) NOT NULL DEFAULT 0,
    `source` VARCHAR(32) NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`code`),
    KEY `idx_currencies_meta_is_ecb` (`is_ecb`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Generic external API response cache (rate-limit protection & graceful fallback)
CREATE TABLE IF NOT EXISTS `api_cache` (
    `cache_key` VARCHAR(191) NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    `source` VARCHAR(40) NOT NULL DEFAULT 'unknown',
    `fetched_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NOT NULL,
    PRIMARY KEY (`cache_key`),
    KEY `idx_api_cache_expires_at` (`expires_at`),
    KEY `idx_api_cache_source_fetched` (`source`, `fetched_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. FX slippage audit receipts (shareable read-only snapshots)
CREATE TABLE IF NOT EXISTS `fx_audits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `session_key` VARCHAR(64) NULL,
    `share_token` VARCHAR(64) NOT NULL,
    `reference_label` VARCHAR(160) NULL,
    `invoice_amount` DECIMAL(18,4) NOT NULL,
    `invoice_currency` CHAR(3) NOT NULL,
    `home_currency` CHAR(3) NOT NULL,
    `issue_date` DATE NOT NULL,
    `paid_date` DATE NOT NULL,
    `is_open` TINYINT(1) NOT NULL DEFAULT 0,
    `issue_rate` DECIMAL(20,10) NOT NULL,
    `issue_rate_source` VARCHAR(32) NOT NULL,
    `issue_effective_date` DATE NOT NULL,
    `paid_rate` DECIMAL(20,10) NOT NULL,
    `paid_rate_source` VARCHAR(32) NOT NULL,
    `paid_effective_date` DATE NOT NULL,
    `expected_home_issue` DECIMAL(18,4) NOT NULL,
    `expected_home_paid` DECIMAL(18,4) NOT NULL,
    `actual_received_home` DECIMAL(18,4) NULL,
    `market_fx_delta` DECIMAL(18,4) NOT NULL,
    `processor_spread_amount` DECIMAL(18,4) NULL,
    `processor_spread_pct` DECIMAL(10,4) NULL,
    `is_public` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_fx_audits_share_token` (`share_token`),
    KEY `idx_fx_audits_user_created` (`user_id`, `created_at`),
    KEY `idx_fx_audits_session_created` (`session_key`, `created_at`),
    KEY `idx_fx_audits_pair_dates` (`invoice_currency`, `home_currency`, `issue_date`),
    KEY `idx_fx_audits_created_at` (`created_at`),
    CONSTRAINT `fk_fx_audits_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Multi-currency invoice & receipt audit ledger (strictly user/session scoped)
CREATE TABLE IF NOT EXISTS `invoice_ledger` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `session_key` VARCHAR(64) NULL,
    `invoice_number` VARCHAR(64) NOT NULL,
    `client_name` VARCHAR(160) NOT NULL,
    `client_vat_number` VARCHAR(40) NULL,
    `status` ENUM('open', 'paid', 'void') NOT NULL DEFAULT 'open',
    `invoice_amount` DECIMAL(18,4) NOT NULL,
    `invoice_currency` CHAR(3) NOT NULL,
    `home_currency` CHAR(3) NOT NULL,
    `issue_date` DATE NOT NULL,
    `due_date` DATE NULL,
    `paid_date` DATE NULL,
    `issue_rate` DECIMAL(20,10) NOT NULL,
    `issue_rate_source` VARCHAR(32) NOT NULL,
    `issue_effective_date` DATE NOT NULL,
    `paid_rate` DECIMAL(20,10) NULL,
    `paid_rate_source` VARCHAR(32) NULL,
    `paid_effective_date` DATE NULL,
    `expected_home_issue` DECIMAL(18,4) NOT NULL,
    `expected_home_paid` DECIMAL(18,4) NULL,
    `actual_received_home` DECIMAL(18,4) NULL,
    `market_fx_delta` DECIMAL(18,4) NULL,
    `processor_spread_amount` DECIMAL(18,4) NULL,
    `processor_spread_pct` DECIMAL(10,4) NULL,
    `notes` TEXT NULL,
    `share_token` VARCHAR(64) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_invoice_ledger_share_token` (`share_token`),
    KEY `idx_invoice_ledger_user_id` (`user_id`),
    KEY `idx_invoice_ledger_session_key` (`session_key`),
    KEY `idx_invoice_ledger_issue_date` (`issue_date`),
    KEY `idx_invoice_ledger_status` (`status`),
    KEY `idx_invoice_ledger_user_status_date` (`user_id`, `status`, `issue_date`),
    KEY `idx_invoice_ledger_session_status_date` (`session_key`, `status`, `issue_date`),
    KEY `idx_invoice_ledger_currencies` (`invoice_currency`, `home_currency`),
    CONSTRAINT `fk_invoice_ledger_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Saved target-rate watchlist alerts
CREATE TABLE IF NOT EXISTS `rate_alerts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `session_key` VARCHAR(64) NULL,
    `base_currency` CHAR(3) NOT NULL,
    `quote_currency` CHAR(3) NOT NULL,
    `direction` ENUM('above', 'below') NOT NULL,
    `target_rate` DECIMAL(20,10) NOT NULL,
    `last_checked_rate` DECIMAL(20,10) NULL,
    `last_checked_at` DATETIME NULL,
    `is_triggered` TINYINT(1) NOT NULL DEFAULT 0,
    `triggered_at` DATETIME NULL,
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rate_alerts_user_id` (`user_id`),
    KEY `idx_rate_alerts_session_key` (`session_key`),
    KEY `idx_rate_alerts_pair_triggered` (`base_currency`, `quote_currency`, `is_triggered`),
    CONSTRAINT `fk_rate_alerts_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. EU / UK client VAT verification log & 24h-7d audit cache
CREATE TABLE IF NOT EXISTS `vat_checks` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `session_key` VARCHAR(64) NULL,
    `country_code` CHAR(2) NOT NULL,
    `vat_number` VARCHAR(32) NOT NULL,
    `normalized_vat` VARCHAR(40) NOT NULL,
    `check_mode` ENUM('live_vies', 'fallback_vatcomply', 'checkvat', 'format_only') NOT NULL,
    `is_valid` TINYINT(1) NOT NULL DEFAULT 0,
    `format_valid` TINYINT(1) NOT NULL DEFAULT 0,
    `trader_name` VARCHAR(255) NULL,
    `trader_address` TEXT NULL,
    `consultation_number` VARCHAR(128) NULL,
    `raw_source` VARCHAR(64) NOT NULL,
    `checked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_vat_checks_normalized_vat` (`normalized_vat`),
    KEY `idx_vat_checks_expires_at` (`expires_at`),
    KEY `idx_vat_checks_user_id` (`user_id`),
    KEY `idx_vat_checks_session_key` (`session_key`),
    KEY `idx_vat_checks_normalized_expires` (`normalized_vat`, `expires_at`),
    CONSTRAINT `fk_vat_checks_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Upstream provider health & latency telemetry log
CREATE TABLE IF NOT EXISTS `source_health_log` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source` VARCHAR(32) NOT NULL,
    `endpoint_type` VARCHAR(40) NOT NULL,
    `http_status` SMALLINT UNSIGNED NULL,
    `latency_ms` INT UNSIGNED NULL,
    `latest_rate_date` DATE NULL,
    `status` ENUM('ok', 'degraded', 'error') NOT NULL,
    `error_message` VARCHAR(255) NULL,
    `checked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_source_health_source_checked` (`source`, `checked_at`),
    KEY `idx_source_health_status_checked` (`status`, `checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Application structural configuration settings
CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key` VARCHAR(80) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Structural defaults only (ZERO dummy user/business data)
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES
    ('default_home_currency', 'USD'),
    ('default_source_order', '["frankfurter","ecb_xml","vatcomply","cnb","fawazahmed0"]'),
    ('app_schema_version', '1.0.0');
