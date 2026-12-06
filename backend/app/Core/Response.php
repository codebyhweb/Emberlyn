<?php

declare(strict_types=1);

namespace Emberlyn\Core;

final class Response
{
    /**
     * Send a raw JSON payload and stop execution.
     */
    public static function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Standard success envelope: { "status": "success", "message"?, "data": ... }
     */
    public static function success(mixed $data = null, string $message = 'OK', int $status = 200): void
    {
        $body = ['status' => 'success'];
        if ($message !== '') {
            $body['message'] = $message;
        }
        $body['data'] = $data;
        self::json($body, $status);
    }

    /**
     * Standard error envelope: { "status": "error", "message", "code", "errors"? }
     */
    public static function error(string $message, string $code, int $status, ?array $errors = null): void
    {
        $body = [
            'status' => 'error',
            'message' => $message,
            'code' => $code,
        ];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        self::json($body, $status);
    }
}
