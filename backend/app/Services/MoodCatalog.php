<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * The canonical mood catalog — the single source of truth for labels, emoji,
 * colors and valence used by both the API and the scoring engine.
 */
final class MoodCatalog
{
    public const MOODS = [
        'happy' => ['label' => 'Happy', 'emoji' => '😊', 'color' => '#34D399', 'valence' => 1.0],
        'excited' => ['label' => 'Excited', 'emoji' => '🤩', 'color' => '#FBBF24', 'valence' => 1.0],
        'loved' => ['label' => 'Loved', 'emoji' => '😍', 'color' => '#F472B6', 'valence' => 1.0],
        'calm' => ['label' => 'Calm', 'emoji' => '😌', 'color' => '#60A5FA', 'valence' => 0.5],
        'grateful' => ['label' => 'Grateful', 'emoji' => '🙏', 'color' => '#A78BFA', 'valence' => 0.5],
        'tired' => ['label' => 'Tired', 'emoji' => '😴', 'color' => '#94A3B8', 'valence' => -0.5],
        'stressed' => ['label' => 'Stressed', 'emoji' => '😣', 'color' => '#F87171', 'valence' => -1.0],
        'lonely' => ['label' => 'Lonely', 'emoji' => '🥺', 'color' => '#818CF8', 'valence' => -0.5],
        'sad' => ['label' => 'Sad', 'emoji' => '😢', 'color' => '#60A5FA', 'valence' => -1.0],
        'angry' => ['label' => 'Angry', 'emoji' => '😠', 'color' => '#EF4444', 'valence' => -1.0],
        'frustrated' => ['label' => 'Frustrated', 'emoji' => '😤', 'color' => '#F97316', 'valence' => -0.5],
        'anxious' => ['label' => 'Anxious', 'emoji' => '😰', 'color' => '#F59E0B', 'valence' => -1.0],
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return self::MOODS;
    }

    /**
     * @return array<int, string>
     */
    public static function types(): array
    {
        return array_keys(self::MOODS);
    }

    public static function get(string $type): ?array
    {
        return self::MOODS[$type] ?? null;
    }

    public static function isValid(string $type): bool
    {
        return isset(self::MOODS[$type]);
    }

    public static function valence(string $type): float
    {
        return self::MOODS[$type]['valence'] ?? 0.0;
    }

    /**
     * @return array<int, string>
     */
    public static function negativeTypes(): array
    {
        $negative = [];
        foreach (self::MOODS as $type => $meta) {
            if ($meta['valence'] < 0.0) {
                $negative[] = $type;
            }
        }
        return $negative;
    }
}
