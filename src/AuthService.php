<?php

declare(strict_types=1);

/**
 * Optional lightweight session-based workspace authentication & guest-preference service.
 * Migrates anonymous guest data cleanly upon signup/login inside a transaction.
 */
final class AuthService
{
    private const ALLOWED_SOURCES = ['frankfurter', 'ecb_xml', 'vatcomply', 'fawazahmed0'];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /**
     * Return current authenticated user safe profile (never exposes password_hash).
     *
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, email, name, home_currency, fiscal_start_month, preferred_source, created_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([(int) $_SESSION['user_id']]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            unset($_SESSION['user_id']);
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'name' => (string) $row['name'],
            'home_currency' => (string) $row['home_currency'],
            'fiscal_start_month' => (int) $row['fiscal_start_month'],
            'preferred_source' => (string) $row['preferred_source'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * Return active workspace preferences for either logged-in user or guest session.
     *
     * @return array{home_currency:string,fiscal_start_month:int,preferred_source:string,authenticated:bool}
     */
    public function preferences(): array
    {
        $user = $this->currentUser();
        if ($user !== null) {
            return [
                'home_currency' => $user['home_currency'],
                'fiscal_start_month' => $user['fiscal_start_month'],
                'preferred_source' => $user['preferred_source'],
                'authenticated' => true,
            ];
        }

        $guest = is_array($_SESSION['rd_guest_prefs'] ?? null) ? $_SESSION['rd_guest_prefs'] : [];
        $homeCurrency = normalize_currency((string) ($guest['home_currency'] ?? 'USD')) ?? 'USD';
        $fiscalMonth = max(1, min(12, (int) ($guest['fiscal_start_month'] ?? 1)));
        $source = (string) ($guest['preferred_source'] ?? 'frankfurter');
        if (!in_array($source, self::ALLOWED_SOURCES, true)) {
            $source = 'frankfurter';
        }

        return [
            'home_currency' => $homeCurrency,
            'fiscal_start_month' => $fiscalMonth,
            'preferred_source' => $source,
            'authenticated' => false,
        ];
    }

    /**
     * Register a new workspace account and migrate any current guest records.
     *
     * @return array{ok:bool,user?:array<string,mixed>,migrated?:array<string,int>,error?:string,code?:string,status?:int}
     */
    public function register(string $name, string $email, string $password, string $homeCurrency = 'USD'): array
    {
        $cleanName = trim($name);
        $cleanEmail = strtolower(trim($email));
        $currency = normalize_currency($homeCurrency) ?? 'USD';

        if (mb_strlen($cleanName) < 2 || mb_strlen($cleanName) > 120) {
            return ['ok' => false, 'error' => 'Name must be between 2 and 120 characters.', 'code' => 'validation_error', 'status' => 422];
        }

        if ($cleanEmail === '' || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false || mb_strlen($cleanEmail) > 191) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.', 'code' => 'validation_error', 'status' => 422];
        }

