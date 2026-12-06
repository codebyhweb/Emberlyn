<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\DeviceToken;

/**
 * FCM push delivery (legacy HTTP API, server-key auth).
 *
 * In-app notifications always work; push is additive. When FCM is disabled
 * or a user has no device tokens, delivery is considered successful (the
 * in-app notification carries the message). FCM failures return false so
 * the queue can retry.
 */
final class PushService
{
    public static function sendToUser(int $userId, string $title, string $message, ?array $payload = null): bool
    {
        $tokens = DeviceToken::activeForUser($userId);
        if ($tokens === []) {
            return true;
        }
        $serverKey = (string) config('engagement.fcm_server_key', '');
        if ($serverKey === '') {
            return true;
        }
        $ok = true;
        foreach ($tokens as $token) {
            if (!self::sendToToken($token, $title, $message, $payload, $serverKey)) {
                $ok = false;
            }
        }
        return $ok;
    }

    public static function sendToToken(string $token, string $title, string $message, ?array $payload, string $serverKey): bool
    {
        $body = [
            'to' => $token,
            'notification' => [
                'title' => $title,
                'body' => $message,
                'sound' => 'default',
            ],
            'data' => array_merge($payload ?? [], ['t' => 'emberlyn_notification']),
            'priority' => 'high',
        ];

        $ch = curl_init('https://fcm.googleapis.com/fcm/send');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: key=' . $serverKey,
            ],
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status >= 200 && $status < 300 && $response !== false;
    }
}
