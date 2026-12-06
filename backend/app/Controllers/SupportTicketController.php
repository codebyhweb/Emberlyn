<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\SupportTicket;
use Emberlyn\Models\SupportTicketMessage;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\PermissionService;
use Emberlyn\Services\SupportService;

/**
 * Phase 12 — Support tickets console (admin side).
 */
final class SupportTicketController
{
    /**
     * POST /support/tickets  (mobile) — {category, subject, description, priority}
     */
    public function create(Request $request): void
    {
        $userId = (int) $request->user['id'];
        $data = [
            'category' => (string) $request->input('category', 'account'),
            'subject' => (string) $request->input('subject'),
            'description' => (string) $request->input('description', ''),
            'priority' => (string) $request->input('priority', 'medium'),
        ];
        $ticket = SupportService::createForUser($userId, null, $data);
        Response::success(['message' => 'Ticket created', 'ticket_id' => (int) $ticket['id']]);
    }

    /**
     * POST /support/tickets/{id}/messages  (mobile) — {message}
     */
    public function addMessage(Request $request): void
    {
        $ticketId = (int) $request->params['id'];
        $userId = (int) $request->user['id'];
        if (!SupportTicket::belongsToUser($ticketId, $userId)) {
            Response::error('Ticket not found', 40409, 404);
            return;
        }
        $created = SupportTicketMessage::create([
            'ticket_id' => $ticketId,
            'sender_type' => 'user',
            'sender_id' => $userId,
            'message' => (string) $request->input('message'),
        ]);
        // Reopen to waiting_user so support knows a reply is pending.
        $ticket = SupportTicket::findById($ticketId);
        if ($ticket !== null && in_array($ticket['status'], ['resolved', 'closed'], true)) {
            SupportTicket::updateStatus($ticketId, 'waiting_user');
        }
        Response::success(['message' => 'Message sent', 'message_id' => (int) $created['id']]);
    }

    /**
     * GET /admin/tickets?status=&category=&assigned=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'support.manage');
        $params = [
            'status' => (string) $request->input('status', ''),
            'category' => (string) $request->input('category', ''),
            'assigned' => (string) $request->input('assigned', ''),
            'limit' => (int) $request->input('limit', 50),
            'offset' => (int) $request->input('offset', 0),
        ];
        Response::success(SupportService::list($params));
    }

    /**
     * GET /admin/tickets/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'support.manage');
        $data = SupportService::show((int) $request->params['id']);
        if ($data['ticket'] === null) {
            Response::error('Ticket not found', 40407, 404);
            return;
        }
        Response::success($data);
    }

    /**
     * POST /admin/tickets/respond  {ticket_id, message, attachment_url}
     */
    public function respond(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'support.manage');
        $ticketId = (int) $request->input('ticket_id');
        $message = (string) $request->input('message');
        $attachment = (string) $request->input('attachment_url', '');
        $created = SupportService::respond($ticketId, (int) $request->admin['id'], $message, $attachment !== '' ? $attachment : null);
        ActivityLogService::log((int) $request->admin['id'], 'tickets.respond', 'support_ticket', $ticketId, ['message_id' => (int) $created['id']], $request->ip());
        Response::success(['message' => 'Reply sent', 'reply' => $created]);
    }

    /**
     * PUT /admin/tickets/update-status  {ticket_id, status, priority, assigned_admin_id}
     */
    public function updateStatus(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'support.manage');
        $ticketId = (int) $request->input('ticket_id');
        $status = (string) $request->input('status');
        $priority = (string) $request->input('priority', '');
        $assigned = (int) $request->input('assigned_admin_id', 0);
        SupportService::updateStatus($ticketId, $status, $assigned > 0 ? $assigned : null, $priority !== '' ? $priority : null);
        ActivityLogService::log((int) $request->admin['id'], 'tickets.update_status', 'support_ticket', $ticketId, [
            'status' => $status,
            'priority' => $priority,
            'assigned_admin_id' => $assigned > 0 ? $assigned : null,
        ], $request->ip());
        Response::success(['message' => 'Ticket updated', 'ticket_id' => $ticketId]);
    }
}
