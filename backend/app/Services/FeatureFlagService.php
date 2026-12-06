<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\FeatureFlag;
use Emberlyn\Models\SystemLog;

/**
 * Phase 15 — Feature flag management.
 *
 * Flags control runtime behavior: AI on/off, vault disable, finance toggle,
 * beta rollouts and A/B tests. Scopes: global, user, couple, percentage.
 */
final class FeatureFlagService
{
    /**
     * Set or update a flag.
     */
    public static function set(string $key, string $value, string $scope = 'global', ?int $entityId = null, int $percentage = 100, ?string $description = null, ?int $updatedBy = null): void
    {
        FeatureFlag::set($key, $value, $scope, $entityId, $percentage, $description, $updatedBy);
        SystemLog::write('app', 'info', "Feature flag updated: {$key} = {$value} ({$scope})", null, ['flag' => $key, 'value' => $value, 'scope' => $scope]);
    }

    /**
     * Get a flag value (global scope by default). null when unset.
     */
    public static function get(string $key, ?int $entityId = null): ?string
    {
        return FeatureFlag::resolve($key, 'global', $entityId);
    }

    /**
     * Is a feature enabled? Handles 'on'/'off' and percentage rollouts.
     */
    public static function isEnabled(string $key, string $scope = 'global', ?int $entityId = null): bool
    {
        $value = FeatureFlag::resolve($key, $scope, $entityId);
        if ($value === null) {
            return false;
        }
        return $value === 'on' || $value === '1' || $value === 'true';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(int $limit = 500): array
    {
        return FeatureFlag::all($limit);
    }

    /**
     * Seed the default global flags on first run.
     */
    public static function seedDefaults(?int $adminId = null): void
    {
        $defaults = [
            'ai.enabled' => (config('ai.enabled', false) ? 'on' : 'off'),
            'ai.chat' => 'on',
            'vault.enabled' => 'on',
            'finance.enabled' => 'on',
            'notifications.enabled' => 'on',
            'beta.new_planner_ui' => 'off',
            'ab.test_checkout_v2' => 'off',
        ];
        foreach ($defaults as $key => $value) {
            FeatureFlag::set($key, $value, 'global', null, 100, 'Default flag', $adminId);
        }
    }
}
