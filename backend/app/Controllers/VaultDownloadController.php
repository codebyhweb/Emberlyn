<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\VaultItem;
use Emberlyn\Services\AccessControlService;
use Emberlyn\Services\AuditLogService;
use Emberlyn\Services\EncryptionService;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\KeyManagementService;
use Emberlyn\Services\VaultStorageService;

/**
 * Phase 8 — Secure vault download/thumbnail streaming.
 *
 * Every request: JWT → couple check → locked-item unlock check → key
 * retrieval → decrypt → stream. Files are never served from a URL and
 * original filenames are never exposed.
 */
final class VaultDownloadController
{
    /**
     * GET /vault/download/{id} — decrypt + stream the original file.
     */
    public function download(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        $item = VaultItem::findById($id);
        if ($item === null || (int) $item['pair_id'] !== (int) $pair['id']) {
            Response::error('Vault item not found.', 'VAULT_ITEM_NOT_FOUND', 404);
        }
        AccessControlService::assertItemAccess(
            $item,
            $request->user,
            $request->header(AccessControlService::VAULT_HEADER)
        );

        $path = VaultStorageService::resolvePath((string) $item['encrypted_file_path']);
        if ($path === null) {
            Response::error('The encrypted file is missing.', 'FILE_MISSING', 404);
        }

        $plaintext = $this->decryptItem($path, $item, (int) $pair['id']);
        if ($plaintext === null) {
            Response::error('Could not decrypt this item. The data may be corrupted.', 'DECRYPT_FAILED', 500);
        }

        AuditLogService::log((int) $request->user['id'], 'download', $id);
        EventDispatcher::dispatch('vault_accessed', (int) $request->user['id'], (int) $pair['id'], ['item_id' => $id]);
        $this->streamPlaintext($plaintext, (string) $item['mime_type'], (string) $item['uuid'], (string) $item['file_type']);
    }

    /**
     * GET /vault/thumbnail/{id} — decrypt + stream the (encrypted) thumbnail.
     */
    public function thumbnail(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        $item = VaultItem::findById($id);
        if ($item === null || (int) $item['pair_id'] !== (int) $pair['id']) {
            Response::error('Vault item not found.', 'VAULT_ITEM_NOT_FOUND', 404);
        }
        if ($item['thumbnail_path'] === null || $item['thumbnail_iv'] === null || $item['thumbnail_tag'] === null) {
            Response::error('No thumbnail for this item.', 'NO_THUMBNAIL', 404);
        }
        AccessControlService::assertItemAccess(
            $item,
            $request->user,
            $request->header(AccessControlService::VAULT_HEADER)
        );

        $path = VaultStorageService::resolvePath((string) $item['thumbnail_path']);
        if ($path === null) {
            Response::error('The thumbnail is missing.', 'FILE_MISSING', 404);
        }

        $masterKey = KeyManagementService::ensureMasterKey((int) $pair['id']);
        $fileKey = EncryptionService::deriveFileKey($masterKey, (string) $item['uuid']);
        $aad = EncryptionService::aad((int) $pair['id'], (string) $item['uuid']);
        $plaintext = EncryptionService::decryptFileToString(
            $path,
            $fileKey,
            (string) $item['thumbnail_iv'],
            (string) $item['thumbnail_tag'],
            $aad
        );
        if ($plaintext === null) {
            Response::error('Could not decrypt the thumbnail.', 'DECRYPT_FAILED', 500);
        }

        AuditLogService::log((int) $request->user['id'], 'view', $id);
        $this->streamPlaintext($plaintext, 'image/jpeg', (string) $item['uuid'] . '.jpg', 'image');
    }

    private function decryptItem(string $path, array $item, int $pairId): ?string
    {
        $masterKey = KeyManagementService::ensureMasterKey($pairId);
        $fileKey = EncryptionService::deriveFileKey($masterKey, (string) $item['uuid']);
        $aad = EncryptionService::aad($pairId, (string) $item['uuid']);
        return EncryptionService::decryptFileToString(
            $path,
            $fileKey,
            (string) $item['encryption_iv'],
            (string) $item['encryption_tag'],
            $aad
        );
    }

    /**
     * Stream decrypted bytes with safe headers (no original filename).
     */
    private function streamPlaintext(string $plaintext, string $mime, string $uuidName, string $fileType): void
    {
        $extension = $this->extensionForType($fileType, $mime);
        $filename = $uuidName . '.' . $extension;
        $inline = in_array($fileType, ['image', 'video', 'audio'], true);

        // Prevent any buffering/compression so downloads stream cleanly.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) strlen($plaintext));
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');

        // Emit in chunks to avoid one giant echo on the wire.
        $chunkSize = 65536;
        $length = strlen($plaintext);
        for ($offset = 0; $offset < $length; $offset += $chunkSize) {
            echo substr($plaintext, $offset, $chunkSize);
            flush();
        }
        exit;
    }

    private function extensionForType(string $fileType, string $mime): string
    {
        return match ($fileType) {
            'video' => 'mp4',
            'audio' => 'mp3',
            'document' => 'pdf',
            'note' => 'txt',
            default => 'jpg',
        };
    }
}
