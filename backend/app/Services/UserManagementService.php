<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Core\JWT;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Session as UserSession;
use Emberlyn\Models\Subscription;
use Emberlyn\Models\User;

/**
 * Phase 12 — User administration: search, profiles, lifecycle actions.
 */
final class UserManagementService
{
    /**
     * Search users with filters + pagination.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function search(array $params): array
    {
        $where = ['1=1'];
        $bind = [];

        $q = (string) ($params['q'] ?? '');
        if ($q !== '') {
            $where[] = '(u.name LIKE :q OR u.email LIKE :q2)';
            $bind['q'] = '%' . $q . '%';
            $bind['q2'] = '%' . $q . '%';
        }
        if (!empty($params['id'])) {
            $where[] = 'u.id = :id';
            $bind['id'] = (int) $params['id'];
        }
        if (!empty($params['email'])) {
            $where[] = 'u.email = :email';
            $bind['email'] = strtolower((string) $params['email']);
        }
        if (!empty($params['status']) && in_array($params['status'], ['active', 'banned'], true)) {
            $where[] = 'u.status = :status';
            $bind['status'] = $params['status'];
        }
        if (!empty($params['verified'])) {
            $where[] = 'u.is_verified = 1';
        }
        if (!empty($params['from'])) {
            $where[] = 'u.created_at >= :from';
            $bind['from'] = $params['from'] . ' 00:00:00';
        }
        if (!empty($params['to'])) {
            $where[] = 'u.created_at <= :to';
            $bind['to'] = $params['to'] . ' 23:59:59';
        }

        $limit = max(1, min((int) ($params['limit'] ?? 50), 500));
        $offset = max(0, (int) ($params['offset'] ?? 0));

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM users u WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT u.id, u.uuid, u.name, u.email, u.status, u.is_verified, u.deleted_at, u.created_at,
                    (SELECT COUNT(*) FROM sessions s WHERE s.user_id = u.id AND s.revoked = 0) AS active_sessions,
                    (SELECT status FROM pairs p WHERE (p.user_a_id = u.id OR p.user_b_id = u.id) AND p.status = "accepted" LIMIT 1) AS paired
             FROM users u
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY u.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => (int) $count->fetchColumn()];
    }

    /**
     * Full user profile + activity summary across modules.
     *
     * @return array<string, mixed>|null
     */
    public static function profile(int $userId): ?array
    {
        $user = User::findById($userId);
        if ($user === null) {
            return null;
        }
        $db = Database::connection();
        $count = static function (string $sql, array $bind) use ($db): int {
            $stmt = $db->prepare($sql);
            $stmt->execute($bind);
            return (int) $stmt->fetchColumn();
        };

        $pair = Pair::activeForUser($userId);
        $pairId = $pair !== null ? (int) $pair['id'] : null;

        $aiMessages = 0;
        if ($pairId !== null) {
            $aiMessages = $count(
                'SELECT COUNT(*) FROM ai_messages m JOIN ai_conversations c ON c.id = m.conversation_id WHERE c.pair_id = :p',
                ['p' => $pairId]
            );
        }

        $lastLogin = null;
        $stmt = $db->prepare('SELECT MAX(created_at) FROM sessions WHERE user_id = :id AND revoked = 0');
        $stmt->execute(['id' => $userId]);
        $last = $stmt->fetchColumn();
        if ($last !== false && $last !== null) {
            $lastLogin = $last;
        }

        return [
            'user' => [
                'id' => (int) $user['id'],
                'uuid' => $user['uuid'],
                'name' => $user['name'],
                'email' => $user['email'],
                'status' => $user['status'],
                'is_verified' => (int) $user['is_verified'] === 1,
                'deleted_at' => $user['deleted_at'],
                'invite_code' => $user['invite_code'],
                'created_at' => Goal::toIso($user['created_at']),
            ],
            'account' => [
                'last_login' => $lastLogin,
                'device_count' => UserSession::countActiveForUser($userId),
                'active_sessions' => UserSession::countActiveForUser($userId),
            ],
            'activity' => [
                'messages_sent' => $count('SELECT COUNT(*) FROM messages WHERE sender_id = :id', ['id' => $userId]),
                'memories_created' => $count('SELECT COUNT(*) FROM moments WHERE created_by = :id', ['id' => $userId]),
                'moods_logged' => $count('SELECT COUNT(*) FROM moods WHERE user_id = :id', ['id' => $userId]),
                'tasks_completed' => $count('SELECT COUNT(*) FROM tasks WHERE (created_by = :id OR assigned_to = :id) AND status = "completed"', ['id' => $userId]),
                'expenses_added' => $count('SELECT COUNT(*) FROM expenses WHERE paid_by = :id', ['id' => $userId]),
                'ai_messages' => $aiMessages,
                'vault_items' => $count('SELECT COUNT(*) FROM vault_items WHERE user_id = :id', ['id' => $userId]),
                'support_tickets' => $count('SELECT COUNT(*) FROM support_tickets WHERE user_id = :id', ['id' => $userId]),
            ],
            'subscription' => $pairId !== null ? SubscriptionService::status($pairId) : ['active' => false, 'subscription' => null, 'entitlements' => []],
            'pair_id' => $pairId,
        ];
    }

    public static function suspend(int $userId): void
    {
        User::setStatus($userId, User::STATUS_BANNED);
        UserSession::revokeAllForUser($userId);
    }

    public static function reactivate(int $userId): void
    {
        User::setStatus($userId, User::STATUS_ACTIVE);
    }

    public static function softDelete(int $userId): void
    {
        $db = Database::connection();
        $db->prepare('UPDATE users SET status = "banned", deleted_at = NOW(), updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $userId]);
        UserSession::revokeAllForUser($userId);
    }

    public static function verify(int $userId): void
    {
        Database::connection()->prepare('UPDATE users SET is_verified = 1, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $userId]);
    }

    /**
     * One-time password reset token for a mobile user.
     */
    public static function resetLink(int $userId): string
    {
        return JWT::encode(['sub' => $userId, 'scope' => 'user_reset'], (string) config('jwt.secret'), 3600);
    }
}
