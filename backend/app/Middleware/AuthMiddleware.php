<?php

declare(strict_types=1);

namespace Emberlyn\Middleware;

use Emberlyn\Core\JWT;
use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Session as SessionModel;
use Emberlyn\Models\User;

/**
 * Verifies the Bearer JWT, checks the session is not revoked/expired,
 * and attaches the authenticated user to the request.
 */
final class AuthMiddleware
{
    public function handle(Request $request, callable $next): void
    {
        $token = $request->bearerToken();
        if ($token === null) {
            Response::error('Missing bearer token.', 'AUTH_REQUIRED', 401);
        }

        $payload = JWT::decode($token, (string) config('jwt.secret'));
        if ($payload === null || !isset($payload['sub'], $payload['jti'])) {
            Response::error('Invalid or expired token.', 'INVALID_TOKEN', 401);
        }

        $session = SessionModel::findByJti($payload['jti']);
        if ($session === null || (int) $session['revoked'] === 1) {
            Response::error('Session has been revoked. Please sign in again.', 'SESSION_REVOKED', 401);
        }
        if (strtotime((string) $session['expires_at']) < time()) {
            Response::error('Session expired. Please sign in again.', 'SESSION_EXPIRED', 401);
        }

        $user = User::findById((int) $payload['sub']);
        if ($user === null || $user['status'] !== User::STATUS_ACTIVE) {
            Response::error('Account is not active.', 'ACCOUNT_INACTIVE', 403);
        }

        $request->user = $user;
        $request->session = $session;
        $next();
    }
}
