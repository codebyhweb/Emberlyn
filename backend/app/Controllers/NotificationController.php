<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\DeviceToken;
use Emberlyn\Models\Notification;
use Emberlyn\Models\NotificationPreference;
use Emberlyn\Models\Pair;
use Emberlyn\Services\Validator;

/**
 * Phase 9 — In-app notifications, device tokens and preferences.
 */
final class NotificationController
{
    /**
     * GET /notifications/list?category=&limit=&offset=
     */
    public function list(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $userId = (int) $request->user['id'];
        $category = (string) $request->input('category', 'all');
        $limit = (int) $request->input('limit', 50);
        $offset = (int) $request->input('offset', 0);
        Response::success([
            'notifications' => Notification::listForUser($userId, $category, $limit, $offset),
            'unread_count' => Notification::unreadCount($userId),
            'categories' => Notification::CATEGORIES,
        ]);
    }

    /**
     * GET /notifications/unread-count
     */
    public function unreadCount(Request $request): void
    {
        $this->requirePair($request->user);
        Response::success(['unread_count' => Notification::unreadCount((int) $request->user['id'])]);
    }

    /**
     * POST /notifications/mark-read — { id? } (omit id to mark all).
     */
    public function markRead(Request $request): void
    {
        $this->requirePair($request->user);
        $id = (int) $request->input('id', 0);
        if ($id > 0) {
            if (!Notification::belongsToUser($id, (int) $request->user['id'])) {
                Response::error('Notification not found.', 'NOTIFICATION_NOT_FOUND', 404);
            }
            Notification::markRead($id);
            Response::success(null, 'Marked as read.');
        }
        Notification::markAllRead((int) $request->user['id']);
        Response::success(null, 'All notifications marked as read.');
    }

    /**
     * DELETE /notifications/delete — { id }
     */
    public function delete(Request $request): void
    {
        $this->requirePair($request->user);
        $id = (int) $request->input('id', 0);
        if ($id <= 0 || !Notification::belongsToUser($id, (int) $request->user['id'])) {
            Response::error('Notification not found.', 'NOTIFICATION_NOT_FOUND', 404);
        }
        Notification::delete($id);
        Response::success(null, 'Notification deleted.');
    }

    /**
     * POST /notifications/device/register — { token, platform }
     */
    public function registerDevice(Request $request): void
    {
        $this->requirePair($request->user);
        $errors = Validator::validate($request->all(), [
            'token' => 'required|string|max:255',
            'platform' => 'in:ios,android',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        DeviceToken::register(
            (int) $request->user['id'],
            (string) $request->input('token'),
            (string) $request->input('platform', 'android')
        );
        Response::success(null, 'Device registered for push.');
    }

    /**
     * POST /notifications/device/unregister — { token }
     */
    public function unregisterDevice(Request $request): void
    {
        $this->requirePair($request->user);
        $token = (string) $request->input('token', '');
        if ($token !== '') {
            DeviceToken::deactivate((int) $request->user['id'], $token);
        }
        Response::success(null, 'Device unregistered.');
    }

    /**
     * GET /notifications/preferences
     */
    public function preferences(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        Response::success([
            'preferences' => NotificationPreference::allForUser((int) $request->user['id']),
            'categories' => Notification::CATEGORIES,
            'channels' => (array) config('engagement.channels', ['in_app', 'push', 'email']),
        ]);
    }

    /**
     * PUT /notifications/preferences — { category, channel, enabled }
     */
    public function updatePreference(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $errors = Validator::validate($request->all(), [
            'category' => 'required|in:' . implode(',', Notification::CATEGORIES),
            'channel' => 'required|in:' . implode(',', (array) config('engagement.channels', ['in_app'])),
            'enabled' => 'integer|min:0|max:1',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        NotificationPreference::set(
            (int) $request->user['id'],
            (int) $pair['id'],
            (string) $request->input('category'),
            (string) $request->input('channel'),
            (int) $request->input('enabled', 1) === 1
        );
        Response::success(null, 'Preference updated.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to receive notifications.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
