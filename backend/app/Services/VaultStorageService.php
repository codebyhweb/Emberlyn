<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\Response;

/**
 * Vault file storage pipeline.
 *
 * Layout (all under storage/vault/):
 *   encrypted/{image|video|audio|document|note}/YYYY/MM/<uuid>.bin  (ciphertext)
 *   thumbnails/YYYY/MM/<uuid>.jpg                                     (encrypted)
 *   temp/<uuid>.bin                                                   (plaintext, deleted after encrypt)
 *
 * Rules: hashed UUID filenames only, no original names, no directory
 * listing, and every file is AES-256-GCM encrypted before it touches disk.
 */
final class VaultStorageService
{
    public static function root(): string
    {
        return rtrim((string) config('vault.path', BASE_PATH . '/storage/vault'), '/\\');
    }

    public static function encryptedDir(string $kind): string
    {
        return self::root() . '/encrypted/' . $kind . '/' . date('Y') . '/' . date('m');
    }

    public static function thumbnailDir(): string
    {
        return self::root() . '/thumbnails/' . date('Y') . '/' . date('m');
    }

    public static function tempDir(): string
    {
        return self::root() . '/temp';
    }

    public static function encryptedPath(string $kind, string $fileUuid): string
    {
        return self::encryptedDir($kind) . '/' . $fileUuid . '.bin';
    }

    public static function thumbnailPath(string $fileUuid): string
    {
        return self::thumbnailDir() . '/' . $fileUuid . '.jpg';
    }

    /**
     * Resolve a stored absolute path with traversal protection.
     * Only paths inside the vault root are ever returned.
     */
    public static function resolvePath(string $path): ?string
    {
        $root = realpath(self::root());
        if ($root === false || str_contains($path, "\0")) {
            return null;
        }
        $real = realpath($path);
        if ($real === false || !is_file($real)) {
            return null;
        }
        $rootPrefix = $root . DIRECTORY_SEPARATOR;
        return str_starts_with($real, $rootPrefix) ? $real : null;
    }

    /**
     * Process an uploaded file (from $_FILES['file']) into the vault.
     *
     * Moves the plaintext to temp, generates a plaintext thumbnail, encrypts
     * both, deletes all plaintext, and returns the metadata to persist.
     *
     * @return array{uuid: string, file_type: string, mime_type: string, file_size: int,
     *               encrypted_file_path: string, thumbnail_path: ?string,
     *               encryption_iv: string, encryption_tag: string,
     *               thumbnail_iv: ?string, thumbnail_tag: ?string}
     */
    public static function processUpload(int $pairId): array
    {
        if (!isset($_FILES['file']) || (int) $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            Response::error('No file uploaded or the upload failed.', 'UPLOAD_INVALID', 422);
        }
        $file = $_FILES['file'];

        $maxSize = (int) config('vault.max_upload_size', 52428800);
        if ((int) $file['size'] > $maxSize) {
            Response::error('File exceeds the vault size limit.', 'FILE_TOO_LARGE', 413);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string) $file['tmp_name']);
        if ($mime === false) {
            $mime = 'application/octet-stream';
        }

        $kind = self::kindForMime($mime);
        if ($kind === null) {
            Response::error('File type not allowed in the vault.', 'FILE_TYPE_NOT_ALLOWED', 415);
        }

        self::ensureDirs();
        $fileUuid = uuid();
        $tempPath = self::tempDir() . '/' . $fileUuid . '.bin';
        if (!move_uploaded_file((string) $file['tmp_name'], $tempPath)) {
            Response::error('Could not stage the uploaded file.', 'STORAGE_ERROR', 500);
        }

        $masterKey = KeyManagementService::ensureMasterKey($pairId);
        $fileKey = EncryptionService::deriveFileKey($masterKey, $fileUuid);
        $aad = EncryptionService::aad($pairId, $fileUuid);

        try {
            // Plaintext thumbnail (best-effort; never fatal).
            $thumbPlain = self::makePlainThumbnail($tempPath, $kind, $fileUuid);

            $encPath = self::encryptedPath($kind, $fileUuid);
            $fileEnc = EncryptionService::encryptFile($tempPath, $encPath, $fileKey, $aad);

            $thumbEnc = null;
            if ($thumbPlain !== null) {
                $thumbPath = self::thumbnailPath($fileUuid);
                $thumbEnc = EncryptionService::encryptFile($thumbPlain, $thumbPath, $fileKey, $aad);
                @unlink($thumbPlain);
            }
        } finally {
            @unlink($tempPath);
        }

        return [
            'uuid' => $fileUuid,
            'file_type' => $kind,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
            'encrypted_file_path' => $encPath,
            'thumbnail_path' => $thumbEnc !== null ? self::thumbnailPath($fileUuid) : null,
            'encryption_iv' => $fileEnc['iv'],
            'encryption_tag' => $fileEnc['tag'],
            'thumbnail_iv' => $thumbEnc['iv'] ?? null,
            'thumbnail_tag' => $thumbEnc['tag'] ?? null,
        ];
    }

    /**
     * Delete the physical files belonging to a hydrated vault item row.
     */
    public static function deleteFiles(array $item): void
    {
        $paths = [$item['encrypted_file_path'] ?? null, $item['thumbnail_path'] ?? null];
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                $resolved = self::resolvePath($path);
                if ($resolved !== null) {
                    @unlink($resolved);
                }
            }
        }
    }

    private static function ensureDirs(): void
    {
        foreach ([self::encryptedDir('image'), self::encryptedDir('video'), self::encryptedDir('audio'), self::encryptedDir('document'), self::encryptedDir('note'), self::thumbnailDir(), self::tempDir()] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                Response::error('Could not create the vault storage directory.', 'STORAGE_ERROR', 500);
            }
        }
    }

    /**
     * Build a plaintext thumbnail for an image/video, else null.
     */
    private static function makePlainThumbnail(string $plainPath, string $kind, string $fileUuid): ?string
    {
        $dest = self::tempDir();
        $width = (int) config('vault.thumbnail_max_width', 320);
        if ($kind === 'image') {
            $file = MediaProcessor::imageThumbnail($plainPath, $dest, $width);
            return $file !== null ? $dest . '/' . $file : null;
        }
        if ($kind === 'video') {
            $info = MediaProcessor::videoInfo($plainPath, $dest);
            $thumb = $info['thumbnail_file'] ?? null;
            return $thumb !== null ? $dest . '/' . $thumb : null;
        }
        return null;
    }

    public static function kindForMime(string $mime): ?string
    {
        $allowed = config('vault.allowed_mimes');
        if (!is_array($allowed)) {
            return null;
        }
        foreach ($allowed as $kind => $mimes) {
            if (is_array($mimes) && in_array($mime, $mimes, true)) {
                return $kind;
            }
        }
        return null;
    }
}
