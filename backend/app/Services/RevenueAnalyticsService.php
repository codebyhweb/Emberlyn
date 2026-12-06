<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\RevenueLedger;

/**
 * Phase 14 — Revenue analytics (financial intelligence feed).
 *
 * Complements the Phase 13 MetricsAggregationService with ledger-backed
 * revenue figures: MRR, ARR, ARPU, LTV, churn, conversion, and the raw
 * revenue ledger.
 */
final class RevenueAnalyticsService
{
    public static function overview(): array
    {
        return [
            'mrr' => round(MetricsAggregationService::mrr(), 2),
            'arr' => round(MetricsAggregationService::arr(), 2),
            'arpu' => round(MetricsAggregationService::arpu(), 2),
            'ltv' => round(MetricsAggregationService::ltv(), 2),
            'churn_rate' => round(MetricsAggregationService::churnRate(), 4),
            'conversion_rate' => round(MetricsAggregationService::conversionRate(), 4),
            'refund_rate' => round(MetricsAggregationService::refundRate(), 4),
            'revenue_growth' => round(MetricsAggregationService::revenueGrowthRate(), 4),
            'mrr_series' => MetricsAggregationService::mrrSeries(),
            'arr_series' => MetricsAggregationService::arrSeries(),
            'monthly_revenue' => MetricsAggregationService::monthlyComparisons(),
            'net_90d' => round(RevenueLedger::netBetween(date('Y-m-d', strtotime('-90 days')) . ' 00:00:00', date('Y-m-d') . ' 23:59:59'), 2),
        ];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function ledger(?string $entryType = null, int $limit = 100, int $offset = 0): array
    {
        return RevenueLedger::list($entryType, $limit, $offset);
    }
}
