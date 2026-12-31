<?php

declare(strict_types=1);

/**
 * Multi-currency Invoice & Receipt Audit Ledger service.
 * Strictly owner-scoped (user_id or HttpOnly guest session_key), server-recomputed FX math,
 * live open-receivable mark-to-market rollups, and formula-safe CSV export.
 */
final class LedgerService
{
    private const ALLOWED_STATUSES = ['open', 'paid', 'void'];

    private PDO $pdo;
    private FxRateService $fx;
    private AuditService $audits;

    public function __construct(?PDO $pdo = null, ?FxRateService $fx = null, ?AuditService $audits = null)
    {
        $this->pdo = $pdo ?? db();
        $this->fx = $fx ?? new FxRateService($this->pdo);
        $this->audits = $audits ?? new AuditService($this->pdo);
    }

    /**
     * List owner-scoped ledger entries with tax-period filters and rollup metrics.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $scope, array $filters = [], ?string $preferredSource = null): array
    {
        $where = scope_where_clause($scope);
        $sqlParts = [$where['sql']];
        $params = $where['params'];

        if (!empty($filters['year']) && preg_match('/^\d{4}$/', (string) $filters['year']) === 1) {
            $sqlParts[] = 'YEAR(issue_date) = ?';
            $params[] = (int) $filters['year'];
        }

        if (!empty($filters['quarter']) && in_array((int) $filters['quarter'], [1, 2, 3, 4], true)) {
            $sqlParts[] = 'QUARTER(issue_date) = ?';
            $params[] = (int) $filters['quarter'];
        }

        if (!empty($filters['status']) && in_array((string) $filters['status'], self::ALLOWED_STATUSES, true)) {
            $sqlParts[] = 'status = ?';
            $params[] = (string) $filters['status'];
        }

        if (!empty($filters['currency'])) {
            $curr = normalize_currency((string) $filters['currency']);
            if ($curr !== null) {
                $sqlParts[] = '(invoice_currency = ? OR home_currency = ?)';
                $params[] = $curr;
                $params[] = $curr;
            }
        }

        $sql = 'SELECT * FROM invoice_ledger WHERE ' . implode(' AND ', $sqlParts) . ' ORDER BY issue_date DESC, id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $entries = [];
        $openCount = 0;
        $paidCount = 0;
        $voidCount = 0;
        $totalInvoicedHome = 0.0;
        $realizedFxDelta = 0.0;
        $totalProcessorSpread = 0.0;
        $spreadPercents = [];
        $openMtmDelta = 0.0;
        $homeCurrencies = [];

        foreach ($rows as $row) {
            $formatted = $this->formatLedgerRow($row, $preferredSource);
            $entries[] = $formatted;

            $status = $formatted['status'];
            $homeCurrencies[$formatted['home_currency']] = true;

            if ($status === 'open') {
                $openCount++;
                $totalInvoicedHome += (float) $formatted['expected_home_issue'];
                if ($formatted['mtm_fx_delta'] !== null) {
                    $openMtmDelta += (float) $formatted['mtm_fx_delta'];
                }
            } elseif ($status === 'paid') {
                $paidCount++;
                $totalInvoicedHome += (float) $formatted['expected_home_issue'];
                if ($formatted['market_fx_delta'] !== null) {
                    $realizedFxDelta += (float) $formatted['market_fx_delta'];
                }
                if ($formatted['processor_spread_amount'] !== null) {
                    $totalProcessorSpread += (float) $formatted['processor_spread_amount'];
                }
                if ($formatted['processor_spread_pct'] !== null) {
                    $spreadPercents[] = (float) $formatted['processor_spread_pct'];
                }
            } else {
                $voidCount++;
            }
        }

        $avgSpreadPct = $spreadPercents !== [] ? round(array_sum($spreadPercents) / count($spreadPercents), 4) : null;
        $homeList = array_keys($homeCurrencies);

        return [
            'ok' => true,
            'entries' => $entries,
            'summary' => [
                'total_count' => count($entries),
                'open_count' => $openCount,
                'paid_count' => $paidCount,
                'void_count' => $voidCount,
                'home_currency' => count($homeList) === 1 ? $homeList[0] : ($homeList[0] ?? null),
                'mixed_home_currencies' => count($homeList) > 1,
                'total_invoiced_home_basis' => round($totalInvoicedHome, 2),
                'realized_fx_delta' => round($realizedFxDelta, 2),
                'total_processor_spread' => round($totalProcessorSpread, 2),
                'avg_processor_spread_pct' => $avgSpreadPct,
                'open_mtm_delta' => round($openMtmDelta, 2),
            ],
        ];
    }

    /**
     * Create a new invoice ledger entry, fetching official/market FX rates server-side.
     *
     * @param array<string, mixed> $input
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array{ok:bool,entry?:array<string,mixed>,error?:string,status?:int}
     */
    public function create(array $input, array $scope, ?string $preferredSource = null): array
    {
        $invoiceNumber = mb_substr(trim((string) ($input['invoice_number'] ?? '')), 0, 64);
        $clientName = mb_substr(trim((string) ($input['client_name'] ?? '')), 0, 160);
        $clientVat = trim((string) ($input['client_vat_number'] ?? ''));
        $clientVatVal = $clientVat !== '' ? mb_substr(strtoupper($clientVat), 0, 40) : null;
        $notes = trim((string) ($input['notes'] ?? ''));
        $notesVal = $notes !== '' ? mb_substr($notes, 0, 2000) : null;

        $status = strtolower(trim((string) ($input['status'] ?? 'open')));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            return ['ok' => false, 'error' => 'Status must be open, paid, or void.', 'status' => 422];
        }