        if (strlen($password) < 8 || strlen($password) > 200) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters long.', 'code' => 'validation_error', 'status' => 422];
        }

        $check = $this->pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$cleanEmail]);
        if ($check->fetchColumn() !== false) {
            return ['ok' => false, 'error' => 'An account with this email already exists.', 'code' => 'email_exists', 'status' => 409];
        }

        $guestKey = isset($_SESSION['rd_guest_key']) && is_string($_SESSION['rd_guest_key'])
            ? $_SESSION['rd_guest_key']
            : null;
        $guestPrefs = is_array($_SESSION['rd_guest_prefs'] ?? null) ? $_SESSION['rd_guest_prefs'] : [];
        $fiscalMonth = max(1, min(12, (int) ($guestPrefs['fiscal_start_month'] ?? 1)));
        $prefSource = (string) ($guestPrefs['preferred_source'] ?? 'frankfurter');
        if (!in_array($prefSource, self::ALLOWED_SOURCES, true)) {
            $prefSource = 'frankfurter';
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (email, name, password_hash, home_currency, fiscal_start_month, preferred_source, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$cleanEmail, $cleanName, $hash, $currency, $fiscalMonth, $prefSource, utc_now()]);
            $userId = (int) $this->pdo->lastInsertId();

            $migrated = $guestKey !== null ? $this->migrateGuestData($guestKey, $userId) : [];
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            error_log('[RateDrift] Register failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to create workspace account.', 'code' => 'server_error', 'status' => 500];
        }

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        unset($_SESSION['rd_guest_key'], $_SESSION['rd_guest_prefs']);
        // Rotate CSRF token cleanly after auth privilege change.
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

        return [
            'ok' => true,
            'user' => $this->currentUser() ?? [],
            'migrated' => $migrated,
            'csrf_token' => $_SESSION['_csrf_token'],
        ];
    }

    /**
     * Authenticate an existing workspace account.
     *
     * @return array{ok:bool,user?:array<string,mixed>,migrated?:array<string,int>,error?:string,code?:string,status?:int}
     */
    public function login(string $email, string $password): array
    {
        $cleanEmail = strtolower(trim($email));
        if ($cleanEmail === '' || $password === '') {
            return ['ok' => false, 'error' => 'Email and password are required.', 'code' => 'validation_error', 'status' => 422];
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, email, name, password_hash, home_currency, fiscal_start_month, preferred_source, created_at
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([$cleanEmail]);
        $row = $stmt->fetch();

        if (!is_array($row) || !password_verify($password, (string) $row['password_hash'])) {
            return ['ok' => false, 'error' => 'Invalid email or password.', 'code' => 'invalid_credentials', 'status' => 401];
        }

        $userId = (int) $row['id'];
        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([$newHash, $userId]);
        }

        $guestKey = isset($_SESSION['rd_guest_key']) && is_string($_SESSION['rd_guest_key'])
            ? $_SESSION['rd_guest_key']
            : null;

        $migrated = [];
        if ($guestKey !== null) {
            $this->pdo->beginTransaction();
            try {
                $migrated = $this->migrateGuestData($guestKey, $userId);
                $this->pdo->commit();
            } catch (Throwable $e) {
                $this->pdo->rollBack();
                error_log('[RateDrift] Guest migration on login failed: ' . $e->getMessage());
                return ['ok' => false, 'error' => 'Could not complete workspace migration. Please try again.', 'code' => 'server_error', 'status' => 500];
            }
        }

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        unset($_SESSION['rd_guest_key'], $_SESSION['rd_guest_prefs']);
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

        return [
            'ok' => true,
            'user' => $this->currentUser() ?? [],
            'migrated' => $migrated,
            'csrf_token' => $_SESSION['_csrf_token'],
        ];
    }

    /**
     * Log out the current user and initialize a clean isolated guest session.
     */
    public function logout(): string
    {
        unset($_SESSION['user_id'], $_SESSION['rd_guest_prefs']);
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['rd_guest_key'] = bin2hex(random_bytes(32));
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

        return $_SESSION['_csrf_token'];
    }

    /**
     * Update user preferences (or guest session preferences when anonymous).
     *
     * @return array{ok:bool,preferences?:array<string,mixed>,error?:string,status?:int}
     */
    public function updateSettings(?string $homeCurrency, ?int $fiscalStartMonth, ?string $preferredSource): array
    {
        $current = $this->preferences();

        $newCurrency = $homeCurrency !== null && trim($homeCurrency) !== ''
            ? normalize_currency($homeCurrency)
            : $current['home_currency'];
        if ($newCurrency === null) {
            return ['ok' => false, 'error' => 'Invalid 3-letter ISO currency code.', 'status' => 422];
        }

        $newMonth = $fiscalStartMonth !== null ? (int) $fiscalStartMonth : $current['fiscal_start_month'];
        if ($newMonth < 1 || $newMonth > 12) {
            return ['ok' => false, 'error' => 'Fiscal year start month must be between 1 and 12.', 'status' => 422];
        }

        $newSource = $preferredSource !== null && trim($preferredSource) !== ''
            ? strtolower(trim($preferredSource))
            : $current['preferred_source'];
        if (!in_array($newSource, self::ALLOWED_SOURCES, true)) {
            return ['ok' => false, 'error' => 'Unsupported preferred FX source.', 'status' => 422];
        }

        if (!empty($_SESSION['user_id'])) {
            $stmt = $this->pdo->prepare(
                'UPDATE users SET home_currency = ?, fiscal_start_month = ?, preferred_source = ? WHERE id = ?'
            );
            $stmt->execute([$newCurrency, $newMonth, $newSource, (int) $_SESSION['user_id']]);
        } else {
            $_SESSION['rd_guest_prefs'] = [
                'home_currency' => $newCurrency,
                'fiscal_start_month' => $newMonth,
                'preferred_source' => $newSource,
            ];
        }

        return [
            'ok' => true,
            'preferences' => $this->preferences(),
        ];
    }

    /**
     * Move guest-scoped records into a newly registered/authenticated user workspace.
     *
     * @return array<string, int>
     */
    private function migrateGuestData(string $guestKey, int $userId): array
    {
        $counts = [];
        foreach (['invoice_ledger', 'rate_alerts', 'vat_checks', 'fx_audits'] as $table) {
            $stmt = $this->pdo->prepare(
                sprintf('UPDATE %s SET user_id = ?, session_key = NULL WHERE user_id IS NULL AND session_key = ?', $table)
            );
            $stmt->execute([$userId, $guestKey]);
            $counts[$table] = $stmt->rowCount();
        }
        return $counts;
    }
}
