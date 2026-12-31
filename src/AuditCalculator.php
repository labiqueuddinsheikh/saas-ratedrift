<?php

declare(strict_types=1);

/**
 * Deterministic precision FX slippage, tax-basis, and hidden processor-spread calculator.
 */
final class AuditCalculator
{
    /**
     * Compute complete FX audit breakdown from verified issue & paid/current rates.
     *
     * Sign convention:
     * - market_fx_delta > 0 means favorable market FX move (invoice is worth MORE in home currency).
     * - processor_spread_amount < 0 means hidden bank/processor fee/loss relative to official rate.
     *
     * @return array<string, mixed>
     */
    public static function calculate(
        float $invoiceAmount,
        string $invoiceCurrency,
        string $homeCurrency,
        string $issueDate,
        string $paidDate,
        float $issueRate,
        float $paidRate,
        ?float $actualReceivedHome = null,
        bool $isOpen = false
    ): array {
        $amount = round($invoiceAmount, 4);
        $expectedHomeIssue = round($amount * $issueRate, 4);
        $expectedHomePaid = round($amount * $paidRate, 4);

        $marketFxDelta = round($expectedHomePaid - $expectedHomeIssue, 4);
        $marketFxDeltaPct = $expectedHomeIssue > 0
            ? round(($marketFxDelta / $expectedHomeIssue) * 100, 4)
            : 0.0;

        $issueTs = strtotime($issueDate . ' UTC');
        $paidTs = strtotime($paidDate . ' UTC');
        $daysElapsed = ($issueTs !== false && $paidTs !== false)
            ? max(0, (int) round(($paidTs - $issueTs) / 86400))
            : 0;

        $processorSpreadAmount = null;
        $processorSpreadPct = null;
        $totalDriftVsIssue = $marketFxDelta;
        $totalDriftPct = $marketFxDeltaPct;
        $effectiveNetRate = null;
        $annualizedSpreadPct = null;

        if ($actualReceivedHome !== null && $actualReceivedHome >= 0) {
            $actual = round($actualReceivedHome, 4);
            $processorSpreadAmount = round($actual - $expectedHomePaid, 4);
            $processorSpreadPct = $expectedHomePaid > 0
                ? round(($processorSpreadAmount / $expectedHomePaid) * 100, 4)
                : 0.0;

            $totalDriftVsIssue = round($actual - $expectedHomeIssue, 4);
            $totalDriftPct = $expectedHomeIssue > 0
                ? round(($totalDriftVsIssue / $expectedHomeIssue) * 100, 4)
                : 0.0;

            $effectiveNetRate = $amount > 0 ? round($actual / $amount, 10) : null;

            if ($daysElapsed > 0 && $expectedHomePaid > 0) {
                $annualizedSpreadPct = round(($processorSpreadAmount / $expectedHomePaid) * (365 / $daysElapsed) * 100, 4);
            }
        }

        return [
            'invoice_amount' => $amount,
            'invoice_currency' => strtoupper($invoiceCurrency),
            'home_currency' => strtoupper($homeCurrency),
            'issue_date' => $issueDate,
            'paid_date' => $paidDate,
            'is_open' => $isOpen,
            'days_elapsed' => $daysElapsed,
            'issue_rate' => round($issueRate, 10),
            'paid_rate' => round($paidRate, 10),
            'expected_home_issue' => $expectedHomeIssue,
            'expected_home_paid' => $expectedHomePaid,
            'actual_received_home' => $actualReceivedHome !== null ? round($actualReceivedHome, 4) : null,
            'market_fx_delta' => $marketFxDelta,
            'market_fx_delta_pct' => $marketFxDeltaPct,
            'processor_spread_amount' => $processorSpreadAmount,
            'processor_spread_pct' => $processorSpreadPct,
            'total_drift_vs_issue' => $totalDriftVsIssue,
            'total_drift_pct' => $totalDriftPct,
            'effective_net_rate' => $effectiveNetRate,
            'annualized_spread_pct' => $annualizedSpreadPct,
        ];
    }
}
