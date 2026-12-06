<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminUser;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\AdminAuthService;
use Emberlyn\Services\RateLimiter;
use Emberlyn\Services\SecurityMonitoringService;
use Emberlyn\Services\Validator;

/**
 * Phase 11 — Admin authentication (login/logout/password/me).
 */
final class AdminAuthController
{
    /**
     * POST /admin/auth/login — { email, password }
     */
    public function login(Request $request): void
    {
        RateLimiter::check('admin_login', $request->ip(), 300, 20);
        $errors = Validator::validate($request->all(), [
            'email' => 'required|email|max:190',
            'password' => 'required|string',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $result = AdminAuthService::login(
            (string) $request->input('email'),
            (string) $request->input('password'),
            $request->ip(),
            $request->header('User-Agent')
        );
        Response::success($result, 'Welcome back.', 200);
    }

    /**
     * POST /admin/auth/logout
     */
    public function logout(Request $request): void
    {
        $admin = $request->admin;
        $session = $request->adminSession;
        AdminAuthService::logout($session, $admin !== null ? (int) $admin['id'] : null, $request->ip());
        Response::success(null, 'Logged out.');
    }

    /**
     * GET /admin/auth/me
     */
    public function me(Request $request): void
    {
        $admin = $request->admin;
        Response::success(['admin' => AdminAuthService::publicAdmin($admin)]);
    }

    /**
     * POST /admin/auth/forgot-password — { email }
     * Returns a reset token (email delivery is a stub for the panel).
     */
    public function forgotPassword(Request $request): void
    {
        RateLimiter::check('admin_forgot', $request->ip(), 300, 10);
        $errors = Validator::validate($request->all(), ['email' => 'required|email|max:190']);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $admin = AdminUser::findByEmail((string) $request->input('email'));
        if ($admin !== null) {
            $token = AdminAuthService::issueResetToken((int) $admin['id']);
            SecurityMonitoringService::record('password_reset_requested', 'info', (int) $admin['id'], [], $request->ip());
            Response::success([
                'message' => 'If the account exists, a reset link was sent.',
                'reset_token' => config('app.env', 'production') !== 'production' ? $token : null,
            ], 'Reset link issued.');
        }
        // Never reveal whether an email exists.
        Response::success(['message' => 'If the account exists, a reset link was sent.', 'reset_token' => null]);
    }

    /**
     * POST /admin/auth/reset-password — { token, password, password_confirmation }
     */
    public function resetPassword(Request $request): void
    {
        RateLimiter::check('admin_reset', $request->ip(), 300, 10);
        $errors = Validator::validate($request->all(), [
            'token' => 'required|string',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $adminId = AdminAuthService::verifyResetToken((string) $request->input('token'));
        if ($adminId === null || $adminId <= 0) {
            Response::error('Invalid or expired reset token.', 'INVALID_TOKEN', 401);
        }
        $admin = AdminUser::findById($adminId);
        if ($admin === null) {
            Response::error('Invalid or expired reset token.', 'INVALID_TOKEN', 401);
        }
        AdminUser::updatePassword($adminId, (string) $request->input('password'));
        AdminUser::resetFailedLogins($adminId);
        SecurityMonitoringService::record('password_reset', 'info', $adminId, [], $request->ip());
        ActivityLogService::log($adminId, 'auth.password_reset', 'admin_user', $adminId, [], $request->ip());
        Response::success(null, 'Password updated. You can now sign in.');
    }

    /**
     * POST /admin/auth/change-password — { current_password, password, password_confirmation }
     */
    public function changePassword(Request $request): void
    {
        $admin = $request->admin;
        $errors = Validator::validate($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        if (!password_verify((string) $request->input('current_password'), $admin['password_hash'])) {
            Response::error('Current password is incorrect.', 'INVALID_PASSWORD', 401);
        }
        AdminUser::updatePassword((int) $admin['id'], (string) $request->input('password'));
        ActivityLogService::log((int) $admin['id'], 'auth.password_changed', 'admin_user', (int) $admin['id'], [], $request->ip());
        Response::success(null, 'Password changed.');
    }
}
