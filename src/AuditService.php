<?php

declare(strict_types=1);

/**
 * Shareable FX Audit Receipt persistence & retrieval service.
 */
final class AuditService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /**
     * Save a verified audit snapshot and return its public share token + formatted record.
     *
     * @param array<string, mixed> $calc Output from AuditCalculator::calculate()
     * @param array<string, mixed> $issueRateMeta Output from FxRateService::getRate()
     * @param array<string, mixed> $paidRateMeta Output from FxRateService::getRate()
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>
     */
    public function saveAudit(
        array $calc,
        array $issueRateMeta,
        array $paidRateMeta,
        array $scope,
        ?string $referenceLabel = null,
        bool $isPublic = true
    ): array {
        $shareToken = random_hex_token(16); // 32 lowercase hex chars
        $label = $referenceLabel !== null && trim($referenceLabel) !== ''
            ? mb_substr(trim($referenceLabel), 0, 160)
            : null;
        $createdAt = utc_now();

        $stmt = $this->pdo->prepare(
            'INSERT INTO fx_audits (
                user_id, session_key, share_token, reference_label,
                invoice_amount, invoice_currency, home_currency,
                issue_date, paid_date, is_open,
                issue_rate, issue_rate_source, issue_effective_date,
                paid_rate, paid_rate_source, paid_effective_date,
                expected_home_issue, expected_home_paid, actual_received_home,
                market_fx_delta, processor_spread_amount, processor_spread_pct,
                is_public, created_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $scope['user_id'],
            $scope['session_key'],
            $shareToken,
            $label,
            number_format((float) $calc['invoice_amount'], 4, '.', ''),
            $calc['invoice_currency'],
            $calc['home_currency'],
            $calc['issue_date'],
            $calc['paid_date'],
            !empty($calc['is_open']) ? 1 : 0,
            number_format((float) $calc['issue_rate'], 10, '.', ''),
            (string) ($issueRateMeta['source'] ?? 'frankfurter'),
            (string) ($issueRateMeta['effective_date'] ?? $calc['issue_date']),
            number_format((float) $calc['paid_rate'], 10, '.', ''),
            (string) ($paidRateMeta['source'] ?? 'frankfurter'),
            (string) ($paidRateMeta['effective_date'] ?? $calc['paid_date']),
            number_format((float) $calc['expected_home_issue'], 4, '.', ''),
            number_format((float) $calc['expected_home_paid'], 4, '.', ''),
            $calc['actual_received_home'] !== null ? number_format((float) $calc['actual_received_home'], 4, '.', '') : null,
            number_format((float) $calc['market_fx_delta'], 4, '.', ''),
            $calc['processor_spread_amount'] !== null ? number_format((float) $calc['processor_spread_amount'], 4, '.', '') : null,
            $calc['processor_spread_pct'] !== null ? number_format((float) $calc['processor_spread_pct'], 4, '.', '') : null,
            $isPublic ? 1 : 0,
            $createdAt,
        ]);

        return $this->getPublicByToken($shareToken) ?? [];
    }

    /**
     * Fetch a public shareable FX audit receipt by strict hex token.
     * Exposes ONLY non-sensitive audit snapshot fields (never user_id, session_key, or email).
     *
     * @return array<string, mixed>|null
     */
    public function getPublicByToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32,64}$/', $token) !== 1) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT share_token, reference_label, invoice_amount, invoice_currency, home_currency,
                    issue_date, paid_date, is_open,
                    issue_rate, issue_rate_source, issue_effective_date,
                    paid_rate, paid_rate_source, paid_effective_date,
                    expected_home_issue, expected_home_paid, actual_received_home,
                    market_fx_delta, processor_spread_amount, processor_spread_pct,
                    is_public, created_at
             FROM fx_audits
             WHERE share_token = ? AND is_public = 1
             LIMIT 1'
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        $recalc = AuditCalculator::calculate(
            (float) $row['invoice_amount'],
            (string) $row['invoice_currency'],
            (string) $row['home_currency'],
            (string) $row['issue_date'],
            (string) $row['paid_date'],
            (float) $row['issue_rate'],
            (float) $row['paid_rate'],
            $row['actual_received_home'] !== null ? (float) $row['actual_received_home'] : null,
            (bool) $row['is_open']
        );

        $issueSource = (string) $row['issue_rate_source'];
        $paidSource = (string) $row['paid_rate_source'];

        return array_merge($recalc, [
            'share_token' => (string) $row['share_token'],
            'share_url' => '/receipt/' . $row['share_token'],
            'reference_label' => $row['reference_label'],
            'issue_rate_source' => $issueSource,
            'issue_rate_source_label' => FxRateService::sourceLabel($issueSource),
            'issue_rate_source_badge' => FxRateService::sourceBadge($issueSource),
            'issue_effective_date' => (string) $row['issue_effective_date'],
            'is_weekend_issue_fallback' => $row['issue_effective_date'] !== $row['issue_date'],
            'paid_rate_source' => $paidSource,
            'paid_rate_source_label' => FxRateService::sourceLabel($paidSource),
            'paid_rate_source_badge' => FxRateService::sourceBadge($paidSource),
            'paid_effective_date' => (string) $row['paid_effective_date'],
            'is_weekend_paid_fallback' => $row['paid_effective_date'] !== $row['paid_date'],
            'created_at' => (string) $row['created_at'],
        ]);
    }

    /**
     * List recent audits strictly scoped to the current user or guest session.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return list<array<string, mixed>>
     */
    public function listScoped(array $scope, int $limit = 10): array
    {
        $where = scope_where_clause($scope);
        $safeLimit = max(1, min(50, $limit));
        $stmt = $this->pdo->prepare(sprintf(
            'SELECT share_token, reference_label, invoice_amount, invoice_currency, home_currency,
                    issue_date, paid_date, is_open, market_fx_delta, processor_spread_amount,
                    processor_spread_pct, created_at
             FROM fx_audits
             WHERE %s
             ORDER BY created_at DESC, id DESC
             LIMIT %d',
            $where['sql'],
            $safeLimit
        ));
        $stmt->execute($where['params']);
        $rows = $stmt->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'share_token' => (string) $row['share_token'],
                'share_url' => '/receipt/' . $row['share_token'],
                'reference_label' => $row['reference_label'],
                'invoice_amount' => (float) $row['invoice_amount'],
                'invoice_currency' => (string) $row['invoice_currency'],
                'home_currency' => (string) $row['home_currency'],
                'issue_date' => (string) $row['issue_date'],
                'paid_date' => (string) $row['paid_date'],
                'is_open' => (bool) $row['is_open'],
                'market_fx_delta' => (float) $row['market_fx_delta'],
                'processor_spread_amount' => $row['processor_spread_amount'] !== null ? (float) $row['processor_spread_amount'] : null,
                'processor_spread_pct' => $row['processor_spread_pct'] !== null ? (float) $row['processor_spread_pct'] : null,
                'created_at' => (string) $row['created_at'],
            ];
        }
        return $out;
    }
}
