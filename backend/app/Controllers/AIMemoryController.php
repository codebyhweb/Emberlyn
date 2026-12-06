<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AIMemory;
use Emberlyn\Models\Pair;
use Emberlyn\Services\MemoryService;
use Emberlyn\Services\Validator;

/**
 * Phase 7 — AI Memory Center (long-term couple memory).
 *  GET    /ai/memory
 *  POST   /ai/memory/save
 *  DELETE /ai/memory/{id}
 */
final class AIMemoryController
{
    /**
     * GET /ai/memory?type=&q=&limit=
     */
    public function index(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];
        $type = (string) $request->input('type', 'all');
        $query = (string) $request->input('q', '');
        $limit = (int) $request->input('limit', 100);

        $memories = trim($query) !== ''
            ? AIMemory::search($pairId, $query, $limit)
            : AIMemory::listForPair($pairId, $type, $limit);

        Response::success([
            'memories' => $memories,
            'query' => $query,
            'types' => AIMemory::TYPES,
        ]);
    }

    /**
     * POST /ai/memory/save
     * Body: { memory_type, content }
     */
    public function save(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $errors = Validator::validate(
            $request->all(),
            [
                'memory_type' => 'required|string|in:' . implode(',', AIMemory::TYPES),
                'content' => 'required|string|min:2|max:4000',
            ]
        );
        if ($errors !== []) {
            Response::error('Please provide a valid memory.', 'VALIDATION_ERROR', 422, $errors);
        }

        $memory = MemoryService::save(
            (int) $pair['id'],
            (string) $request->input('memory_type', 'other'),
            (string) $request->input('content', '')
        );
        Response::success(['memory' => $memory], 'Memory saved.');
    }

    /**
     * DELETE /ai/memory/{id}
     */
    public function delete(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        if (!AIMemory::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Memory not found.', 'NOT_FOUND', 404);
        }
        AIMemory::delete($id);
        Response::success(null, 'Memory deleted.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to use the Memory Center.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
