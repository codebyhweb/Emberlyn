<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\VaultKey;

/**
 * Per-couple master key lifecycle.
 *
 * The master key (32 random bytes) is generated once per couple and stored
 * in vault_keys WRAPPED by the application Key Encryption Key (VAULT_KEK,
 * a hex string that only lives in .env). Files are encrypted with keys
 * derived from this master key, never with the KEK directly.
 *
 * Fail-closed: if VAULT_KEK is missing, every vault operation aborts with 503.
 */
final class KeyManagementService
{
    /**
     * Return the decrypted master key for a couple, creating + storing it
     * on first use.
     */
    public static function ensureMasterKey(int $pairId): string
    {
        $existing = self::unwrappedForPair($pairId);
        if ($existing !== null) {
            return $existing;
        }
        return self::generateAndStore($pairId);
    }

    public static function unwrappedForPair(int $pairId): ?string
    {
        $row = VaultKey::findByPair($pairId);
        if ($row === null) {
            return null;
        }
        return self::unwrap((string) $row['encrypted_master_key']);
    }

    public static function generateAndStore(int $pairId): string
    {
        $masterKey = EncryptionService::randomKey();
        $wrapped = self::wrap($masterKey);
        $row = VaultKey::findByPair($pairId);
        if ($row === null) {
            VaultKey::create($pairId, $wrapped, 1);
        } else {
            VaultKey::updateWrapped((int) $row['id'], $wrapped, (int) $row['key_version'] + 1);
        }
        return $masterKey;
    }

    /**
     * Wrap a master key with the KEK: base64( iv || tag || ciphertext ).
     */
    public static function wrap(string $masterKey): string
    {
        $kek = self::kek();
        $result = EncryptionService::encrypt($masterKey, $kek, 'emberlyn:vault:master-key');
        return base64_encode(hex2bin($result['iv']) . hex2bin($result['tag']) . base64_decode($result['ciphertext']));
    }

    /**
     * Unwrap a master key. Returns null when the KEK is wrong (auth failure).
     */
    public static function unwrap(string $wrapped): ?string
    {
        $blob = base64_decode($wrapped, true);
        if ($blob === false) {
            return null;
        }
        $ivBytes = (int) config('vault.iv_bytes', 12);
        $tagBytes = (int) config('vault.tag_bytes', 16);
        if (strlen($blob) < $ivBytes + $tagBytes) {
            return null;
        }
        $iv = bin2hex(substr($blob, 0, $ivBytes));
        $tag = bin2hex(substr($blob, $ivBytes, $tagBytes));
        $ciphertext = base64_encode(substr($blob, $ivBytes + $tagBytes));
        return EncryptionService::decrypt($ciphertext, self::kek(), $iv, $tag, 'emberlyn:vault:master-key');
    }

    /**
     * The application KEK. Fail-closed when unconfigured.
     */
    public static function kek(): string
    {
        $hex = (string) config('vault.kek', '');
        if ($hex === '') {
            abort(503, 'The Vault is not configured. Set VAULT_KEK in the environment.', 'VAULT_NOT_CONFIGURED');
        }
        $key = hex2bin($hex);
        if ($key === false || strlen($key) < 32) {
            abort(503, 'The Vault key is invalid. VAULT_KEK must be 32+ bytes of hex.', 'VAULT_NOT_CONFIGURED');
        }
        return $key;
    }
}
