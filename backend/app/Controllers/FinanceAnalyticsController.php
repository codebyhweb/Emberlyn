<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Bill;
use Emberlyn\Models\BillPayment;
use Emberlyn\Models\Budget;
use Emberlyn\Models\Expense;
use Emberlyn\Models\Pair;
use Emberlyn\Models\SavingsContribution;
use Emberlyn\Models\SavingsGoal;
use Emberlyn\Services\FinanceInsightService;

/**
 * Phase 6 — Finance analytics & dashboard aggregates.
 */
final class FinanceAnalyticsController
{
    /**
     * GET /finance/analytics
     */
    public function analytics(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];

        $monthFrom = date('Y-m-01');
        $monthTo = date('Y-m-d');
        $prevFrom = date('Y-m-01', strtotime('first day of last month'));
        $prevTo = date('Y-m-t', strtotime('last day of last month'));

        $categories = FinanceInsightService::categorySums($pairId, $monthFrom, $monthTo);
        $total = array_sum($categories);
        $prevTotal = array_sum(FinanceInsightService::categorySums($pairId, $prevFrom, $prevTo));
        $delta = $prevTotal > 0 ? (int) round(($total - $prevTotal) / $prevTotal * 100) : null;

        $budgets = [];
        foreach (Budget::listForPair($pairId, 'active') as $row) {
            $spent = Budget::spentForBudget($pairId, $row['category'], $row['start_date'], $row['end_date']);
            $budgets[] = Budget::hydrate($row, $spent);
        }

        $savings = [];
        foreach (SavingsGoal::listForPair($pairId, 'active') as $row) {
            $savings[] = SavingsGoal::hydrate($row);
        }

        $savedThisPeriod = SavingsContribution::sumForPairBetween($pairId, $monthFrom, $monthTo);

        $bills = [];
        foreach (Bill::listForPair($pairId) as $row) {
            $bills[] = Bill::hydrate($row, BillPayment::forBill((int) $row['id'], 5));
        }
        $upcoming = array_values(array_filter($bills, static fn ($b) => $b['status'] !== 'paid'));

        $insights = array_merge(
            FinanceInsightService::categoryChanges($pairId, $monthFrom, $monthTo, $prevFrom, $prevTo, 500),
            FinanceInsightService::budgetWarnings($budgets),
            FinanceInsightService::savingsNotes($savings, $savedThisPeriod)
        );

        Response::success([
            'period' => date('Y-m'),
            'total_spent' => round($total, 2),
            'last_total_spent' => round($prevTotal, 2),
            'spend_delta_percent' => $delta,
            'by_category' => $this->breakdown($categories, 13),
            'budget_status' => $budgets,
            'savings' => $savings,
            'total_saved_this_period' => round($savedThisPeriod, 2),
            'upcoming_bills' => $upcoming,
            'insights' => $insights,
        ]);
    }

    /**
     * GET /finance/categories?from=&to=
     */
    public function categories(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $from = (string) ($request->input('from', date('Y-m-01')));
        $to = (string) ($request->input('to', date('Y-m-d')));
        $sums = FinanceInsightService::categorySums((int) $pair['id'], $from, $to);
        Response::success([
            'categories' => $this->breakdown($sums, 13),
            'total' => round(array_sum($sums), 2),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * GET /finance/trends?period=monthly&months=6 | period=daily
     */
    public function trends(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];
        $period = (string) $request->input('period', 'monthly');

        if ($period === 'daily') {
            $series = [];
            $today = (int) date('j');
            for ($d = 1; $d <= $today; $d++) {
                $day = date('Y-m-' . str_pad((string) $d, 2, '0', STR_PAD_LEFT));
                $series[] = [
                    'label' => (string) $d,
                    'amount' => round(Expense::totalsForPairBetween($pairId, $day, $day)['total'], 2),
                ];
            }
        } else {
            $months = max(3, min((int) $request->input('months', 6), 12));
            $series = [];
            for ($i = $months - 1; $i >= 0; $i--) {
                $first = date('Y-m-01', strtotime('-' . $i . ' months'));
                $last = date('Y-m-t', strtotime($first));
                $series[] = [
                    'label' => date('M', strtotime($first)),
                    'amount' => round(Expense::totalsForPairBetween($pairId, $first, $last)['total'], 2),
                ];
            }
        }

        Response::success(['period' => $period, 'series' => $series]);
    }

    private function breakdown(array $categorySums, int $limit = 13): array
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
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to view analytics.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
