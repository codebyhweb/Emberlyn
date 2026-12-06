<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Services\LLM\LLMProviderService;

/**
 * Routes each request to the best model tier.
 *
 * Tiers (config 'ai.models'): fast / reasoning / summary / planning.
 * Task→tier mapping lives in config 'ai.tasks'. Content heuristics can
 * escalate a message to the reasoning model when it looks complex.
 */
final class ModelRouterService
{
    /**
     * Resolve the concrete model for a named task.
     */
    public static function forTask(string $task): string
    {
        $tier = (string) config('ai.tasks.' . $task, 'fast');
        return self::modelForTier($tier);
    }

    /**
     * Resolve the concrete model for a tier key (fast/reasoning/summary/planning).
     */
    public static function modelForTier(string $tier): string
    {
        $model = (string) config('ai.models.' . $tier, '');
        if ($model !== '') {
            return $model;
        }
        return (string) config('ai.models.fast', 'deepseek-chat');
    }

    /**
     * Content-aware routing used by /ai/chat when the client did not
     * specify an assistant (or sent a free-form message).
     */
    public static function forMessage(string $content, string $assistant = 'general'): string
    {
        $assistantTask = match ($assistant) {
            'coach' => 'coach',
            'memory' => 'memory_summary',
            'planner' => 'planner',
            'finance' => 'finance',
            'conversation' => 'conversation',
            default => 'quick_chat',
        };
        return self::forTask($assistantTask);
    }

    /**
     * Escalate a quick message to the reasoning model when it is long
     * or asks for analysis/advice. Used to keep casual chat cheap while
     * deep questions still get the strong model.
     */
    public static function shouldEscalate(string $content): bool
    {
        if (mb_strlen(trim($content)) >= 240) {
            return true;
        }
        return (bool) preg_match(
            '/\b(why|explain|analy[sz]e|advice|help me (understand|decide)|how should|compare|plan|reason|therap|argue|conflict)\b/i',
            $content
        );
    }

    /**
     * Catalog for the frontend model indicators + routing transparency.
     *
     * @return array{provider: string, models: array<int, string>, tiers: array<string, string>, tasks: array<string, string>}
     */
    public static function catalog(): array
    {
        $provider = LLMProviderService::provider();
        return [
            'provider' => $provider->name(),
            'models' => $provider->models(),
            'tiers' => [
                'fast' => self::modelForTier('fast'),
                'reasoning' => self::modelForTier('reasoning'),
                'summary' => self::modelForTier('summary'),
                'planning' => self::modelForTier('planning'),
            ],
            'tasks' => [
                'quick_chat' => self::forTask('quick_chat'),
                'coach' => self::forTask('coach'),
                'memory_summary' => self::forTask('memory_summary'),
                'planner' => self::forTask('planner'),
                'finance' => self::forTask('finance'),
                'conversation' => self::forTask('conversation'),
                'anniversary' => self::forTask('anniversary'),
                'insights' => self::forTask('insights'),
                'recommendations' => self::forTask('recommendations'),
            ],
        ];
    }
}
