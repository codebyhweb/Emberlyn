<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

/**
 * Phase 12 — Support ticket messages (user + admin replies).
 */
final class SupportTicketMessage
{
    public static function create(array $data): array
    {
        $db = Database::connection();
        $stmt = $db->prepare(
            'INSERT INTO support_ticket_messages (uuid, ticket_id, sender_type, sender_id, message, attachment_url)
             VALUES (:uuid, :ticket_id, :sender_type, :sender_id, :message, :attachment_url)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'ticket_id' => $data['ticket_id'],
            'sender_type' => $data['sender_type'],
            'sender_id' => $data['sender_id'],
            'message' => $data['message'],
            'attachment_url' => $data['attachment_url'] ?? null,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM support_ticket_messages WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForTicket(int $ticketId, int $limit = 200): array
    {
        $limit = max(1, min($limit, 500));
        $stmt = Database::connection()->prepare(
            'SELECT m.*,
                    CASE WHEN m.sender_type = "admin" THEN (SELECT email FROM admin_users a WHERE a.id = m.sender_id)
                         ELSE (SELECT email FROM users u WHERE u.id = m.sender_id) END AS sender_email
             FROM support_ticket_messages m
             WHERE m.ticket_id = :ticket_id
             ORDER BY m.id ASC
             LIMIT :limit'
        );
        $stmt->bindValue('ticket_id', $ticketId, \PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'ticket_id' => (int) $r['ticket_id'],
                'sender_type' => $r['sender_type'],
                'sender_id' => (int) $r['sender_id'],
                'sender_email' => $r['sender_email'],
                'message' => $r['message'],
                'attachment_url' => $r['attachment_url'],
                'created_at' => Goal::toIso($r['created_at']),
            ];
        }, $rows);
    }
}
