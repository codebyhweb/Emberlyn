<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * Compact recurrence engine for tasks and events.
 *
 * Rules are small RRULE strings, e.g.:
 *   FREQ=DAILY
 *   FREQ=WEEKLY
 *   FREQ=WEEKLY;BYDAY=MO,WE,FR
 *   FREQ=MONTHLY
 *   FREQ=YEARLY
 *
 * Recurring items are expanded on read (never materialized into rows), so
 * calendar queries stay O(window) and don't bloat storage.
 */
final class RecurrenceService
{
    /**
     * Expand occurrences of a recurring item within [from, to].
     *
     * @return array<int, array{start: string, end: ?string}>
     */
    public static function occurrences(string $rule, string $baseStart, ?string $baseEnd, string $from, string $to, int $cap = 500): array
    {
        $parsed = self::parse($rule);
        if ($parsed === null) {
            return [['start' => $baseStart, 'end' => $baseEnd]];
        }

        $duration = null;
        if ($baseEnd !== null && $baseEnd !== '') {
            $duration = max(0, strtotime($baseEnd) - strtotime($baseStart));
        }

        $out = [];
        $count = 0;
        $cursor = new \DateTime($baseStart);

        while (true) {
            $startStr = $cursor->format('Y-m-d H:i:s');
            if ($startStr > $to) {
                break;
            }
            if ($startStr >= $from) {
                $out[] = [
                    'start' => $startStr,
                    'end' => $duration !== null ? date('Y-m-d H:i:s', strtotime($startStr) + $duration) : null,
                ];
                $count++;
                if ($count >= $cap) {
                    break;
                }
            }
            if (!self::advance($cursor, $parsed['freq'], $parsed['byDay'])) {
                break;
            }
        }
        return $out;
    }

    /**
     * The next occurrence date (YYYY-MM-DD) strictly after $after — used to
     * reschedule recurring tasks on completion.
     */
    public static function nextDate(string $rule, string $after): ?string
    {
        $parsed = self::parse($rule);
        if ($parsed === null) {
            return null;
        }
        $cursor = new \DateTime($after . ' 00:00:00');
        if (!self::advance($cursor, $parsed['freq'], $parsed['byDay'])) {
            return null;
        }
        return $cursor->format('Y-m-d');
    }

    /**
     * @return array{freq: string, byDay: array<int, string>}|null
     */
    public static function parse(string $rule): ?array
    {
        $freq = null;
        $byDay = [];
        foreach (explode(';', $rule) as $part) {
            $pair = explode('=', $part, 2);
            $key = strtoupper(trim($pair[0] ?? ''));
            $value = strtoupper(trim($pair[1] ?? ''));
            if ($key === 'FREQ') {
                $freq = match ($value) {
                    'DAILY' => 'daily',
                    'WEEKLY' => 'weekly',
                    'MONTHLY' => 'monthly',
                    'YEARLY' => 'yearly',
                    default => null,
                };
            } elseif ($key === 'BYDAY') {
                $byDay = array_values(array_filter(array_map('trim', explode(',', $value))));
            }
        }
        if ($freq === null) {
            return null;
        }
        return ['freq' => $freq, 'byDay' => $byDay];
    }

    /**
     * Advance a DateTime cursor to the next occurrence.
     */
    private static function advance(\DateTime $cursor, string $freq, array $byDay): bool
    {
        if ($freq === 'weekly' && $byDay !== []) {
            $dayNames = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'];
            for ($i = 0; $i < 8; $i++) {
                $cursor->modify('+1 day');
                if (in_array($dayNames[(int) $cursor->format('w')], $byDay, true)) {
                    return true;
                }
            }
            return false;
        }
        return match ($freq) {
            'daily' => (bool) $cursor->modify('+1 day'),
            'weekly' => (bool) $cursor->modify('+1 week'),
            'monthly' => (bool) $cursor->modify('+1 month'),
            'yearly' => (bool) $cursor->modify('+1 year'),
            default => false,
        };
    }
}
