<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class RefreshTokenRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function create(int $userId, string $tokenHash, int $expiresAt): void
    {
        $this->db->prepare(
            'INSERT INTO refresh_tokens (user_id, token_hash, expires_at) VALUES (?, ?, FROM_UNIXTIME(?))'
        )->execute([$userId, $tokenHash, $expiresAt]);
    }

    /** @return array{id:int,user_id:int,expired:int,revoked:int}|null */
    public function findByHash(string $tokenHash): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, user_id,
                    (expires_at <= UTC_TIMESTAMP()) AS expired,
                    (revoked_at IS NOT NULL)        AS revoked
               FROM refresh_tokens
              WHERE token_hash = ?'
        );
        $stmt->execute([$tokenHash]);
        return $stmt->fetch() ?: null;
    }

    /** Atomically revoke; returns false if it was already revoked (lost a race). */
    public function revoke(int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Used by logout. Deleting (rather than revoking) means a later replay of
     * a logged-out cookie is just "invalid", not mistaken for token theft.
     */
    public function deleteByHash(string $tokenHash): void
    {
        $this->db->prepare('DELETE FROM refresh_tokens WHERE token_hash = ?')->execute([$tokenHash]);
    }

    public function revokeAllForUser(int $userId): void
    {
        $this->db->prepare(
            'UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND revoked_at IS NULL'
        )->execute([$userId]);
    }
}
