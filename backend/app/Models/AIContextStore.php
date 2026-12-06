<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 7 — Cached couple context snapshot used for prompt injection.
 * Lets the AIE reuse an expensive context assembly for a short TTL.
 */
final class AIContextStore
{
    public static function get(int $pairId, string $contextType): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM ai_context_store WHERE pair_id = :pair_id AND context_type = :context_type LIMIT 1'
        );
        $stmt->execute(['pair_id' => $pairId, 'context_type' => $contextType]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        if ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time()) {
            return null;
        }
        $decoded = json_decode((string) $row['data'], true);
        return is_array($decoded) ? $decoded : null;
    }

    public static function put(int $pairId, string $contextType, array $data, ?int $ttlSeconds = null): void
    {
        $ttl = $ttlSeconds ?? (int) config('ai.context_ttl_seconds', 300);
        $expires = $ttl > 0 ? date('Y-m-d H:i:s', time() + $ttl) : null;
        $stmt = Database::connection()->prepare(
            'INSERT INTO ai_context_store (uuid, pair_id, context_type, data, expires_at)
             VALUES (:uuid, :pair_id, :context_type, :data, :expires_at)
             ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'pair_id' => $pairId,
            'context_type' => $contextType,
            'data' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'expires_at' => $expires,
        ]);
    }
}
