<?php

declare(strict_types=1);

namespace Aylam\Controllers;

use Aylam\Core\Request;
use Aylam\Core\Response;
use Aylam\Models\VaultFolder;
use Aylam\Models\VaultItem;
use Aylam\Services\AccessControlService;
use Aylam\Services\AnalyticsService;
use Aylam\Services\AuditLogService;
use Aylam\Services\FeatureGate;
use Aylam\Services\GamificationService;
use Aylam\Services\Validator;
use Aylam\Services\VaultStorageService;

/**
 * Phase 8 — Secure vault upload pipeline.
 * POST /vault/upload  (multipart: file + title + folder_id? + description? + is_locked?)
 */
final class VaultUploadController
{
    public function upload(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $pairId = (int) $pair['id'];

        FeatureGate::requirePremium($pairId, 'vault');

        $errors = Validator::validate($_POST, [
            'title' => 'required|string|max:190',
            'description' => 'string|max:1000',
            'folder_id' => 'integer',
            'is_locked' => 'integer|min:0|max:1',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $folderId = (int) ($_POST['folder_id'] ?? 0);
        if ($folderId > 0 && !VaultFolder::belongsToPair($folderId, $pairId)) {
            Response::error('Folder not found.', 'VAULT_FOLDER_NOT_FOUND', 422);
        }

        // Encrypt the uploaded file and stage it under the vault root.
        $processed = VaultStorageService::processUpload($pairId);

        $item = VaultItem::create([
            'uuid' => $processed['uuid'],
            'pair_id' => $pairId,
            'user_id' => (int) $request->user['id'],
            'folder_id' => $folderId > 0 ? $folderId : null,
            'title' => trim((string) $_POST['title']),
            'description' => isset($_POST['description']) && (string) $_POST['description'] !== '' ? trim((string) $_POST['description']) : null,
            'file_type' => $processed['file_type'],
            'encrypted_file_path' => $processed['encrypted_file_path'],
            'thumbnail_path' => $processed['thumbnail_path'],
            'file_size' => $processed['file_size'],
            'mime_type' => $processed['mime_type'],
            'encryption_iv' => $processed['encryption_iv'],
            'encryption_tag' => $processed['encryption_tag'],
            'thumbnail_iv' => $processed['thumbnail_iv'],
            'thumbnail_tag' => $processed['thumbnail_tag'],
            'is_locked' => !empty($_POST['is_locked']) ? 1 : 0,
        ]);

        GamificationService::createVaultItem($pairId);
        AuditLogService::log((int) $request->user['id'], 'upload', (int) $item['id']);
        AnalyticsService::track('vault_upload', 'feature', (int) $request->user['id'], $pairId, ['item_id' => (int) $item['id']]);

        Response::success(['item' => VaultItem::hydrate($item)], 'Secured in the Vault.', 201);
    }
}
