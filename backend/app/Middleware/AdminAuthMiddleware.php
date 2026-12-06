<?php

declare(strict_types=1);

namespace Emberlyn\Middleware;

use Emberlyn\Core\JWT;
use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminSession;
use Emberlyn\Models\AdminUser;
use Emberlyn\Services\SecurityMonitoringService;
use Emberlyn\Services\SessionService;

/**
 * Phase 11 — Admin JWT middleware.
 *
 * Verifies the admin token (scope=admin), loads the matching session,
 * checks revoked/expiry/inactivity-timeout, and attaches the admin user +
 * session to the request. Fingerprint changes (IP/user-agent) are logged as
 * a security event but the session stays valid.
 */
final class AdminAuthMiddleware
{
    public function handle(Request $request, callable $next): void
    {
        $token = $request->bearerToken();
        if ($token === null) {
            Response::error('Missing admin token.', 'ADMIN_AUTH_REQUIRED', 401);
        }

        $payload = JWT::decode($token, (string) config('jwt.secret'));
        if ($payload === null || ($payload['scope'] ?? null) !== 'admin' || !isset($payload['sub'])) {
            Response::error('Invalid or expired admin token.', 'ADMIN_INVALID_TOKEN', 401);
        }

        $session = AdminSession::findByTokenHash(SessionService::hash($token));
        if ($session === null) {
            Response::error('Admin session not found.', 'ADMIN_INVALID_TOKEN', 401);
        }
        if (!SessionService::isValid($session)) {
            Response::error('Admin session expired or revoked.', 'ADMIN_SESSION_EXPIRED', 401);
        }

        $admin = AdminUser::findById((int) $payload['sub']);
        if ($admin === null || $admin['status'] !== AdminUser::STATUS_ACTIVE) {
            Response::error('Admin account is not active.', 'ADMIN_ACCOUNT_INACTIVE', 403);
        }

        // Session hijack heuristic.
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $userAgent = $request->header('User-Agent');
        if (SessionService::fingerprintChanged($session, $ip, $userAgent)) {
            SecurityMonitoringService::record(
                'session_fingerprint_change',
                'warning',
                (int) $admin['id'],
                ['session_id' => (int) $session['id']],
                $ip
            );
        }

        AdminSession::touch((int) $session['id']);

        $request->admin = $admin;
        $request->adminSession = $session;
        $next();
    }
}
