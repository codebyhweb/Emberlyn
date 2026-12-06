<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * AES-256-GCM encryption primitives for the Vault.
 *
 * - Every file gets a random 96-bit IV and a 128-bit auth tag.
 * - AAD binds the ciphertext to its row (pair + item uuid) so a swapped or
 *   replayed file fails authentication.
 * - File keys are derived per file: HMAC-SHA256(masterKey, "emberlyn:vault:file:" . uuid),
 *   so a single wrapped couple master key yields unique keys per file.
 */
final class EncryptionService
{
    public static function cipher(): string
    {
        return (string) config('vault.cipher', 'aes-256-gcm');
    }

    /**
     * Generate a random key (32 bytes for AES-256).
     */
    public static function randomKey(): string
    {
        return random_bytes((int) config('vault.key_bytes', 32));
    }

    /**
     * Derive a per-file key from the couple master key.
     */
    public static function deriveFileKey(string $masterKey, string $fileUuid): string
    {
        return hash_hmac('sha256', 'emberlyn:vault:file:' . $fileUuid, $masterKey, true);
    }

    public static function aad(int $pairId, string $fileUuid): string
    {
        return 'emberlyn:vault:' . $pairId . ':' . $fileUuid;
    }

    /**
     * Encrypt a string.
     *
     * @return array{iv: string, tag: string, ciphertext: string} iv/tag hex, ciphertext base64
     */
    public static function encrypt(string $plaintext, string $key, string $aad = ''): array
    {
        $iv = random_bytes((int) config('vault.iv_bytes', 12));
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::cipher(),
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            (int) config('vault.tag_bytes', 16)
        );
        if ($ciphertext === false) {
            abort(500, 'Encryption failed.', 'ENCRYPTION_ERROR');
        }
        return [
            'iv' => bin2hex($iv),
            'tag' => bin2hex($tag),
            'ciphertext' => base64_encode($ciphertext),
        ];
    }

    /**
     * Decrypt a string produced by self::encrypt(). Returns null on auth failure.
     */
    public static function decrypt(string $ciphertextB64, string $key, string $ivHex, string $tagHex, string $aad = ''): ?string
    {
        $decoded = base64_decode($ciphertextB64, true);
        if ($decoded === false) {
            return null;
        }
        $iv = hex2bin($ivHex);
        $tag = hex2bin($tagHex);
        if ($iv === false || $tag === false) {
            return null;
        }
        $plaintext = openssl_decrypt($decoded, self::cipher(), $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
        return $plaintext === false ? null : $plaintext;
    }

    /**
     * Encrypt a file (read whole plaintext, write encrypted blob).
     *
     * @return array{iv: string, tag: string}
     */
    public static function encryptFile(string $plainPath, string $outputPath, string $key, string $aad = ''): array
    {
        $plaintext = file_get_contents($plainPath);
        if ($plaintext === false) {
            abort(500, 'Could not read the file for encryption.', 'STORAGE_ERROR');
        }
        $result = self::encrypt($plaintext, $key, $aad);
        $bytes = base64_decode($result['ciphertext'], true);
        if ($bytes === false || file_put_contents($outputPath, $bytes) === false) {
            abort(500, 'Could not write the encrypted file.', 'STORAGE_ERROR');
        }
        return ['iv' => $result['iv'], 'tag' => $result['tag']];
    }

    /**
     * Decrypt an encrypted file into a plaintext string. Returns null on auth failure.
     */
    public static function decryptFileToString(string $encPath, string $key, string $ivHex, string $tagHex, string $aad = ''): ?string
    {
        $bytes = file_get_contents($encPath);
        if ($bytes === false) {
            return null;
        }
        $iv = hex2bin($ivHex);
        $tag = hex2bin($tagHex);
        if ($iv === false || $tag === false) {
            return null;
        }
        $plaintext = openssl_decrypt($bytes, self::cipher(), $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
        return $plaintext === false ? null : $plaintext;
    }
}
