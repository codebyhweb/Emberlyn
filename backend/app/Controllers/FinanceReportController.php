<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\BillPayment;
use Emberlyn\Models\Budget;
use Emberlyn\Models\Expense;
use Emberlyn\Models\FinanceReport;
use Emberlyn\Models\Pair;
use Emberlyn\Models\SavingsContribution;
use Emberlyn\Models\SavingsGoal;
use Emberlyn\Services\FinanceInsightService;

/**
 * Phase 6 — Weekly/monthly/yearly finance reports (generated + cached).
 */
final class FinanceReportController
{
    public function weekly(Request $request): void
    {
        $this->report($request, 'weekly');
    }

    public function monthly(Request $request): void
    {
        $this->report($request, 'monthly');
    }

    public function yearly(Request $request): void
    {
        $this->report($request, 'yearly');
    }

    private function report(Request $request, string $type): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];
        [$from, $to, $period] = $this->window($type);

        $data = match ($type) {
            'weekly' => $this->weeklyData($pairId, $from, $to),
            'monthly' => $this->monthlyData($pairId, $from, $to),
            default => $this->yearlyData($pairId),
        };

        $report = FinanceReport::upsert($pairId, $type, $period, $data);
        Response::success(['report' => $report]);
    }

    private function weeklyData(int $pairId, string $from, string $to): array
    {
        $totals = Expense::totalsForPairBetween($pairId, $from, $to);
        $categories = FinanceInsightService::categorySums($pairId, $from, $to);
        return [
            'total_spent' => round($totals['total'], 2),
            'expenses_count' => $totals['count'],
            'category_breakdown' => $this->breakdown($categories),
            'savings_added' => round(SavingsContribution::sumForPairBetween($pairId, $from, $to), 2),
            'top_category' => $categories === [] ? null : array_key_first($categories),
        ];
    }

    private function monthlyData(int $pairId, string $from, string $to): array
    {
        $totals = Expense::totalsForPairBetween($pairId, $from, $to);
        $categories = FinanceInsightService::categorySums($pairId, $from, $to);
        $budgets = [];
        foreach (Budget::listForPair($pairId, 'active') as $row) {
            $spent = Budget::spentForBudget($pairId, $row['category'], $row['start_date'], $row['end_date']);
            $budgets[] = Budget::hydrate($row, $spent);
        }
        $days = max(1, (int) date('j'));
        return [
            'total_spent' => round($totals['total'], 2),
            'expenses_count' => $totals['count'],
            'avg_daily_spend' => round($totals['total'] / $days, 2),
            'budget_performance' => $budgets,
            'top_categories' => $this->breakdown($categories, 5),
            'savings_growth' => round(SavingsContribution::sumForPairBetween($pairId, $from, $to), 2),
            'bills_paid_count' => $this->billsPaidCount($pairId, $from, $to),
        ];
    }

    private function yearlyData(int $pairId): array
    {
        $year = (int) date('Y');
        $monthly = [];
        for ($m = 1; $m <= 12; $m++) {
            $from = sprintf('%04d-%02d-01', $year, $m);
            $to = date('Y-m-t', strtotime($from));
            $monthly[] = [
                'month' => date('M', strtotime($from)),
                'amount' => round(Expense::totalsForPairBetween($pairId, $from, $to)['total'], 2),
            ];
        }
        $from = sprintf('%04d-01-01', $year);
        $to = date('Y-m-d');
        $categories = FinanceInsightService::categorySums($pairId, $from, $to);
        $achieved = 0;
        foreach (SavingsGoal::listForPair($pairId, 'achieved') as $goal) {
            $achieved++;
        }
        return [
            'year' => $year,
            'total_spent' => round(array_sum(array_column($monthly, 'amount')), 2),
            'monthly_spending' => $monthly,
            'top_categories' => $this->breakdown($categories, 5),
            'goals_achieved' => $achieved,
            'total_saved' => round(SavingsContribution::sumForPairBetween($pairId, $from, $to), 2),
        ];
    }

    private function billsPaidCount(int $pairId, string $from, string $to): int
    {
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            'SELECT COUNT(*) FROM bill_payments WHERE payment_date BETWEEN :from AND :to AND bill_id IN
             (SELECT id FROM bills WHERE pair_id = :pair_id)'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        return (int) $stmt->fetchColumn();
    }

    private function breakdown(array $categorySums, int $limit = 5): array
    {
        $total = array_sum($categorySums);
        $out = [];
        $i = 0;
        foreach ($categorySums as $category => $amount) {
            if ($i >= $limit) {
                break;
            }
            $out[] = [
                'category' => $category,
                'amount' => round($amount, 2),
                'percent' => $total > 0 ? (int) round($amount / $total * 100) : 0,
            ];
            $i++;
        }
        return $out;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function window(string $type): array
    {
        if ($type === 'weekly') {
            return [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week')), date('Y-\WW')];
        }
        if ($type === 'monthly') {
            return [date('Y-m-01'), date('Y-m-t'), date('Y-m')];
        }
        return [date('Y-01-01'), date('Y-m-d'), (string) date('Y')];
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to view finance reports.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