        $invoiceAmount = isset($input['invoice_amount']) ? (float) $input['invoice_amount'] : 0.0;
        $invoiceCurrency = normalize_currency((string) ($input['invoice_currency'] ?? ''));
        $homeCurrency = normalize_currency((string) ($input['home_currency'] ?? ''));
        $issueDate = trim((string) ($input['issue_date'] ?? ''));
        $dueDate = trim((string) ($input['due_date'] ?? ''));
        $paidDate = trim((string) ($input['paid_date'] ?? ''));
        $actualRaw = $input['actual_received_home'] ?? null;
        $actualReceived = ($actualRaw !== null && $actualRaw !== '') ? (float) $actualRaw : null;

        if ($invoiceNumber === '') {
            return ['ok' => false, 'error' => 'Invoice number is required.', 'status' => 422];
        }
        if ($clientName === '') {
            return ['ok' => false, 'error' => 'Client name is required.', 'status' => 422];
        }
        if ($invoiceAmount <= 0 || !is_finite($invoiceAmount)) {
            return ['ok' => false, 'error' => 'Invoice amount must be greater than zero.', 'status' => 422];
        }
        if ($invoiceCurrency === null || $homeCurrency === null) {
            return ['ok' => false, 'error' => 'Valid 3-letter ISO currency codes are required.', 'status' => 422];
        }
        if (!valid_date($issueDate) || is_future_date($issueDate)) {
            return ['ok' => false, 'error' => 'Issue date must be a valid YYYY-MM-DD date not in the future.', 'status' => 422];
        }
        if ($dueDate !== '' && !valid_date($dueDate)) {
            return ['ok' => false, 'error' => 'Due date must be a valid YYYY-MM-DD date.', 'status' => 422];
        }
        if ($actualReceived !== null && ($actualReceived < 0 || !is_finite($actualReceived))) {
            return ['ok' => false, 'error' => 'Actual received amount must be zero or positive.', 'status' => 422];
        }

        if ($status === 'paid') {
            if ($paidDate === '') {
                $paidDate = gmdate('Y-m-d');
            }
            if (!valid_date($paidDate) || is_future_date($paidDate)) {
                return ['ok' => false, 'error' => 'Paid date must be a valid YYYY-MM-DD date not in the future.', 'status' => 422];
            }
            if ($paidDate < $issueDate) {
                return ['ok' => false, 'error' => 'Paid date cannot be earlier than the invoice issue date.', 'status' => 422];
            }
        } else {
            $paidDate = '';
        }

