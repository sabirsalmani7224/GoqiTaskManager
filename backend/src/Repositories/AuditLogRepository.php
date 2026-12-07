<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AuditLogRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @param array<string, mixed> $details */
    public function record(int $actorId, string $action, string $entityType, int $entityId, array $details = []): void
    {
        $this->db->prepare(
            'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, details) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $actorId,
            $action,
            $entityType,
            $entityId,
            $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.id, a.action, a.entity_type, a.entity_id, a.details, a.created_at,
                    a.actor_id, u.name AS actor_name
               FROM audit_logs a
               LEFT JOIN users u ON u.id = a.actor_id
              ORDER BY a.created_at DESC, a.id DESC
              LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static function (array $row): array {
            $row['details'] = $row['details'] === null ? null : json_decode($row['details'], true);
            return $row;
        }, $stmt->fetchAll());
    }
}
