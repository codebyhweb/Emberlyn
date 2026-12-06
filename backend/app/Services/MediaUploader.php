<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\Response;

/**
 * Secure media upload pipeline.
 *
 * - Real MIME sniffing via finfo (never trusts the client header)
 * - Whitelist of allowed mime types mapped to message kinds
 * - Global + per-kind size caps
 * - Unguessable random filenames
 * - Storage layout: <storage>/chat/YYYY/MM/<random>.<ext>
 */
final class MediaUploader
{
    /**
     * Store the uploaded file (from $_FILES['file']) into a storage context.
     * Contexts: 'chat', 'moments/images', 'moments/videos', 'moments/voice'.
     *
     * @return array{media_url: string, media_type: string, media_meta: array<string, mixed>}
     */
    public static function store(string $context = 'chat'): array
    {
        if (!isset($_FILES['file']) || (int) $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            Response::error('No file uploaded or the upload failed.', 'UPLOAD_INVALID', 422);
        }
        $file = $_FILES['file'];

        $maxSize = (int) config('media.max_upload_size');
        if ((int) $file['size'] > $maxSize) {
            Response::error('File exceeds the maximum allowed size.', 'FILE_TOO_LARGE', 413);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string) $file['tmp_name']);
        if ($mime === false) {
            $mime = 'application/octet-stream';
        }

        $kind = self::kindForMime($mime);
        if ($kind === null) {
            Response::error('File type not allowed.', 'FILE_TYPE_NOT_ALLOWED', 415);
        }

        $kindMax = (int) config('media.max_' . $kind . '_size', $maxSize);
        if ((int) $file['size'] > $kindMax) {
            Response::error('File exceeds the size limit for ' . $kind . ' files.', 'FILE_TOO_LARGE', 413);
        }

        $extension = self::extensionForMime($mime);
        $year = date('Y');
        $month = date('m');
        $context = trim($context, '/\\');
        $dir = rtrim((string) config('media.path'), '/\\') . '/' . $context . '/' . $year . '/' . $month;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            Response::error('Could not create the storage directory.', 'STORAGE_ERROR', 500);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $dir . '/' . $filename;
        if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
            Response::error('Could not store the file.', 'STORAGE_ERROR', 500);
        }

        return [
            'media_url' => rtrim((string) config('media.url_prefix'), '/') . '/' . $context . '/' . $year . '/' . $month . '/' . $filename,
            'media_type' => $kind,
            'media_meta' => [
                'size' => (int) $file['size'],
                'mime' => $mime,
            ],
        ];
    }

    /**
     * Detect the media kind of the uploaded file without storing it.
     * Returns null when no valid upload or the type is not allowed.
     */
    public static function detectKind(): ?string
    {
        if (!isset($_FILES['file']) || (int) $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return null;
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string) $_FILES['file']['tmp_name']);
        if ($mime === false) {
            $mime = 'application/octet-stream';
        }
        return self::kindForMime($mime);
    }

    /**
     * Resolve a server-relative media_url (e.g. /storage/moments/images/2026/05/x.jpg)
     * to an absolute filesystem path. Returns null when invalid or missing.
     */
    public static function resolvePath(string $mediaUrl): ?string
    {
        $prefix = (string) config('media.url_prefix');
        if (!str_starts_with($mediaUrl, $prefix)) {
            return null;
        }
        $relative = substr($mediaUrl, strlen($prefix));
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }
        $path = realpath(rtrim((string) config('media.path'), '/\\') . $relative);
        if ($path === false || !is_file($path)) {
            return null;
        }
        return $path;
    }

    /**
     * Delete a stored file referenced by a media_url (best effort).
     */
    public static function delete(?string $mediaUrl): void
    {
        if ($mediaUrl === null || $mediaUrl === '') {
            return;
        }
        $path = self::resolvePath($mediaUrl);
        if ($path !== null) {
            @unlink($path);
        }
    }

    private static function kindForMime(string $mime): ?string
    {
        $allowed = config('media.allowed_mimes');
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

    private static function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'video/webm' => 'webm',
            'audio/mpeg' => 'mp3',
            'audio/mp4', 'audio/x-m4a' => 'm4a',
            'audio/wav', 'audio/x-wav' => 'wav',
            'audio/aac' => 'aac',
            'audio/ogg' => 'ogg',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }
}
