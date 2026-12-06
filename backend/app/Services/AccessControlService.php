<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\JWT;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;

/**
 * Vault access control.
 *
 * Every vault request passes through:
 *   JWT (AuthMiddleware) → couple verification → vault permission check →
 *   locked-item unlock token check → file access.
 *
 * Locked items (and locked folders' contents) require a short-lived vault
 * unlock token (scope=vault, ~15 min) obtained from POST /vault/unlock with
 * the user's PIN. The token is presented via the X-Vault-Token header.
 */
final class AccessControlService
{
    public const VAULT_HEADER = 'X-Vault-Token';

    /**
     * Verify the caller has an active pair. Returns [pair, partnerId].
     *
     * @return array{0: array<string, mixed>, 1: int}
     */
    public static function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to use the Vault.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }

    /**
     * Issue a short-lived vault unlock token bound to the user.
     *
     * @return array{token: string, expires_in: int}
     */
    public static function issueUnlockToken(int $userId): array
    {
        $ttl = max(60, (int) config('vault.unlock_ttl', 900));
        $token = JWT::encode(['sub' => $userId, 'scope' => 'vault'], (string) config('jwt.secret'), $ttl);
        return ['token' => $token, 'expires_in' => $ttl];
    }

    /**
     * Is the vault currently unlocked for this user?
     */
    public static function isUnlocked(int $userId, ?string $token): bool
    {
        if ($token === null || $token === '') {
            return false;
        }
        $payload = JWT::decode($token, (string) config('jwt.secret'));
        if ($payload === null) {
            return false;
        }
        return isset($payload['scope']) && $payload['scope'] === 'vault' && (int) ($payload['sub'] ?? 0) === $userId;
    }

    /**
     * Enforce access to an item. Denies when the item is locked and no valid
     * unlock token is presented. Logs denied attempts.
     */
    public static function assertItemAccess(array $item, array $user, ?string $vaultToken): void
    {
        if ((int) $item['is_locked'] === 1 && !self::isUnlocked((int) $user['id'], $vaultToken)) {
            VaultAccessLog::record(
                (int) $user['id'],
                'denied',
                (int) $item['id'],
                $_SERVER['REMOTE_ADDR'] ?? null
            );
            Response::error('This item is locked. Unlock the Vault first.', 'VAULT_LOCKED', 423);
        }
    }
}
