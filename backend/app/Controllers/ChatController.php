<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\ChatEvent;
use Emberlyn\Models\ChatThread;
use Emberlyn\Models\Message;
use Emberlyn\Models\Pair;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\MediaUploader;
use Emberlyn\Services\Validator;

/**
 * Phase 2 — Real-time chat (polling-first, WebSocket-ready).
 *
 * Every chat request validates that the caller is paired and that the
 * conversation partner is exactly the caller's active partner.
 */
final class ChatController
{
    /**
     * POST /chat/send
     */
    public function send(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);

        $data = $request->all();
        $errors = Validator::validate($data, [
            'type' => 'required|string|in:text,image,video,voice,file',
            'content' => 'string|max:5000',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $type = (string) ($data['type'] ?? '');
        $content = trim((string) ($data['content'] ?? ''));
        if ($type === Message::TYPE_TEXT && $content === '') {
            Response::error('Message content is required.', 'CONTENT_REQUIRED', 422);
        }
        if (in_array($type, [Message::TYPE_IMAGE, Message::TYPE_VIDEO, Message::TYPE_VOICE, Message::TYPE_FILE], true)
            && empty($data['media_url'])) {
            Response::error('A media file is required for this message type.', 'MEDIA_REQUIRED', 422);
        }

        // Receiver must be the caller's active partner (prevents message spoofing).
        $receiverId = isset($data['receiver_id']) ? (int) $data['receiver_id'] : $partnerId;
        if ($receiverId !== $partnerId) {
            Response::error('You can only message your partner.', 'INVALID_RECEIVER', 403);
        }

        $thread = ChatThread::ensureForPair((int) $pair['id']);

        $clientId = null;
        if (isset($data['client_id']) && is_string($data['client_id']) && $data['client_id'] !== '') {
            $clientId = substr($data['client_id'], 0, 64);
            $existing = Message::findByThreadAndClientId((int) $thread['id'], $clientId);
            if ($existing !== null) {
                // Idempotent retry — return the already-persisted message.
                Response::success(['message' => Message::hydrate($existing), 'duplicate' => true]);
            }
        }

        $message = Message::create([
            'thread_id' => (int) $thread['id'],
            'sender_id' => (int) $request->user['id'],
            'receiver_id' => $receiverId,
            'type' => $type,
            'content' => $content,
            'media_url' => $data['media_url'] ?? null,
            'media_meta' => $data['media_meta'] ?? null,
            'client_id' => $clientId,
        ]);
        ChatThread::touchLastMessage((int) $thread['id'], (int) $message['id']);

        // Deliver to the partner and echo to the sender's other devices.
        ChatEvent::push($receiverId, ChatEvent::TYPE_MESSAGE, ['message' => $message]);
        ChatEvent::push((int) $request->user['id'], ChatEvent::TYPE_MESSAGE, ['message' => $message]);

        EventDispatcher::dispatch('message_sent', (int) $request->user['id'], (int) $pair['id'], [
            'actor_id' => (int) $request->user['id'],
            'message_type' => $type,
        ]);
        AnalyticsService::track('message_sent', 'feature', (int) $request->user['id'], (int) $pair['id'], ['type' => $type]);

        Response::success(['message' => $message, 'duplicate' => false], 'Message sent.', 201);
    }

    /**
     * GET /chat/messages?before_id=&limit=
     */
    public function messages(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $thread = ChatThread::ensureForPair((int) $pair['id']);

        $limit = max(1, min((int) $request->input('limit', 50), 100));
        $beforeId = $request->input('before_id') !== null ? (int) $request->input('before_id') : null;

        $messages = Message::listForThread((int) $thread['id'], $beforeId, $limit);

        // Receiver fetching the thread implies delivery.
        $delivered = Message::markDelivered((int) $thread['id'], $partnerId, (int) $request->user['id']);
        if ($delivered > 0) {
            ChatEvent::push($partnerId, ChatEvent::TYPE_DELIVERED, [
                'user_id' => (int) $request->user['id'],
                'up_to_id' => Message::maxIdForThread((int) $thread['id']),
            ]);
        }

        Response::success([
            'thread' => ChatThread::hydrate($thread),
            'messages' => $messages,
            'unread_count' => Message::unreadCount((int) $thread['id'], (int) $request->user['id']),
            'has_more' => count($messages) === $limit,
        ]);
    }

    /**
     * GET /chat/sync?since_event=
     * Polling endpoint that streams new events (messages, receipts, typing).
     */
    public function sync(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $thread = ChatThread::ensureForPair((int) $pair['id']);

        $since = (int) $request->input('since_event', 0);
        $events = ChatEvent::listAfter((int) $request->user['id'], $since, 200);
        $lastEventId = ChatEvent::lastId((int) $request->user['id']);

        // Polling the channel implies delivery of the partner's messages.
        $delivered = Message::markDelivered((int) $thread['id'], $partnerId, (int) $request->user['id']);
        if ($delivered > 0) {
            ChatEvent::push($partnerId, ChatEvent::TYPE_DELIVERED, [
                'user_id' => (int) $request->user['id'],
                'up_to_id' => Message::maxIdForThread((int) $thread['id']),
            ]);
        }

        Response::success([
            'last_event_id' => $lastEventId,
            'events' => $events,
            'unread_count' => Message::unreadCount((int) $thread['id'], (int) $request->user['id']),
        ]);
    }

    /**
     * POST /chat/mark-read  { up_to_id? }
     */
    public function markRead(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $thread = ChatThread::ensureForPair((int) $pair['id']);

        $data = $request->all();
        $upToId = isset($data['up_to_id']) && is_numeric($data['up_to_id'])
            ? (int) $data['up_to_id']
            : Message::maxIdForThread((int) $thread['id']);

        if ($upToId <= 0) {
            Response::success(['updated' => 0]);
        }

        $updated = Message::markReadUpTo((int) $thread['id'], $partnerId, (int) $request->user['id'], $upToId);
        if ($updated > 0) {
            ChatEvent::push($partnerId, ChatEvent::TYPE_READ, [
                'user_id' => (int) $request->user['id'],
                'up_to_id' => $upToId,
            ]);
        }

        Response::success(['updated' => $updated]);
    }

    /**
     * POST /chat/typing  { is_typing }
     */
    public function typing(Request $request): void
    {
        [, $partnerId] = $this->requirePair($request->user);
        $data = $request->all();
        $isTyping = !empty($data['is_typing']);
        ChatEvent::push($partnerId, ChatEvent::TYPE_TYPING, [
            'user_id' => (int) $request->user['id'],
            'is_typing' => $isTyping,
        ]);
        Response::success(null, 'ok');
    }

    /**
     * POST /chat/upload  (multipart/form-data: field "file")
     */
    public function upload(Request $request): void
    {
        $this->requirePair($request->user);
        $media = MediaUploader::store();
        Response::success($media, 'File uploaded.', 201);
    }

    /**
     * GET /chat/media/{id}
     * Streams a message's media file to its participants only.
     */
    public function media(Request $request): void
    {
        $this->requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        $message = Message::findById($id);
        if ($message === null) {
            Response::error('Media not found.', 'MEDIA_NOT_FOUND', 404);
        }

        $isParticipant = (int) $message['sender_id'] === (int) $request->user['id']
            || (int) $message['receiver_id'] === (int) $request->user['id'];
        if (!$isParticipant) {
            Response::error('Forbidden.', 'FORBIDDEN', 403);
        }

        $path = MediaUploader::resolvePath((string) $message['media_url']);
        if ($path === null) {
            Response::error('Media file missing.', 'MEDIA_NOT_FOUND', 404);
        }

        $mime = mime_content_type($path);
        header('Content-Type: ' . ($mime === false ? 'application/octet-stream' : $mime));
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=31536000, immutable');
        // With Nginx this could be replaced by X-Accel-Redirect for efficiency.
        readfile($path);
        exit;
    }

    /**
     * Require an active pair and return [pair, partnerId].
     *
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to use chat.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
