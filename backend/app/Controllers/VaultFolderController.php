<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\VaultFolder;
use Emberlyn\Services\AccessControlService;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\Validator;

/**
 * Phase 8 — Vault folders (albums / hidden archives).
 */
final class VaultFolderController
{
    /**
     * POST /vault/folder/create — { name, description?, is_locked? }
     */
    public function create(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $errors = Validator::validate($request->all(), [
            'name' => 'required|string|max:190',
            'description' => 'string|max:500',
            'is_locked' => 'integer|min:0|max:1',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            Response::error('Folder name is required.', 'VALIDATION_ERROR', 422);
        }

        $folder = VaultFolder::create([
            'pair_id' => (int) $pair['id'],
            'name' => $name,
            'description' => isset($request->all()['description']) && (string) $request->input('description', '') !== '' ? trim((string) $request->input('description', '')) : null,
            'is_locked' => (int) $request->input('is_locked', 0),
            'created_by' => (int) $request->user['id'],
        ]);
        GamificationService::createVaultFolder((int) $pair['id']);
        Response::success(['folder' => VaultFolder::hydrate($folder)], 'Folder created.', 201);
    }

    /**
     * GET /vault/folders
     */
    public function index(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        Response::success(['folders' => VaultFolder::listForPair((int) $pair['id'])]);
    }

    /**
     * PUT /vault/folder/update — { id, name?, description?, is_locked? }
     */
    public function update(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $id = (int) $request->input('id', 0);
        if (!VaultFolder::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Folder not found.', 'VAULT_FOLDER_NOT_FOUND', 404);
        }
        $errors = Validator::validate($request->all(), [
            'name' => 'string|max:190',
            'description' => 'string|max:500',
            'is_locked' => 'integer|min:0|max:1',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $fields = [];
        $data = $request->all();
        foreach (['name', 'description', 'is_locked'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }
        $folder = VaultFolder::update($id, $fields);
        Response::success(['folder' => VaultFolder::hydrate($folder ?? [])], 'Folder updated.');
    }

    /**
     * DELETE /vault/folder/delete — { id } (items move to "uncategorized")
     */
    public function delete(Request $request): void
    {
        [$pair, ] = AccessControlService::requirePair($request->user);
        $id = (int) $request->input('id', 0);
        if (!VaultFolder::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Folder not found.', 'VAULT_FOLDER_NOT_FOUND', 404);
        }
        VaultFolder::delete($id); // FK sets vault_items.folder_id to NULL
        Response::success(null, 'Folder deleted.');
    }
}