        // Fetch authoritative issue-date rate server-side.
        $issueRateMeta = $this->fx->getRate($invoiceCurrency, $homeCurrency, $issueDate, $preferredSource);
        if (!$issueRateMeta['ok'] || $issueRateMeta['rate'] === null) {
            return ['ok' => false, 'error' => $issueRateMeta['error'] ?? 'Could not fetch historical issue-date exchange rate.', 'status' => 502];
        }

        $issueRate = (float) $issueRateMeta['rate'];
        $expectedHomeIssue = round($invoiceAmount * $issueRate, 4);

        $paidRate = null;
        $paidRateSource = null;
        $paidEffectiveDate = null;
        $expectedHomePaid = null;
        $marketFxDelta = null;
        $processorSpreadAmount = null;
        $processorSpreadPct = null;
        $shareToken = null;

        if ($status === 'paid') {
            $paidRateMeta = $this->fx->getRate($invoiceCurrency, $homeCurrency, $paidDate, $preferredSource);
            if (!$paidRateMeta['ok'] || $paidRateMeta['rate'] === null) {
                return ['ok' => false, 'error' => $paidRateMeta['error'] ?? 'Could not fetch historical paid-date exchange rate.', 'status' => 502];
            }
            $calc = AuditCalculator::calculate(
                $invoiceAmount,
                $invoiceCurrency,
                $homeCurrency,
                $issueDate,
                $paidDate,
                $issueRate,
                (float) $paidRateMeta['rate'],
                $actualReceived,
                false
            );
            $paidRate = $calc['paid_rate'];
            $paidRateSource = (string) $paidRateMeta['source'];
            $paidEffectiveDate = (string) $paidRateMeta['effective_date'];
            $expectedHomePaid = $calc['expected_home_paid'];
            $marketFxDelta = $calc['market_fx_delta'];
            $processorSpreadAmount = $calc['processor_spread_amount'];
            $processorSpreadPct = $calc['processor_spread_pct'];

            if (!empty($input['create_receipt'])) {
                $audit = $this->audits->saveAudit($calc, $issueRateMeta, $paidRateMeta, $scope, $invoiceNumber . ' — ' . $clientName, true);
                $shareToken = $audit['share_token'] ?? null;
            }
        }

        $now = utc_now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoice_ledger (
                user_id, session_key, invoice_number, client_name, client_vat_number, status,
                invoice_amount, invoice_currency, home_currency,
                issue_date, due_date, paid_date,
                issue_rate, issue_rate_source, issue_effective_date,
                paid_rate, paid_rate_source, paid_effective_date,
                expected_home_issue, expected_home_paid, actual_received_home,
                market_fx_delta, processor_spread_amount, processor_spread_pct,
                notes, share_token, created_at, updated_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $scope['user_id'],
            $scope['session_key'],
            $invoiceNumber,
            $clientName,
            $clientVatVal,
            $status,
            number_format($invoiceAmount, 4, '.', ''),
            $invoiceCurrency,
            $homeCurrency,
            $issueDate,
            $dueDate !== '' ? $dueDate : null,
            $paidDate !== '' ? $paidDate : null,
            number_format($issueRate, 10, '.', ''),
            (string) $issueRateMeta['source'],
            (string) $issueRateMeta['effective_date'],
            $paidRate !== null ? number_format((float) $paidRate, 10, '.', '') : null,
            $paidRateSource,
            $paidEffectiveDate,
            number_format($expectedHomeIssue, 4, '.', ''),
            $expectedHomePaid !== null ? number_format((float) $expectedHomePaid, 4, '.', '') : null,
            $actualReceived !== null && $status === 'paid' ? number_format($actualReceived, 4, '.', '') : null,
            $marketFxDelta !== null ? number_format((float) $marketFxDelta, 4, '.', '') : null,
            $processorSpreadAmount !== null ? number_format((float) $processorSpreadAmount, 4, '.', '') : null,
            $processorSpreadPct !== null ? number_format((float) $processorSpreadPct, 4, '.', '') : null,
            $notesVal,
            $shareToken,
            $now,
            $now,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $entry = $this->findScoped($id, $scope, $preferredSource);
        return ['ok' => true, 'entry' => $entry ?? [], 'status' => 201];
    }

