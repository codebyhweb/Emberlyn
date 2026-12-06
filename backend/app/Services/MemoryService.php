<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\AIMemory;

/**
 * Long-term memory layer for the AIE.
 *
 * Wraps the ai_memories store with validation, dedupe and search so both
 * explicit saves (Memory Center) and future AI auto-extractions share one
 * path. Vector search hooks into ai_embeddings later — see AIMemory::search.
 */
final class MemoryService
{
    /**
     * Save a memory. Returns the stored row, or the existing duplicate when
     * the exact same (pair, type, content) already exists.
     */
    public static function save(
        int $pairId,
        string $type,
        string $content,
        string $sourceModule = 'user',
        float $confidence = 1.0,
        ?array $metadata = null
    ): array {
        $type = in_array($type, AIMemory::TYPES, true) ? $type : 'other';
        $content = AISafetyService::sanitize($content, 4000);
        if ($content === '') {
            abort(422, 'Memory content cannot be empty.', 'VALIDATION_ERROR');
        }

        if (AIMemory::exists($pairId, $type, $content)) {
            $existing = AIMemory::listForPair($pairId, $type, 50);
            foreach ($existing as $row) {
                if ($row['content'] === $content) {
                    return $row;
                }
            }
        }

        return AIMemory::create([
            'pair_id' => $pairId,
            'memory_type' => $type,
            'content' => $content,
            'source_module' => $sourceModule,
            'confidence' => $confidence,
            'metadata' => $metadata,
        ]);
    }
}
