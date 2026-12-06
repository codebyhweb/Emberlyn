<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AnalyticsSession;

/**
 * Phase 13 — Analytics ingestion: validated event tracking + sessions.
 *
 * Extends the Phase 10 AnalyticsService with a validated event catalog and
 * device/os/version/country-enriched session tracking.
 */
final class AnalyticsIngestionService
{
    /**
     * Validate an event name against the catalog and track it.
     * Returns true when accepted; false when the event is unknown (dropped).
     */
    public static function track(
        string $eventName,
        string $category,
        ?int $userId = null,
        ?int $coupleId = null,
        ?array $metadata = null
    ): bool {
        $catalog = (array) config('analytics.event_catalog', []);
        $known = false;
        foreach ($catalog as $cat => $events) {
            if (in_array($eventName, (array) $events, true)) {
                $known = true;
                if ($category === '') {
                    $category = $cat;
                }
                break;
            }
        }
        if (!$known) {
            return false;
        }
        AnalyticsService::track($eventName, $category, $userId, $coupleId, $metadata);
        return true;
    }

    /**
     * Open a session. Returns the session row (id) for later close().
     */
    public static function startSession(
        ?int $userId,
        ?int $coupleId,
        string $device = '',
        string $os = '',
        string $appVersion = '',
        string $countryCode = '',
        ?string $startedAt = null
    ): array {
        return AnalyticsSession::create([
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'started_at' => $startedAt ?? date('Y-m-d H:i:s'),
            'device' => $device !== '' ? $device : null,
            'os' => $os !== '' ? $os : null,
            'app_version' => $appVersion !== '' ? $appVersion : null,
            'country_code' => $countryCode !== '' ? $countryCode : null,
        ]);
    }

    public static function endSession(int $sessionId, ?string $endedAt = null): void
    {
        $ended = $endedAt ?? date('Y-m-d H:i:s');
        $row = AnalyticsSession::findById($sessionId);
        if ($row === null) {
            return;
        }
        $duration = max(0, (int) (strtotime($ended) - strtotime((string) $row['started_at'])));
        AnalyticsSession::end($sessionId, $ended, $duration);
    }
}
