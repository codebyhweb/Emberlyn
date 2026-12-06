<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\VaultFolder;
use Emberlyn\Models\VaultItem;
use Emberlyn\Services\AccessControlService;
use Emberlyn\Services\AuditLogService;
use Emberlyn\Services\Validator;
use Emberlyn\Services\VaultStorageService;

/**
 * Phase 8 — Vault items: list, metadata, update, delete, audit logs.
 */
final class VaultController
{
    /**
     * GET /vault/list?folder_id=&type=&limit=
     * Vault home: folders + items, with locked counts and recent items.
     */
    public function index(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $pairId = (int) $pair['id'];
        $folderId = (int) $request->input('folder_id', 0);
        $type = (string) $request->input('type', 'all');
        $limit = (int) $request->input('limit', 200);

        $folders = VaultFolder::listForPair($pairId);
        if ($folderId > 0 && !VaultFolder::belongsToPair($folderId, $pairId)) {
            Response::error('Folder not found.', 'VAULT_FOLDER_NOT_FOUND', 404);
        }

        $items = $folderId > 0
            ? VaultItem::listForPair($pairId, $folderId, $type, $limit)
            : VaultItem::recentForPair($pairId, $limit);

        Response::success([
            'folders' => $folders,
            'items' => $items,
            'stats' => [
                'total_items' => VaultItem::countForPair($pairId),
                'locked_items' => VaultItem::countLockedForPair($pairId),
            ],
        ]);
    }

    /**
     * GET /vault/item/{id}
     */
    public function item(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        $item = VaultItem::findById($id);
        if ($item === null || (int) $item['pair_id'] !== (int) $pair['id']) {
            Response::error('Vault item not found.', 'VAULT_ITEM_NOT_FOUND', 404);
        }
        // Viewing metadata of a locked item still requires the vault unlocked.
        AccessControlService::assertItemAccess(
            $item,
            $request->user,
            $request->header(AccessControlService::VAULT_HEADER)
        );
        AuditLogService::log((int) $request->user['id'], 'view', $id);
        Response::success(['item' => $item]);
    }

    /**
     * PUT /vault/item/update/{id} — title, description, folder, lock toggle.
     */
    public function update(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        if (!VaultItem::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Vault item not found.', 'VAULT_ITEM_NOT_FOUND', 404);
        }
        $errors = Validator::validate($request->all(), [
            'title' => 'string|max:190',
            'description' => 'string|max:1000',
            'folder_id' => 'integer',
            'is_locked' => 'integer|min:0|max:1',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        $data = $request->all();
        foreach (['title', 'description', 'is_locked'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        if (array_key_exists('folder_id', $data)) {
            $folderId = (int) $data['folder_id'];
            if ($folderId > 0 && !VaultFolder::belongsToPair($folderId, (int) $pair['id'])) {
                Response::error('Folder not found.', 'VAULT_FOLDER_NOT_FOUND', 422);
            }
            $fields['folder_id'] = $folderId > 0 ? $folderId : null;
        }

        $item = VaultItem::update($id, $fields);
        AuditLogService::log((int) $request->user['id'], 'update', $id);
        Response::success(['item' => VaultItem::hydrate($item ?? [])], 'Vault item updated.');
    }

    /**
     * DELETE /vault/item/{id}
     */
    public function delete(Request $request): void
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
        VaultStorageService::deleteFiles($item);
        VaultItem::delete($id);
        AuditLogService::log((int) $request->user['id'], 'delete', $id);
        Response::success(null, 'Vault item deleted.');
    }

    /**
     * GET /vault/logs
     */
    public function logs(Request $request): void
    {
        [$pair, $partnerId] = AccessControlService::requirePair($request->user);
        $limit = (int) $request->input('limit', 100);
        Response::success([
            'logs' => AuditLogService::recentForCouple((int) $request->user['id'], $partnerId, $limit),
        ]);
    }
}
