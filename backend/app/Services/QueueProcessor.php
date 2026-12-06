<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\NotificationQueue;
use Emberlyn\Models\Pair;
use Emberlyn\Models\ScheduledReminder;

/**
 * Background queue processor.
 *
 * Run by the CLI worker:  php backend/bin/worker.php
 * - Claims due notification rows, delivers them (in-app + push), retries
 *   failures up to a cap, and marks failures.
 * - Also fans out due scheduled reminders to both partners.
 */
final class QueueProcessor
{
    public const MAX_ATTEMPTS = 3;

    /**
     * Process due notifications. Returns the number handled.
     */
    public static function processDue(int $limit = 200): int
    {
        $rows = NotificationQueue::claimDue($limit);
        $handled = 0;
        foreach ($rows as $row) {
            $handled++;
            try {
                if (NotificationService::deliver($row)) {
                    NotificationQueue::markSent((int) $row['id']);
                } else {
                    NotificationQueue::retryAsPending((int) $row['id'], self::MAX_ATTEMPTS);
                }
            } catch (\Throwable $e) {
                NotificationQueue::markFailed((int) $row['id'], $e->getMessage());
            }
        }
        return $handled;
    }

    /**
     * Fan out scheduled reminders that are due within the polling window.
     * One-time reminders are deactivated after dispatch.
     */
    public static function processDueReminders(int $windowMinutes = 5): int
    {
        $from = date('Y-m-d H:i:s');
        $to = date('Y-m-d H:i:s', time() + $windowMinutes * 60);
        $reminders = ScheduledReminder::dueBetween($from, $to);
        $handled = 0;
        foreach ($reminders as $reminder) {
            $coupleId = (int) $reminder['couple_id'];
            $pair = Pair::findById($coupleId);
            if ($pair === null) {
                continue;
            }
            $memberIds = [(int) $pair['user_a_id'], (int) $pair['user_b_id']];
            $category = match ($reminder['reminder_type']) {
                'checkin' => 'emotional',
                'bill' => 'activity',
                'anniversary' => 'emotional',
                'memory' => 'emotional',
                default => 'activity',
            };
            $templateId = match ($reminder['reminder_type']) {
                'checkin' => 'checkin_reminder',
                'memory' => 'memory_reminder',
                default => 'general',
            };
            $message = $reminder['message'] !== null && $reminder['message'] !== ''
                ? $reminder['message']
                : TemplateEngine::render($templateId, ['days' => 0]);

            foreach ($memberIds as $userId) {
                NotificationService::enqueue(
                    $userId,
                    $coupleId,
                    $category,
                    $reminder['reminder_type'],
                    (string) $reminder['title'],
                    $message,
                    ['reminder_id' => $reminder['id']],
                    'in_app',
                    $from
                );
            }
            // One-time reminders are spent once fanned out.
            ScheduledReminder::deactivate((int) $reminder['id']);
            $handled++;
        }
        return $handled;
    }
}
