<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AdminSession;

/**
 * Phase 11 — Admin session validation & fingerprinting.
 */
final class SessionService
{
    /**
     * Token hash stored in the DB (one-way, so a DB leak doesn't leak JWTs).
     */
    public static function hash(string $token): string
    {
        return hash_hmac('sha256', $token, (string) config('jwt.secret'));
    }

    /**
     * Validate a session row: revoked / expiry / inactivity timeout.
     *
     * @param array<string, mixed> $session
     * @return bool
     */
    public static function isValid(array $session): bool
    {
        if ((int) $session['revoked'] === 1) {
            return false;
        }
        if (strtotime((string) $session['expires_at']) < time()) {
            return false;
        }
        $timeout = (int) config('admin.session_timeout', 1800);
        if (strtotime((string) $session['last_activity']) < time() - $timeout) {
            AdminSession::revoke((int) $session['id']);
            return false;
        }
        return true;
    }

    /**
     * Fingerprint change detection: different IP or user-agent than the
     * session that issued the token is a possible hijack signal.
     *
     * @param array<string, mixed> $session
     */
    public static function fingerprintChanged(array $session, ?string $ip, ?string $userAgent): bool
    {
        if ($ip !== null && $session['ip_address'] !== null && $session['ip_address'] !== $ip) {
            return true;
        }
        if ($userAgent !== null && $session['user_agent'] !== null && $session['user_agent'] !== mb_substr($userAgent, 0, 255)) {
            return true;
        }
        return false;
    }
}
