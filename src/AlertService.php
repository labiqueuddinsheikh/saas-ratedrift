<?php

declare(strict_types=1);

/**
 * Saved Target-Rate Watchlist Alerts service.
 * Strictly owner-scoped and evaluated against live central-bank / market FX rates.
 */
final class AlertService
{
    private PDO $pdo;
    private FxRateService $fx;

    public function __construct(?PDO $pdo = null, ?FxRateService $fx = null)
    {
        $this->pdo = $pdo ?? db();
        $this->fx = $fx ?? new FxRateService($this->pdo);
    }

    /**
     * List and evaluate all alerts belonging to the current owner scope.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return list<array<string, mixed>>
     */
    public function list(array $scope, ?string $preferredSource = null): array
    {
        $where = scope_where_clause($scope);
        $stmt = $this->pdo->prepare(sprintf(
            'SELECT * FROM rate_alerts WHERE %s ORDER BY is_triggered DESC, created_at DESC, id DESC',
            $where['sql']
        ));
        $stmt->execute($where['params']);
        $rows = $stmt->fetchAll();

        $updStmt = $this->pdo->prepare(sprintf(
            'UPDATE rate_alerts
             SET last_checked_rate = ?, last_checked_at = ?, is_triggered = ?, triggered_at = ?
             WHERE id = ? AND %s',
            $where['sql']
        ));

        $now = utc_now();
        $out = [];
        foreach ($rows as $row) {
            $base = (string) $row['base_currency'];
            $quote = (string) $row['quote_currency'];
            $direction = (string) $row['direction'];
            $target = (float) $row['target_rate'];

            $live = $this->fx->getRate($base, $quote, null, $preferredSource);
            $currentRate = $live['ok'] && $live['rate'] !== null ? (float) $live['rate'] : ($row['last_checked_rate'] !== null ? (float) $row['last_checked_rate'] : null);

            $isTriggered = (bool) $row['is_triggered'];
            $triggeredAt = $row['triggered_at'];

            if ($live['ok'] && $live['rate'] !== null) {
                $hit = ($direction === 'above' && (float) $live['rate'] >= $target)
                    || ($direction === 'below' && (float) $live['rate'] <= $target);
                $isTriggered = $hit;
                $triggeredAt = $hit ? ($triggeredAt ?: $now) : null;

                $updStmt->execute(array_merge([
                    number_format((float) $live['rate'], 10, '.', ''),
                    $now,
                    $hit ? 1 : 0,
                    $triggeredAt,
                    (int) $row['id'],
                ], $where['params']));
            }

            $delta = $currentRate !== null ? round($currentRate - $target, 6) : null;
            $deltaPct = ($currentRate !== null && $target > 0) ? round((($currentRate - $target) / $target) * 100, 4) : null;

            $out[] = [
                'id' => (int) $row['id'],
                'base_currency' => $base,
                'quote_currency' => $quote,
                'direction' => $direction,
                'target_rate' => $target,
                'current_rate' => $currentRate,
                'delta_vs_target' => $delta,
                'delta_vs_target_pct' => $deltaPct,
                'is_triggered' => $isTriggered,
                'triggered_at' => $triggeredAt,
                'last_checked_at' => $live['ok'] ? $now : $row['last_checked_at'],
                'effective_date' => $live['effective_date'] ?? null,
                'source' => $live['source'] ?? null,
                'source_badge' => $live['source_badge'] ?? null,
                'stale' => $live['stale'] ?? false,
                'note' => $row['note'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $out;
    }

    /**
     * Create a new target-rate alert scoped to owner.
     *
     * @param array<string, mixed> $input
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array{ok:bool,alert?:array<string,mixed>,error?:string,status?:int}
     */
    public function create(array $input, array $scope, ?string $preferredSource = null): array
    {
        $base = normalize_currency((string) ($input['base_currency'] ?? ''));
        $quote = normalize_currency((string) ($input['quote_currency'] ?? ''));
        $direction = strtolower(trim((string) ($input['direction'] ?? 'above')));
        $target = isset($input['target_rate']) ? (float) $input['target_rate'] : 0.0;
        $note = trim((string) ($input['note'] ?? ''));
        $noteVal = $note !== '' ? mb_substr($note, 0, 255) : null;

        if ($base === null || $quote === null || $base === $quote) {
            return ['ok' => false, 'error' => 'Select two distinct 3-letter ISO currencies.', 'status' => 422];
        }
        if (!in_array($direction, ['above', 'below'], true)) {
            return ['ok' => false, 'error' => 'Direction must be above or below.', 'status' => 422];
        }
        if ($target <= 0 || !is_finite($target)) {
            return ['ok' => false, 'error' => 'Target rate must be greater than zero.', 'status' => 422];
        }

        $live = $this->fx->getRate($base, $quote, null, $preferredSource);
        $now = utc_now();
        $lastRate = $live['ok'] && $live['rate'] !== null ? (float) $live['rate'] : null;
        $hit = $lastRate !== null && (
            ($direction === 'above' && $lastRate >= $target) ||
            ($direction === 'below' && $lastRate <= $target)
        );

        $stmt = $this->pdo->prepare(
            'INSERT INTO rate_alerts (
                user_id, session_key, base_currency, quote_currency, direction, target_rate,
                last_checked_rate, last_checked_at, is_triggered, triggered_at, note, created_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $scope['user_id'],
            $scope['session_key'],
            $base,
            $quote,
            $direction,
            number_format($target, 10, '.', ''),
            $lastRate !== null ? number_format($lastRate, 10, '.', '') : null,
            $lastRate !== null ? $now : null,
            $hit ? 1 : 0,
            $hit ? $now : null,
            $noteVal,
            $now,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $delta = $lastRate !== null ? round($lastRate - $target, 6) : null;
        $deltaPct = ($lastRate !== null && $target > 0) ? round((($lastRate - $target) / $target) * 100, 4) : null;

        return [
            'ok' => true,
            'status' => 201,
            'alert' => [
                'id' => $id,
                'base_currency' => $base,
                'quote_currency' => $quote,
                'direction' => $direction,
                'target_rate' => $target,
                'current_rate' => $lastRate,
                'delta_vs_target' => $delta,
                'delta_vs_target_pct' => $deltaPct,
                'is_triggered' => $hit,
                'triggered_at' => $hit ? $now : null,
                'last_checked_at' => $lastRate !== null ? $now : null,
                'effective_date' => $live['effective_date'] ?? null,
                'source' => $live['source'] ?? null,
                'source_badge' => $live['source_badge'] ?? null,
                'stale' => $live['stale'] ?? false,
                'note' => $noteVal,
                'created_at' => $now,
            ],
        ];
    }

    /**
     * Delete an owner-scoped alert.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     */
    public function delete(int $id, array $scope): bool
    {
        $where = scope_where_clause($scope);
        $stmt = $this->pdo->prepare(sprintf('DELETE FROM rate_alerts WHERE id = ? AND %s', $where['sql']));
        $stmt->execute(array_merge([$id], $where['params']));
        return $stmt->rowCount() > 0;
    }
}
