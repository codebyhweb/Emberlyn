<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\SupportTicket;
use Emberlyn\Models\SupportTicketMessage;

/**
 * Phase 12 — Support desk operations.
 */
final class SupportService
{
    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(array $params): array
    {
        return SupportTicket::list(
            isset($params['status']) ? (string) $params['status'] : null,
            isset($params['category']) ? (string) $params['category'] : null,
            !empty($params['assigned']) ? (int) $params['assigned'] : null,
            (int) ($params['limit'] ?? 50),
            (int) ($params['offset'] ?? 0)
        );
    }

    public static function show(int $id): array
    {
        $ticket = SupportTicket::findById($id);
        return [
            'ticket' => $ticket,
            'messages' => $ticket !== null ? SupportTicketMessage::listForTicket($id) : [],
        ];
    }

    public static function respond(int $ticketId, int $adminId, string $message, ?string $attachmentUrl = null): array
    {
        $created = SupportTicketMessage::create([
            'ticket_id' => $ticketId,
            'sender_type' => 'admin',
            'sender_id' => $adminId,
            'message' => $message,
            'attachment_url' => $attachmentUrl,
        ]);
        // Replying moves the ticket back to in_progress if it was waiting_user.
        $ticket = SupportTicket::findById($ticketId);
        if ($ticket !== null && in_array($ticket['status'], ['waiting_user', 'open'], true)) {
            SupportTicket::updateStatus($ticketId, 'in_progress');
        }
        return $created;
    }

    public static function updateStatus(int $ticketId, string $status, ?int $adminId = null, ?string $priority = null): void
    {
        SupportTicket::updateStatus($ticketId, $status);
        if ($adminId !== null) {
            SupportTicket::assign($ticketId, $adminId);
        }
        if ($priority !== null) {
            SupportTicket::updatePriority($ticketId, $priority);
        }
    }

    public static function createForUser(int $userId, ?int $coupleId, array $data): array
    {
        return SupportTicket::create([
            'user_id' => $userId,
            'couple_id' => $coupleId,
            'category' => $data['category'],
            'subject' => $data['subject'],
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'] ?? 'medium',
        ]);
    }
}
