<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Models\Incident;
use Emberlyn\Models\SystemLog;

/**
 * Phase 15 — Incident management (detection → alert → assign → resolve).
 */
final class IncidentService
{
    public static function create(array $data, ?int $adminId = null, string $detectedBy = 'admin'): array
    {
        $incident = Incident::create([
            'severity' => (string) ($data['severity'] ?? 'SEV3'),
            'title' => (string) $data['title'],
            'description' => $data['description'] ?? null,
            'assigned_admin_id' => $adminId,
            'detected_by' => $detectedBy,
        ]);
        SystemLog::write('app', 'warning', "Incident created: [{$incident['severity']}] {$incident['title']}", null, ['incident_id' => $incident['id']]);
        return $incident;
    }

    /**
     * Auto-create an incident from an alert signal.
     */
    public static function fromAlert(string $severity, string $title, string $description, array $metadata = []): array
    {
        return self::create([
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'metadata' => $metadata,
        ], null, 'alert');
    }

    public static function update(int $id, array $data, int $adminId): array
    {
        Incident::update($id, $data);
        SystemLog::write('app', 'info', "Incident updated: #{$id}", null, ['admin_id' => $adminId, 'data' => $data]);
        return Incident::findById($id) ?? ['id' => $id];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public static function list(?string $status = null, ?string $severity = null, int $limit = 50, int $offset = 0): array
    {
        return Incident::list($status, $severity, $limit, $offset);
    }

    public static function show(int $id): ?array
    {
        return Incident::findById($id);
    }

    public static function dashboard(): array
    {
        return [
            'open' => Incident::countOpen(),
            'by_severity' => [
                'SEV1' => (int) \Emberlyn\Config\Database::connection()->query("SELECT COUNT(*) FROM incidents WHERE severity='SEV1' AND status NOT IN ('resolved','closed')")->fetchColumn(),
                'SEV2' => (int) \Emberlyn\Config\Database::connection()->query("SELECT COUNT(*) FROM incidents WHERE severity='SEV2' AND status NOT IN ('resolved','closed')")->fetchColumn(),
                'SEV3' => (int) \Emberlyn\Config\Database::connection()->query("SELECT COUNT(*) FROM incidents WHERE severity='SEV3' AND status NOT IN ('resolved','closed')")->fetchColumn(),
                'SEV4' => (int) \Emberlyn\Config\Database::connection()->query("SELECT COUNT(*) FROM incidents WHERE severity='SEV4' AND status NOT IN ('resolved','closed')")->fetchColumn(),
            ],
        ];
    }
}
