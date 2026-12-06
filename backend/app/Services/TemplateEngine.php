<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * Renders notification templates with {placeholder} variables.
 * Templates live in config('engagement.templates') so they can be edited
 * without code changes; localization can wrap this later.
 */
final class TemplateEngine
{
    /**
     * Render a named template. Falls back to a plain interpolated message.
     *
     * @param array<string, scalar|null> $vars
     */
    public static function render(string $templateId, array $vars = []): string
    {
        $templates = (array) config('engagement.templates', []);
        $template = isset($templates[$templateId]) ? (string) $templates[$templateId] : $templateId;
        return self::interpolate($template, $vars);
    }

    /**
     * Substitute {key} placeholders from $vars.
     *
     * @param array<string, scalar|null> $vars
     */
    public static function interpolate(string $template, array $vars = []): string
    {
        $search = [];
        $replace = [];
        foreach ($vars as $key => $value) {
            $search[] = '{' . $key . '}';
            $replace[] = (string) ($value ?? '');
        }
        return str_replace($search, $replace, $template);
    }

    /**
     * A human-friendly default title for a template id.
     */
    public static function titleFor(string $templateId): string
    {
        return match ($templateId) {
            'mood_support' => 'We’re here for you',
            'task_completed' => 'Task complete',
            'partner_memory' => 'A new memory',
            'expense_added' => 'Finance update',
            'inactivity' => 'We miss you',
            'no_chat' => 'A gentle nudge',
            'anniversary' => 'Anniversary',
            'streak_milestone' => 'Streak milestone',
            'checkin_reminder' => 'Daily check-in',
            'memory_reminder' => 'Capture a moment',
            default => 'Emberlyn',
        };
    }
}
