<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Config\Database;
use Emberlyn\Models\Pair;
use Emberlyn\Models\User;

/**
 * Phase 12 — Couple administration: search, profiles, lifecycle actions.
 */
final class CoupleManagementService
{
    /**
     * Search couples with pagination.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function search(array $params): array
    {
        $where = ['1=1'];
        $bind = [];
        $q = (string) ($params['q'] ?? '');
        if ($q !== '') {
            $where[] = '(a.name LIKE :q OR b.name LIKE :q2 OR a.email LIKE :q3 OR b.email LIKE :q4)';
            $bind['q'] = '%' . $q . '%';
            $bind['q2'] = '%' . $q . '%';
            $bind['q3'] = '%' . $q . '%';
            $bind['q4'] = '%' . $q . '%';
        }
        if (!empty($params['status']) && in_array($params['status'], ['accepted', 'ended', 'pending', 'rejected'], true)) {
            $where[] = 'p.status = :status';
            $bind['status'] = $params['status'];
        }
        if (!empty($params['suspended'])) {
            $where[] = 'p.admin_suspended = 1';
        }

        $limit = max(1, min((int) ($params['limit'] ?? 50), 500));
        $offset = max(0, (int) ($params['offset'] ?? 0));

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM pairs p WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.uuid, p.status, p.paired_at, p.admin_suspended, p.created_at,
                    a.id AS user_a_id, a.name AS name_a, a.email AS email_a,
                    b.id AS user_b_id, b.name AS name_b, b.email AS email_b
             FROM pairs p
             JOIN users a ON a.id = p.user_a_id
             JOIN users b ON b.id = p.user_b_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.id DESC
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
     * Full couple profile + metrics across modules.
     *
     * @return array<string, mixed>|null
     */
    public static function profile(int $pairId): ?array
    {
        $pair = Pair::findById($pairId);
        if ($pair === null) {
            return null;
        }
        $userA = User::findById((int) $pair['user_a_id']);
        $userB = User::findById((int) $pair['user_b_id']);

        $db = Database::connection();
        $count = static function (string $sql, array $bind) use ($db): int {
            $stmt = $db->prepare($sql);
            $stmt->execute($bind);
            return (int) $stmt->fetchColumn();
        };
        $messages = $count(
            'SELECT COUNT(*) FROM messages m JOIN chat_threads t ON t.id = m.thread_id WHERE t.pair_id = :p',
            ['p' => $pairId]
        );
        $memories = $count('SELECT COUNT(*) FROM moments WHERE pair_id = :p', ['p' => $pairId]);
        $moods = $count(
            'SELECT COUNT(*) FROM moods WHERE user_id IN (SELECT user_a_id FROM pairs WHERE id = :p UNION SELECT user_b_id FROM pairs WHERE id = :p)',
            ['p' => $pairId]
        );
        $tasks = $count('SELECT COUNT(*) FROM tasks WHERE pair_id = :p AND status = "completed"', ['p' => $pairId]);
        $expenses = $count('SELECT COUNT(*) FROM expenses WHERE pair_id = :p', ['p' => $pairId]);
        $vaultItems = $count('SELECT COUNT(*) FROM vault_items WHERE pair_id = :p', ['p' => $pairId]);
        $aiMessages = $count(
            'SELECT COUNT(*) FROM ai_messages m JOIN ai_conversations c ON c.id = m.conversation_id WHERE c.pair_id = :p',
            ['p' => $pairId]
        );

        $subscription = SubscriptionService::status($pairId);
        $engagement = EngagementEngine::summary($pairId);

        return [
            'couple' => [
                'id' => (int) $pair['id'],
                'uuid' => $pair['uuid'],
                'status' => $pair['status'],
                'paired_at' => Goal::toIso($pair['paired_at']),
                'duration_days' => $pair['paired_at'] !== null ? max(0, (int) floor((time() - strtotime((string) $pair['paired_at'])) / 86400)) : 0,
                'admin_suspended' => (int) $pair['admin_suspended'] === 1,
                'admin_suspended_reason' => $pair['admin_suspended_reason'],
            ],
            'partners' => [
                'a' => $userA !== null ? ['id' => (int) $userA['id'], 'name' => $userA['name'], 'email' => $userA['email'], 'status' => $userA['status']] : null,
                'b' => $userB !== null ? ['id' => (int) $userB['id'], 'name' => $userB['name'], 'email' => $userB['email'], 'status' => $userB['status']] : null,
            ],
            'metrics' => [
                'messages' => $messages,
                'memories' => $memories,
                'moods' => $moods,
                'tasks_completed' => $tasks,
                'expenses' => $expenses,
                'vault_items' => $vaultItems,
                'ai_messages' => $aiMessages,
            ],
            'subscription' => $subscription,
            'engagement' => [
                'score' => $engagement['engagement_score'],
                'streaks' => $engagement['streaks'],
            ],
        ];
    }

    public static function suspend(int $pairId, ?string $reason = null): void
    {
        Database::connection()->prepare(
            'UPDATE pairs SET admin_suspended = 1, admin_suspended_at = NOW(), admin_suspended_reason = :reason, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $pairId, 'reason' => $reason]);
    }

    public static function unpair(int $pairId): void
    {
        Database::connection()->prepare(
            'UPDATE pairs SET status = "ended", updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $pairId]);
    }

    public static function restore(int $pairId): void
    {
        Database::connection()->prepare(
            'UPDATE pairs SET status = "accepted", admin_suspended = 0, admin_suspended_reason = NULL, updated_at = NOW() WHERE id = :id'
        )->execute(['id' => $pairId]);
    }
}
