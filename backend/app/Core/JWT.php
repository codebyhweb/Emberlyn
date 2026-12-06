<?php

declare(strict_types=1);

namespace Emberlyn\Core;

/**
 * Minimal, dependency-free HS256 JSON Web Token implementation.
 *
 * Security notes:
 * - Signature is HMAC-SHA256; compare with hash_equals to avoid timing attacks.
 * - Payload contains iat, exp and jti (unique token id used for revocation).
 */
final class JWT
{
    public const ALGORITHM = 'sha256';

    /**
     * Encode a payload into a signed JWT string.
     */
    public static function encode(array $payload, string $secret, int $ttl = 3600): string
    {
        $now = time();
        $payload['iat'] = $now;
        $payload['exp'] = $now + $ttl;
        $payload['jti'] = bin2hex(random_bytes(16));

        $header = ['typ' => 'JWT', 'alg' => 'HS256'];
        $headerB64 = self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES));
        $payloadB64 = self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES));

        $signature = hash_hmac(self::ALGORITHM, $headerB64 . '.' . $payloadB64, $secret, true);

        return $headerB64 . '.' . $payloadB64 . '.' . self::base64UrlEncode($signature);
    }

    /**
     * Verify signature and expiry. Returns the payload on success, null otherwise.
     *
     * @return array<string, mixed>|null
     */
    public static function decode(string $token, string $secret): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $signature = self::base64UrlDecode($signatureB64);
        $expected = hash_hmac(self::ALGORITHM, $headerB64 . '.' . $payloadB64, $secret, true);
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode(self::base64UrlDecode($payloadB64), true);
        if (!is_array($payload)) {
            return null;
        }
        if (!isset($payload['exp']) || !is_numeric($payload['exp']) || (int) $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'), true) ?: '';
    }
}
