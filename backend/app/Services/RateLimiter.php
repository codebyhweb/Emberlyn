<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Core\Request;
use Emberlyn\Core\Response;

/**
 * Fixed-window rate limiter backed by MySQL.
 *
 * Usable both as a route middleware (per request) and as a service for
 * custom rules (e.g. per-user daily pairing request cap).
 */
final class RateLimiter
{
    public function handle(Request $request, callable $next): void
    {
        self::check(
            $request->path(),
            $request->ip(),
            (int) config('security.rate_limit.window_seconds'),
            (int) config('security.rate_limit.max_requests')
        );
        $next();
    }

    /**
     * Record a hit for (route, identifier) within a sliding fixed window.
     * Responds 429 and stops execution when the cap is exceeded.
     */
    public static function check(string $route, string $identifier, int $windowSeconds, int $maxRequests): void
    {
        if ($maxRequests <= 0) {
            return;
        }

        $db = Database::connection();
        $now = time();
        $nowSql = date('Y-m-d H:i:s', $now);
        $windowStartSql = date('Y-m-d H:i:s', $now - $windowSeconds);

        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                'SELECT id, hit_count, window_started_at FROM rate_limits
                 WHERE identifier = :identifier AND route = :route LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['identifier' => $identifier, 'route' => $route]);
            $row = $stmt->fetch();

            if ($row === false) {
                $insert = $db->prepare(
                    'INSERT INTO rate_limits (identifier, route, hit_count, window_started_at, updated_at)
                     VALUES (:identifier, :route, 1, :window_started_at, :updated_at)'
                );
                $insert->execute([
                    'identifier' => $identifier,
                    'route' => $route,
                    'window_started_at' => $nowSql,
                    'updated_at' => $nowSql,
                ]);
                $db->commit();
                return;
            }

            // Window expired: reset the counter.
            if (strtotime((string) $row['window_started_at']) < $now - $windowSeconds) {
                $update = $db->prepare(
                    'UPDATE rate_limits SET hit_count = 1, window_started_at = :window_started_at, updated_at = :updated_at WHERE id = :id'
                );
                $update->execute([
                    'window_started_at' => $nowSql,
                    'updated_at' => $nowSql,
                    'id' => $row['id'],
                ]);
                $db->commit();
                return;
            }

            if ((int) $row['hit_count'] >= $maxRequests) {
                $db->rollBack();
                Response::error('Too many requests. Please try again later.', 'RATE_LIMITED', 429);
            }

            $update = $db->prepare('UPDATE rate_limits SET hit_count = hit_count + 1, updated_at = :updated_at WHERE id = :id');
            $update->execute(['updated_at' => $nowSql, 'id' => $row['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
