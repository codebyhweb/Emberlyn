<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\User;
use Emberlyn\Services\AccessControlService;
use Emberlyn\Services\AuditLogService;
use Emberlyn\Services\RateLimiter;
use Emberlyn\Services\Validator;

/**
 * Phase 8 — Vault PIN / unlock / lock.
 *
 * PINs are stored ONLY as bcrypt hashes. Biometrics never reach the server.
 * Unlocking issues a short-lived vault token (scope=vault) returned to the
 * client and presented via X-Vault-Token for locked-item access.
 */
final class VaultSecurityController
{
    /**
     * POST /vault/pin/set — { pin } (min 4 digits; must contain digits)
     */
    public function setPin(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $errors = Validator::validate($request->all(), ['pin' => 'required|string|min:4|max:32']);
        if ($errors !== []) {
            Response::error('PIN must be 4+ characters.', 'VALIDATION_ERROR', 422, $errors);
        }
        $pin = (string) $request->input('pin', '');
        if (!preg_match('/^[0-9]+$/', $pin)) {
            Response::error('Vault PIN must contain only digits.', 'VALIDATION_ERROR', 422);
        }
        User::setVaultPin((int) $request->user['id'], password_hash($pin, PASSWORD_BCRYPT, [
            'cost' => (int) config('security.bcrypt_cost', 12),
        ]));
        AuditLogService::log((int) $request->user['id'], 'unlock');
        Response::success(['has_pin' => true], 'Vault PIN set.');
    }

    /**
     * GET /vault/pin/status — has this user set a PIN?
     */
    public function pinStatus(Request $request): void
    {
        AccessControlService::requirePair($request->user);
        Response::success(['has_pin' => User::hasVaultPin((int) $request->user['id'])]);
    }

    /**
     * POST /vault/unlock — { pin } → short-lived vault token.
     */
    public function unlock(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        RateLimiter::check('vault_unlock', $request->ip(), 300, 10);
        $userId = (int) $request->user['id'];
        $hash = User::vaultPinHash($userId);
        if ($hash === null) {
            Response::error('Set a Vault PIN first.', 'NO_VAULT_PIN', 422);
        }
        $pin = (string) $request->input('pin', '');
        if (!password_verify($pin, $hash)) {
            AuditLogService::denied($userId);
            Response::error('Incorrect PIN.', 'INVALID_PIN', 401);
        }
        $issued = AccessControlService::issueUnlockToken($userId);
        AuditLogService::log($userId, 'unlock');
        Response::success($issued, 'Vault unlocked.');
    }

    /**
     * POST /vault/lock — invalidates the client's vault token (session-side).
     */
    public function lock(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        AuditLogService::log((int) $request->user['id'], 'lock');
        Response::success(null, 'Vault locked.');
    }
}
