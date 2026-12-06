<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 12 — Support tickets (user-submitted, admin-managed).
 */
final class SupportTicket
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO support_tickets (uuid, user_id, couple_id, category, subject, description, priority, status)
             VALUES (:uuid, :user_id, :couple_id, :category, :subject, :description, :priority, :status)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'user_id' => $data['user_id'],
            'couple_id' => $data['couple_id'] ?? null,
            'category' => $data['category'],
            'subject' => $data['subject'],
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'] ?? 'medium',
            'status' => $data['status'] ?? 'open',
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT t.*, u.name AS user_name, u.email AS user_email, a.email AS assigned_email
             FROM support_tickets t
             LEFT JOIN users u ON u.id = t.user_id
             LEFT JOIN admin_users a ON a.id = t.assigned_admin_id
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function belongsToUser(int $id, int $userId): bool
    {
        $stmt = Database::connection()->prepare('SELECT id FROM support_tickets WHERE id = :id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->fetch() !== false;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $category = null, ?int $assignedAdminId = null, int $limit = 50, int $offset = 0): array
    {
        $where = ['1=1'];
        $bind = [];
        if ($status !== null && $status !== '') {
            $where[] = 't.status = :status';
            $bind['status'] = $status;
        }
        if ($category !== null && $category !== '') {
            $where[] = 't.category = :category';
            $bind['category'] = $category;
        }
        if ($assignedAdminId !== null && $assignedAdminId > 0) {
            $where[] = 't.assigned_admin_id = :assigned';
            $bind['assigned'] = $assignedAdminId;
        }
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        $count = Database::connection()->prepare('SELECT COUNT(*) FROM support_tickets t WHERE ' . implode(' AND ', $where));
        $count->execute($bind);

        $stmt = Database::connection()->prepare(
            'SELECT t.*, u.name AS user_name, u.email AS user_email,
                    (SELECT COUNT(*) FROM support_ticket_messages m WHERE m.ticket_id = t.id) AS message_count
             FROM support_tickets t
             LEFT JOIN users u ON u.id = t.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY t.updated_at DESC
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

    public static function updateStatus(int $id, string $status): void
    {
        Database::connection()->prepare('UPDATE support_tickets SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'status' => $status]);
    }

    public static function assign(int $id, ?int $adminId): void
    {
        Database::connection()->prepare('UPDATE support_tickets SET assigned_admin_id = :admin, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'admin' => $adminId]);
    }

    public static function updatePriority(int $id, string $priority): void
    {
        Database::connection()->prepare('UPDATE support_tickets SET priority = :priority, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $id, 'priority' => $priority]);
    }

    public static function countOpen(): int
    {
        $stmt = Database::connection()->query("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','in_progress','waiting_user')");
        return (int) $stmt->fetchColumn();
    }
}
