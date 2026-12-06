<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\EngagementEventLog;
use Emberlyn\Models\NotificationRule;

/**
 * The Emberlyn Engagement Engine's event bus.
 *
 *   Module Action → EventDispatcher::dispatch() → Rule Engine → Queue → Delivery
 *
 * Synchronous by default (rules + queue insert happen inline). Heavy work is
 * left to background workers via the queue. dispatch() is cheap: one log row
 * + a handful of rule lookups.
 */
final class EventDispatcher
{
    /**
     * Fire an engagement event.
     *
     * @param array<string, mixed> $metadata Event context used by rule conditions
     *   and template variables (e.g. mood, title, name, days).
     */
    public static function dispatch(string $eventType, ?int $userId, ?int $coupleId, array $metadata = []): void
    {
        if ($coupleId === null || $coupleId <= 0) {
            return;
        }

        // 1. Record on the event bus (audit + analytics).
        EngagementEventLog::record($eventType, $userId, $coupleId, $metadata);

        // 2. Rule engine: find matching rules and enqueue notifications.
        $rules = NotificationRule::forEvent($eventType);
        foreach ($rules as $rule) {
            if (!self::conditionMatches($rule['condition'], $metadata)) {
                continue;
            }
            $templateId = $rule['template_id'] ?? 'general';
            $vars = self::templateVars($metadata);

            $title = TemplateEngine::titleFor((string) $templateId);
            $message = TemplateEngine::render((string) $templateId, $vars);

            $recipient = $userId;
            // Memory events notify the partner; other events notify the actor.
            if ($eventType === 'memory_created' && isset($metadata['partner_id'])) {
                $recipient = (int) $metadata['partner_id'];
            }
            $category = $rule['category'] ?? 'activity';
            $channel = $rule['channel'] ?? 'in_app';

            if ($recipient !== null && NotificationService::mayNotify($recipient, $category, $channel)) {
                NotificationService::enqueue(
                    $recipient,
                    $coupleId,
                    $category,
                    (string) $templateId,
                    $title,
                    $message,
                    $metadata,
                    $channel
                );
            }
        }
    }

    /**
     * Simple condition matcher: {"field": "value"} or {"field": ["a","b"]}
     * passes when metadata[field] equals / is contained in the condition.
     *
     * @param array<string, mixed> $condition
     * @param array<string, mixed> $metadata
     */
    public static function conditionMatches(array $condition, array $metadata): bool
    {
        foreach ($condition as $field => $expected) {
            if (!array_key_exists($field, $metadata)) {
                return false;
            }
            $actual = $metadata[$field];
            if (is_array($expected)) {
                if (!in_array($actual, $expected, true)) {
                    return false;
                }
            } elseif ($actual != $expected) { // loose compare for int/string
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, scalar|null>
     */
    private static function templateVars(array $metadata): array
    {
        $vars = [];
        foreach (['name', 'title', 'days', 'mood', 'starter', 'streak_days', 'type'] as $key) {
            if (array_key_exists($key, $metadata)) {
                $value = $metadata[$key];
                $vars[$key] = is_scalar($value) || $value === null ? $value : null;
            }
        }
        return $vars;
    }
}
