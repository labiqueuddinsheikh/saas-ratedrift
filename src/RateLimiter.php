<?php

declare(strict_types=1);

/**
 * Lightweight atomic MySQL rate limiter backed by the existing api_cache table (rl: prefix).
 * Zero schema changes required.
 */
final class RateLimiter
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    /**
     * Increment and check a fixed-window rate limit counter atomically.
     *
     * @return array{allowed:bool,hits:int,limit:int,remaining:int,retry_after:int}
     */
    public function hit(string $bucket, string $subject, int $maxHits, int $windowSeconds): array
    {
        $nowTs = time();
        $now = gmdate('Y-m-d H:i:s', $nowTs);
        $expiresAt = gmdate('Y-m-d H:i:s', $nowTs + max(1, $windowSeconds));
        $key = 'rl:' . substr(hash('sha256', $bucket . '|' . $subject), 0, 48);

        // Opportunistic cleanup of expired rl: entries (~4% of calls).
        if (random_int(1, 25) === 1) {
            $prune = $this->pdo->prepare("DELETE FROM api_cache WHERE cache_key LIKE 'rl:%' AND expires_at <= ?");
            $prune->execute([$now]);
        }

        // Remove this key if its previous window has expired.
        $del = $this->pdo->prepare('DELETE FROM api_cache WHERE cache_key = ? AND expires_at <= ?');
        $del->execute([$key, $now]);

        // Atomic upsert incrementing hit counter cleanly inside InnoDB.
        $upsert = $this->pdo->prepare(
            "INSERT INTO api_cache (cache_key, payload_json, http_status, source, fetched_at, expires_at)
             VALUES (?, '1', 200, 'rate_limit', ?, ?)
             ON DUPLICATE KEY UPDATE
               payload_json = CAST(CAST(payload_json AS UNSIGNED) + 1 AS CHAR),
               fetched_at = VALUES(fetched_at)"
        );
        $upsert->execute([$key, $now, $expiresAt]);

        $sel = $this->pdo->prepare('SELECT payload_json, expires_at FROM api_cache WHERE cache_key = ? LIMIT 1');
        $sel->execute([$key]);
        $row = $sel->fetch();

        $hits = is_array($row) ? max(1, (int) $row['payload_json']) : 1;
        $rowExpiresTs = is_array($row) ? strtotime((string) $row['expires_at'] . ' UTC') : ($nowTs + $windowSeconds);
        $retryAfter = max(1, (int) ($rowExpiresTs - $nowTs));
        $allowed = $hits <= $maxHits;

        return [
            'allowed' => $allowed,
            'hits' => $hits,
            'limit' => $maxHits,
            'remaining' => max(0, $maxHits - $hits),
            'retry_after' => $allowed ? 0 : $retryAfter,
        ];
    }

    /**
     * Enforce a rate limit, sending HTTP 429 JSON with Retry-After when exceeded.
     */
    public function enforce(string $bucket, string $subject, int $maxHits, int $windowSeconds, ?string $message = null): void
    {
        $res = $this->hit($bucket, $subject, $maxHits, $windowSeconds);
        if ($res['allowed']) {
            return;
        }

        $msg = $message ?? 'Too many requests. Please wait before trying again.';
        json_response([
            'ok' => false,
            'error' => $msg,
            'code' => 'rate_limited',
            'retry_after' => $res['retry_after'],
        ], 429, [
            'Retry-After' => (string) $res['retry_after'],
            'X-RateLimit-Limit' => (string) $res['limit'],
            'X-RateLimit-Remaining' => '0',
        ]);
    }
}
