<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\JWT;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminSession;
use Emberlyn\Models\AdminUser;

/**
 * Phase 11 — Admin authentication: login/logout, password reset, sessions.
 */
final class AdminAuthService
{
    /**
     * Authenticate an admin. Returns token + admin on success.
     */
    public static function login(string $email, string $password, ?string $ip, ?string $userAgent): array
    {
        $admin = AdminUser::findByEmail($email);
        if ($admin === null) {
            SecurityMonitoringService::record('failed_login', 'warning', null, ['email' => $email], $ip);
            Response::error('Invalid email or password.', 'INVALID_CREDENTIALS', 401);
        }
        if ($admin['status'] !== AdminUser::STATUS_ACTIVE) {
            SecurityMonitoringService::record('login_blocked', 'warning', (int) $admin['id'], ['reason' => 'status_' . $admin['status']], $ip);
            Response::error('This admin account is not active.', 'ACCOUNT_INACTIVE', 403);
        }
        if (AdminUser::isLocked($admin)) {
            SecurityMonitoringService::record('account_locked', 'critical', (int) $admin['id'], [], $ip);
            Response::error('Account temporarily locked. Try again later.', 'ACCOUNT_LOCKED', 423);
        }
        if (!password_verify($password, $admin['password_hash'])) {
            AdminUser::incrementFailedLogins(
                (int) $admin['id'],
                (int) config('admin.max_failed_logins', 5),
                (int) config('admin.lockout_minutes', 15)
            );
            SecurityMonitoringService::record('failed_login', 'warning', (int) $admin['id'], [], $ip);
            Response::error('Invalid email or password.', 'INVALID_CREDENTIALS', 401);
        }

        AdminUser::recordLogin((int) $admin['id']);
        $issued = self::issueToken($admin, $ip, $userAgent);
        SecurityMonitoringService::record('admin_login', 'info', (int) $admin['id'], [], $ip);
        ActivityLogService::log((int) $admin['id'], 'auth.login', 'admin_user', (int) $admin['id'], [], $ip);

        return [
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_in' => $issued['expires_in'],
            'admin' => self::publicAdmin($admin),
        ];
    }

    public static function logout(array $session, ?int $adminId, ?string $ip): void
    {
        AdminSession::revoke((int) $session['id']);
        if ($adminId !== null) {
            ActivityLogService::log($adminId, 'auth.logout', 'admin_user', $adminId, [], $ip);
            SecurityMonitoringService::record('admin_logout', 'info', $adminId, [], $ip);
        }
    }

    /**
     * Issue a signed admin JWT and persist its hash as a session.
     *
     * @param array<string, mixed> $admin
     * @return array{token: string, expires_in: int}
     */
    public static function issueToken(array $admin, ?string $ip, ?string $userAgent): array
    {
        $ttl = (int) config('admin.jwt_ttl', 1800);
        $token = JWT::encode(['sub' => (int) $admin['id'], 'scope' => 'admin'], (string) config('jwt.secret'), $ttl);
        $hash = hash_hmac('sha256', $token, (string) config('jwt.secret'));
        AdminSession::create((int) $admin['id'], $hash, $ip, $userAgent, self::detectDevice($userAgent), $ttl);
        return ['token' => $token, 'expires_in' => $ttl];
    }

    /**
     * Issue a short-lived password-reset token (scope=admin_reset).
     */
    public static function issueResetToken(int $adminId): string
    {
        return JWT::encode(
            ['sub' => $adminId, 'scope' => 'admin_reset'],
            (string) config('jwt.secret'),
            (int) config('admin.password_reset_ttl', 3600)
        );
    }

    public static function verifyResetToken(string $token): ?int
    {
        $payload = JWT::decode($token, (string) config('jwt.secret'));
        if ($payload === null || ($payload['scope'] ?? null) !== 'admin_reset') {
            return null;
        }
        return (int) ($payload['sub'] ?? 0);
    }

    /**
     * @param array<string, mixed> $admin
     * @return array<string, mixed>
     */
    public static function publicAdmin(array $admin): array
    {
        return [
            'id' => (int) $admin['id'],
            'uuid' => $admin['uuid'],
            'first_name' => $admin['first_name'],
            'last_name' => $admin['last_name'],
            'email' => $admin['email'],
            'status' => $admin['status'],
            'mfa_enabled' => (int) $admin['mfa_enabled'] === 1,
            'roles' => AdminUser::roleNamesFor((int) $admin['id']),
            'permissions' => PermissionService::keysFor((int) $admin['id']),
            'last_login_at' => $admin['last_login_at'] !== null ? \Emberlyn\Models\Goal::toIso($admin['last_login_at']) : null,
        ];
    }

    private static function detectDevice(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }
        if (stripos($userAgent, 'mobile') !== false) {
            return 'Mobile';
        }
        if (stripos($userAgent, 'tablet') !== false) {
            return 'Tablet';
        }
        return 'Desktop';
    }
}
