<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;

/**
 * Generates data-driven finance insights from stored spending/budget/savings data.
 * These strings feed the finance dashboard and the future AI assistant.
 */
final class FinanceInsightService
{
    /**
     * Category spending deltas between two windows.
     *
     * @return array<int, array{type: string, message: string}>
     */
    public static function categoryChanges(int $pairId, string $from, string $to, string $prevFrom, string $prevTo, float $minAmount = 0): array
    {
        $current = self::categorySums($pairId, $from, $to);
        $previous = self::categorySums($pairId, $prevFrom, $prevTo);
        $insights = [];
        foreach ($current as $category => $amount) {
            if ($amount < $minAmount) {
                continue;
            }
            $prev = $previous[$category] ?? 0.0;
            $delta = $prev > 0 ? (int) round(($amount - $prev) / $prev * 100) : null;
            if ($delta !== null && abs($delta) >= 10) {
                $insights[] = [
                    'type' => $delta > 0 ? 'warning' : 'positive',
                    'message' => ucfirst($category) . ' spending '
                        . ($delta > 0 ? 'increased' : 'decreased')
                        . ' by ' . abs($delta) . '% this period.',
                ];
            }
        }
        return $insights;
    }

    /**
     * Overspend / near-limit warnings from hydrated budgets.
     *
     * @param array<int, array<string, mixed>> $budgets
     * @return array<int, array{type: string, message: string}>
     */
    public static function budgetWarnings(array $budgets): array
    {
        $insights = [];
        foreach ($budgets as $budget) {
            $percent = (int) ($budget['percent_used'] ?? 0);
            if ($percent >= 100) {
                $insights[] = [
                    'type' => 'warning',
                    'message' => $budget['title'] . ' exceeded its budget (' . $percent . '% used).',
                ];
            } elseif ($percent >= 80) {
                $insights[] = [
                    'type' => 'info',
                    'message' => $budget['title'] . ' is at ' . $percent . '% of its budget.',
                ];
            }
        }
        return $insights;
    }

    /**
     * Savings progress + total-saved notes from hydrated goals.
     *
     * @param array<int, array<string, mixed>> $savings
     * @return array<int, array{type: string, message: string}>
     */
    public static function savingsNotes(array $savings, float $savedThisPeriod): array
    {
        $insights = [];
        if ($savedThisPeriod > 0) {
            $insights[] = [
                'type' => 'positive',
                'message' => 'You saved ' . self::money($savedThisPeriod) . ' this period. Keep it up!',
            ];
        }
        foreach ($savings as $goal) {
            if ($goal['status'] === 'active' && $goal['progress_percent'] >= 50) {
                $insights[] = [
                    'type' => 'info',
                    'message' => $goal['goal_name'] . ' is ' . $goal['progress_percent'] . '% complete.',
                ];
            }
        }
        return $insights;
    }

    /**
     * Per-category expense sums within a window.
     *
     * @return array<string, float>
     */
    public static function categorySums(int $pairId, string $from, string $to): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT category, SUM(amount) AS total FROM expenses
             WHERE pair_id = :pair_id AND expense_date BETWEEN :from AND :to
             GROUP BY category ORDER BY total DESC'
        );
        $stmt->execute(['pair_id' => $pairId, 'from' => $from, 'to' => $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['category']] = (float) $row['total'];
        }
        return $out;
    }

    public static function money(float $amount): string
    {
        return number_format($amount, 0);
    }
}