    /**
     * Update or mark-paid an owner-scoped invoice entry, recomputing FX rates & spreads server-side.
     *
     * @param array<string, mixed> $input
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array{ok:bool,entry?:array<string,mixed>,error?:string,status?:int}
     */
    public function update(int $id, array $input, array $scope, ?string $preferredSource = null): array
    {
        $existing = $this->getRawScoped($id, $scope);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Invoice entry not found.', 'status' => 404];
        }

        $invoiceNumber = array_key_exists('invoice_number', $input)
            ? mb_substr(trim((string) $input['invoice_number']), 0, 64)
            : (string) $existing['invoice_number'];
        $clientName = array_key_exists('client_name', $input)
            ? mb_substr(trim((string) $input['client_name']), 0, 160)
            : (string) $existing['client_name'];
        $clientVatVal = array_key_exists('client_vat_number', $input)
            ? (trim((string) $input['client_vat_number']) !== '' ? mb_substr(strtoupper(trim((string) $input['client_vat_number'])), 0, 40) : null)
            : $existing['client_vat_number'];
        $notesVal = array_key_exists('notes', $input)
            ? (trim((string) $input['notes']) !== '' ? mb_substr(trim((string) $input['notes']), 0, 2000) : null)
            : $existing['notes'];

        $status = array_key_exists('status', $input)
            ? strtolower(trim((string) $input['status']))
            : (string) $existing['status'];
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            return ['ok' => false, 'error' => 'Status must be open, paid, or void.', 'status' => 422];
        }

        $invoiceAmount = array_key_exists('invoice_amount', $input)
            ? (float) $input['invoice_amount']
            : (float) $existing['invoice_amount'];
        $invoiceCurrency = array_key_exists('invoice_currency', $input)
            ? normalize_currency((string) $input['invoice_currency'])
            : (string) $existing['invoice_currency'];
        $homeCurrency = array_key_exists('home_currency', $input)
            ? normalize_currency((string) $input['home_currency'])
            : (string) $existing['home_currency'];
        $issueDate = array_key_exists('issue_date', $input)
            ? trim((string) $input['issue_date'])
            : (string) $existing['issue_date'];
        $dueDate = array_key_exists('due_date', $input)
            ? trim((string) $input['due_date'])
            : (string) ($existing['due_date'] ?? '');
        $paidDate = array_key_exists('paid_date', $input)
            ? trim((string) $input['paid_date'])
            : (string) ($existing['paid_date'] ?? '');
        $actualRaw = array_key_exists('actual_received_home', $input)
            ? $input['actual_received_home']
            : $existing['actual_received_home'];
        $actualReceived = ($actualRaw !== null && $actualRaw !== '') ? (float) $actualRaw : null;

        if ($invoiceNumber === '' || $clientName === '') {
            return ['ok' => false, 'error' => 'Invoice number and client name are required.', 'status' => 422];
        }
        if ($invoiceAmount <= 0 || !is_finite($invoiceAmount)) {
            return ['ok' => false, 'error' => 'Invoice amount must be greater than zero.', 'status' => 422];
        }
        if ($invoiceCurrency === null || $homeCurrency === null) {
            return ['ok' => false, 'error' => 'Valid 3-letter ISO currency codes are required.', 'status' => 422];
        }
        if (!valid_date($issueDate) || is_future_date($issueDate)) {
            return ['ok' => false, 'error' => 'Issue date must be a valid YYYY-MM-DD date not in the future.', 'status' => 422];
        }
        if ($dueDate !== '' && !valid_date($dueDate)) {
            return ['ok' => false, 'error' => 'Due date must be a valid YYYY-MM-DD date.', 'status' => 422];
        }
        if ($actualReceived !== null && ($actualReceived < 0 || !is_finite($actualReceived))) {
            return ['ok' => false, 'error' => 'Actual received amount must be zero or positive.', 'status' => 422];
        }

        if ($status === 'paid') {
            if ($paidDate === '') {
                $paidDate = gmdate('Y-m-d');
            }
            if (!valid_date($paidDate) || is_future_date($paidDate)) {
                return ['ok' => false, 'error' => 'Paid date must be valid and not in the future.', 'status' => 422];
            }
            if ($paidDate < $issueDate) {
                return ['ok' => false, 'error' => 'Paid date cannot be earlier than issue date.', 'status' => 422];
            }
        } else {
            $paidDate = '';
        }

        $issueRateMeta = $this->fx->getRate($invoiceCurrency, $homeCurrency, $issueDate, $preferredSource);
        if (!$issueRateMeta['ok'] || $issueRateMeta['rate'] === null) {
            return ['ok' => false, 'error' => $issueRateMeta['error'] ?? 'Could not fetch issue-date FX rate.', 'status' => 502];
        }

        $issueRate = (float) $issueRateMeta['rate'];
        $expectedHomeIssue = round($invoiceAmount * $issueRate, 4);

        $paidRate = null;
        $paidRateSource = null;
        $paidEffectiveDate = null;
        $expectedHomePaid = null;
        $marketFxDelta = null;
        $processorSpreadAmount = null;
        $processorSpreadPct = null;
        $shareToken = $existing['share_token'];

        if ($status === 'paid') {
            $paidRateMeta = $this->fx->getRate($invoiceCurrency, $homeCurrency, $paidDate, $preferredSource);
            if (!$paidRateMeta['ok'] || $paidRateMeta['rate'] === null) {
                return ['ok' => false, 'error' => $paidRateMeta['error'] ?? 'Could not fetch paid-date FX rate.', 'status' => 502];
            }
            $calc = AuditCalculator::calculate(
                $invoiceAmount,
                $invoiceCurrency,
                $homeCurrency,
                $issueDate,
                $paidDate,
                $issueRate,
                (float) $paidRateMeta['rate'],
                $actualReceived,
                false
            );
            $paidRate = $calc['paid_rate'];
            $paidRateSource = (string) $paidRateMeta['source'];
            $paidEffectiveDate = (string) $paidRateMeta['effective_date'];
            $expectedHomePaid = $calc['expected_home_paid'];
            $marketFxDelta = $calc['market_fx_delta'];
            $processorSpreadAmount = $calc['processor_spread_amount'];
            $processorSpreadPct = $calc['processor_spread_pct'];

            if (!empty($input['create_receipt']) && !$shareToken) {
                $audit = $this->audits->saveAudit($calc, $issueRateMeta, $paidRateMeta, $scope, $invoiceNumber . ' — ' . $clientName, true);
                $shareToken = $audit['share_token'] ?? null;
            }
        }

        $where = scope_where_clause($scope);
        $sql = sprintf(
            'UPDATE invoice_ledger SET
                invoice_number = ?, client_name = ?, client_vat_number = ?, status = ?,
                invoice_amount = ?, invoice_currency = ?, home_currency = ?,
                issue_date = ?, due_date = ?, paid_date = ?,
                issue_rate = ?, issue_rate_source = ?, issue_effective_date = ?,
                paid_rate = ?, paid_rate_source = ?, paid_effective_date = ?,
                expected_home_issue = ?, expected_home_paid = ?, actual_received_home = ?,
                market_fx_delta = ?, processor_spread_amount = ?, processor_spread_pct = ?,
                notes = ?, share_token = ?, updated_at = ?
             WHERE id = ? AND %s',
            $where['sql']
        );

        $params = array_merge([
            $invoiceNumber,
            $clientName,
            $clientVatVal,
            $status,
            number_format($invoiceAmount, 4, '.', ''),
            $invoiceCurrency,
            $homeCurrency,
            $issueDate,
            $dueDate !== '' ? $dueDate : null,
            $paidDate !== '' ? $paidDate : null,
            number_format($issueRate, 10, '.', ''),
            (string) $issueRateMeta['source'],
            (string) $issueRateMeta['effective_date'],
            $paidRate !== null ? number_format((float) $paidRate, 10, '.', '') : null,
            $paidRateSource,
            $paidEffectiveDate,
            number_format($expectedHomeIssue, 4, '.', ''),
            $expectedHomePaid !== null ? number_format((float) $expectedHomePaid, 4, '.', '') : null,
            $actualReceived !== null && $status === 'paid' ? number_format($actualReceived, 4, '.', '') : null,
            $marketFxDelta !== null ? number_format((float) $marketFxDelta, 4, '.', '') : null,
            $processorSpreadAmount !== null ? number_format((float) $processorSpreadAmount, 4, '.', '') : null,
            $processorSpreadPct !== null ? number_format((float) $processorSpreadPct, 4, '.', '') : null,
            $notesVal,
            $shareToken,
            utc_now(),
            $id,
        ], $where['params']);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $entry = $this->findScoped($id, $scope, $preferredSource);
        return ['ok' => true, 'entry' => $entry ?? [], 'status' => 200];
    }

    /**
     * Delete an owner-scoped invoice entry.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     */
    public function delete(int $id, array $scope): bool
    {
        $where = scope_where_clause($scope);
        $stmt = $this->pdo->prepare(sprintf('DELETE FROM invoice_ledger WHERE id = ? AND %s', $where['sql']));
        $stmt->execute(array_merge([$id], $where['params']));
        return $stmt->rowCount() > 0;
    }

    /**
     * Export scoped ledger rows as a formula-safe accountant CSV with source citations.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @param array<string, mixed> $filters
     */
    public function exportCsv(array $scope, array $filters = [], ?string $preferredSource = null): string
    {
        $result = $this->list($scope, $filters, $preferredSource);
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            return '';
        }

        // UTF-8 BOM for clean Excel import.
        fwrite($fp, "\xEF\xBB\xBF");

        fputcsv($fp, [
            'Invoice Number',
            'Client Name',
            'Client VAT',
            'Status',
            'Invoice Amount',
            'Invoice Currency',
            'Home Currency',
            'Issue Date',
            'Issue Effective Date',
            'Issue Rate',
            'Issue Rate Source',
            'Expected Home Basis (Issue)',
            'Due Date',
            'Paid Date',
            'Paid Effective Date',
            'Paid Rate',
            'Paid Rate Source',
            'Expected Home Value (Paid)',
            'Actual Received Home',
            'Market FX Gain/Loss',
            'Processor Spread Amount',
            'Processor Spread %',
            'Share Receipt URL',
            'Notes',
        ]);

        foreach ($result['entries'] as $row) {
            fputcsv($fp, [
                csv_safe_cell($row['invoice_number']),
                csv_safe_cell($row['client_name']),
                csv_safe_cell($row['client_vat_number']),
                csv_safe_cell($row['status']),
                csv_safe_cell(number_format((float) $row['invoice_amount'], 4, '.', '')),
                csv_safe_cell($row['invoice_currency']),
                csv_safe_cell($row['home_currency']),
                csv_safe_cell($row['issue_date']),
                csv_safe_cell($row['issue_effective_date']),
                csv_safe_cell(number_format((float) $row['issue_rate'], 10, '.', '')),
                csv_safe_cell($row['issue_rate_source_label']),
                csv_safe_cell(number_format((float) $row['expected_home_issue'], 4, '.', '')),
                csv_safe_cell($row['due_date']),
                csv_safe_cell($row['paid_date']),
                csv_safe_cell($row['paid_effective_date']),
                csv_safe_cell($row['paid_rate'] !== null ? number_format((float) $row['paid_rate'], 10, '.', '') : ''),
                csv_safe_cell($row['paid_rate_source_label'] ?? ''),
                csv_safe_cell($row['expected_home_paid'] !== null ? number_format((float) $row['expected_home_paid'], 4, '.', '') : ''),
                csv_safe_cell($row['actual_received_home'] !== null ? number_format((float) $row['actual_received_home'], 4, '.', '') : ''),
                csv_safe_cell($row['market_fx_delta'] !== null ? number_format((float) $row['market_fx_delta'], 4, '.', '') : ''),
                csv_safe_cell($row['processor_spread_amount'] !== null ? number_format((float) $row['processor_spread_amount'], 4, '.', '') : ''),
                csv_safe_cell($row['processor_spread_pct'] !== null ? number_format((float) $row['processor_spread_pct'], 4, '.', '') : ''),
                csv_safe_cell($row['share_url'] ?? ''),
                csv_safe_cell($row['notes']),
            ]);
        }

        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $csv;
    }

    /**
     * Fetch one formatted ledger entry scoped strictly to owner.
     *
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>|null
     */
    private function findScoped(int $id, array $scope, ?string $preferredSource = null): ?array
    {
        $row = $this->getRawScoped($id, $scope);
        return $row !== null ? $this->formatLedgerRow($row, $preferredSource) : null;
    }

    /**
     * @param array{user_id:?int,session_key:?string} $scope
     * @return array<string, mixed>|null
     */
    private function getRawScoped(int $id, array $scope): ?array
    {
        $where = scope_where_clause($scope);
        $stmt = $this->pdo->prepare(sprintf('SELECT * FROM invoice_ledger WHERE id = ? AND %s LIMIT 1', $where['sql']));
        $stmt->execute(array_merge([$id], $where['params']));
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Enrich DB row with source labels and live mark-to-market delta for open invoices.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatLedgerRow(array $row, ?string $preferredSource = null): array
    {
        $issueSource = (string) $row['issue_rate_source'];
        $paidSource = $row['paid_rate_source'] !== null ? (string) $row['paid_rate_source'] : null;

        $mtmRate = null;
        $mtmEffectiveDate = null;
        $mtmHomeValue = null;
        $mtmFxDelta = null;

        if ($row['status'] === 'open') {
            $live = $this->fx->getRate((string) $row['invoice_currency'], (string) $row['home_currency'], null, $preferredSource);
            if ($live['ok'] && $live['rate'] !== null) {
                $mtmRate = (float) $live['rate'];
                $mtmEffectiveDate = $live['effective_date'];
                $mtmHomeValue = round((float) $row['invoice_amount'] * $mtmRate, 4);
                $mtmFxDelta = round($mtmHomeValue - (float) $row['expected_home_issue'], 4);
            }
        }

        return [
            'id' => (int) $row['id'],
            'invoice_number' => (string) $row['invoice_number'],
            'client_name' => (string) $row['client_name'],
            'client_vat_number' => $row['client_vat_number'],
            'status' => (string) $row['status'],
            'invoice_amount' => (float) $row['invoice_amount'],
            'invoice_currency' => (string) $row['invoice_currency'],
            'home_currency' => (string) $row['home_currency'],
            'issue_date' => (string) $row['issue_date'],
            'due_date' => $row['due_date'],
            'paid_date' => $row['paid_date'],
            'issue_rate' => (float) $row['issue_rate'],
            'issue_rate_source' => $issueSource,
            'issue_rate_source_label' => FxRateService::sourceLabel($issueSource),
            'issue_effective_date' => (string) $row['issue_effective_date'],
            'paid_rate' => $row['paid_rate'] !== null ? (float) $row['paid_rate'] : null,
            'paid_rate_source' => $paidSource,
            'paid_rate_source_label' => $paidSource !== null ? FxRateService::sourceLabel($paidSource) : null,
            'paid_effective_date' => $row['paid_effective_date'],
            'expected_home_issue' => (float) $row['expected_home_issue'],
            'expected_home_paid' => $row['expected_home_paid'] !== null ? (float) $row['expected_home_paid'] : null,
            'actual_received_home' => $row['actual_received_home'] !== null ? (float) $row['actual_received_home'] : null,
            'market_fx_delta' => $row['market_fx_delta'] !== null ? (float) $row['market_fx_delta'] : null,
            'processor_spread_amount' => $row['processor_spread_amount'] !== null ? (float) $row['processor_spread_amount'] : null,
            'processor_spread_pct' => $row['processor_spread_pct'] !== null ? (float) $row['processor_spread_pct'] : null,
            'mtm_rate' => $mtmRate,
            'mtm_effective_date' => $mtmEffectiveDate,
            'mtm_home_value' => $mtmHomeValue,
            'mtm_fx_delta' => $mtmFxDelta,
            'notes' => $row['notes'],
            'share_token' => $row['share_token'],
            'share_url' => $row['share_token'] ? '/receipt/' . $row['share_token'] : null,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
