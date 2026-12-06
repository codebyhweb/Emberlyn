<?php

declare(strict_types=1);

namespace Emberlyn\Models;

use Emberlyn\Config\Database;

final class User
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_BANNED = 'banned';

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        return $user === false ? null : $user;
    }

    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        return $user === false ? null : $user;
    }

    public static function findByInviteCode(string $inviteCode): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE invite_code = :invite_code LIMIT 1');
        $stmt->execute(['invite_code' => $inviteCode]);
        $user = $stmt->fetch();
        return $user === false ? null : $user;
    }

    /**
     * Phase 8 — set/replace the user's vault PIN hash (bcrypt).
     */
    public static function setVaultPin(int $userId, string $hash): void
    {
        Database::connection()->prepare('UPDATE users SET vault_pin_hash = :hash WHERE id = :id')
            ->execute(['hash' => $hash, 'id' => $userId]);
    }

    public static function vaultPinHash(int $userId): ?string
    {
        $stmt = Database::connection()->prepare('SELECT vault_pin_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();
        return ($hash === false || $hash === null || $hash === '') ? null : (string) $hash;
    }

    public static function hasVaultPin(int $userId): bool
    {
        return self::vaultPinHash($userId) !== null;
    }

    /**
     * Phase 10 — role / admin / referral / suspend helpers.
     */
    public static function isAdmin(int $userId): bool
    {
        $stmt = Database::connection()->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $role = $stmt->fetchColumn();
        return $role === 'admin';
    }

    public static function referralCode(int $userId): ?string
    {
        $stmt = Database::connection()->prepare('SELECT referral_code FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $code = $stmt->fetchColumn();
        return ($code === false || $code === null || $code === '') ? null : (string) $code;
    }

    public static function setReferralCode(int $userId, string $code): void
    {
        Database::connection()->prepare('UPDATE users SET referral_code = :code WHERE id = :id')
            ->execute(['code' => $code, 'id' => $userId]);
    }

    public static function findByReferralCode(string $code): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE referral_code = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $user = $stmt->fetch();
        return $user === false ? null : $user;
    }

    public static function setStatus(int $userId, string $status): void
    {
        Database::connection()->prepare('UPDATE users SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $userId, 'status' => $status === self::STATUS_BANNED ? self::STATUS_BANNED : self::STATUS_ACTIVE]);
    }

    /**
     * Create a user with a bcrypt-hashed password and a unique invite code.
     */
    public static function create(array $data): array
    {
        $db = Database::connection();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            'INSERT INTO users (uuid, name, email, password_hash, invite_code, created_at, updated_at)
             VALUES (:uuid, :name, :email, :password_hash, :invite_code, :created_at, :updated_at)'
        );
        $stmt->execute([
            'uuid' => uuid(),
            'name' => $data['name'],
            'email' => strtolower(trim($data['email'])),
            'password_hash' => password_hash(
                $data['password'],
                PASSWORD_BCRYPT,
                ['cost' => (int) config('security.bcrypt_cost', 12)]
            ),
            'invite_code' => self::generateUniqueInviteCode((int) config('security.invite_code_length', 10)),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return self::findById((int) $db->lastInsertId());
    }

    /**
     * Public-facing user shape. Never leaks password_hash or internal fields.
     */
    public static function publicFields(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'uuid' => $user['uuid'],
            'name' => $user['name'],
            'email' => $user['email'],
            'status' => $user['status'],
            'invite_code' => $user['invite_code'],
            'created_at' => $user['created_at'],
        ];
    }

    /**
     * Random unambiguous invite code, unique across users.
     */
    private static function generateUniqueInviteCode(int $length = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        do {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, $max)];
            }
        } while (self::findByInviteCode($code) !== null);
        return $code;
    }
}
