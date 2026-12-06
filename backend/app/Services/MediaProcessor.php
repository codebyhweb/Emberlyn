<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * Media post-processing: image thumbnails (GD) and video probing (ffmpeg).
 * Every capability degrades gracefully when the underlying extension/tool
 * is unavailable, so uploads never fail because a thumbnail can't be made.
 */
final class MediaProcessor
{
    /**
     * Create a JPEG thumbnail of an image. Returns the generated filename,
     * or null when GD is unavailable or the file cannot be decoded.
     */
    public static function imageThumbnail(string $srcPath, string $destDir, int $maxWidth = 480): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $info = @getimagesize($srcPath);
        if ($info === false) {
            return null;
        }
        [$width, $height, $type] = $info;

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($srcPath),
            IMAGETYPE_PNG => @imagecreatefrompng($srcPath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($srcPath),
            IMAGETYPE_GIF => @imagecreatefromgif($srcPath),
            default => false,
        };
        if ($src === false || $width < 1 || $height < 1) {
            return null;
        }

        $newWidth = min($maxWidth, $width);
        $newHeight = (int) round($newWidth * ($height / $width));
        $dst = imagecreatetruecolor($newWidth, $newHeight);
        if ($dst === false) {
            imagedestroy($src);
            return null;
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $filename = 'thumb-' . bin2hex(random_bytes(8)) . '.jpg';
        $saved = imagejpeg($dst, $destDir . '/' . $filename, 80);
        imagedestroy($src);
        imagedestroy($dst);

        return $saved ? $filename : null;
    }

    /**
     * Get image dimensions [width, height] or null.
     *
     * @return array{width: int, height: int}|null
     */
    public static function imageDimensions(string $srcPath): ?array
    {
        $info = @getimagesize($srcPath);
        if ($info === false) {
            return null;
        }
        return ['width' => (int) $info[0], 'height' => (int) $info[1]];
    }

    /**
     * Probe a video with ffmpeg. Returns duration (seconds) and an extracted
     * poster frame filename, each independently null when unavailable.
     *
     * @return array{duration: float|null, thumbnail_file: string|null}
     */
    public static function videoInfo(string $srcPath, string $destDir): array
    {
        if (!self::ffmpegAvailable()) {
            return ['duration' => null, 'thumbnail_file' => null];
        }
        return [
            'duration' => self::probeDuration($srcPath),
            'thumbnail_file' => self::extractFrame($srcPath, $destDir),
        ];
    }

    private static function ffmpegAvailable(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        if (str_contains((string) ini_get('disable_functions'), 'exec')) {
            return false;
        }
        @exec('ffmpeg -version 2>&1', $output, $code);
        return $code === 0;
    }

    private static function probeDuration(string $srcPath): ?float
    {
        @exec('ffmpeg -i ' . escapeshellarg($srcPath) . ' 2>&1', $output);
        foreach ($output as $line) {
            if (preg_match('/Duration:\s*(\d+):(\d+):(\d+(?:\.\d+)?)/', $line, $m)) {
                return (int) $m[1] * 3600 + (int) $m[2] * 60 + (float) $m[3];
            }
        }
        return null;
    }

    private static function extractFrame(string $srcPath, string $destDir): ?string
    {
        $filename = 'thumb-' . bin2hex(random_bytes(8)) . '.jpg';
        $dest = $destDir . '/' . $filename;
        @exec('ffmpeg -y -ss 0 -i ' . escapeshellarg($srcPath) . ' -frames:v 1 -q:v 2 ' . escapeshellarg($dest) . ' 2>&1');
        return is_file($dest) ? $filename : null;
    }
}
