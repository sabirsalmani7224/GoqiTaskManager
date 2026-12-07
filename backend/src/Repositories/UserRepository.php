<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\Role;
use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array{id:int,name:string,email:string,role:string,created_at:string}|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email, r.name AS role, u.created_at
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** Includes password_hash: only for the login flow, never returned to clients. */
    public function findByEmailWithHash(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email, u.password_hash, r.name AS role
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.email = ?'
        );
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    public function create(string $name, string $email, string $passwordHash, Role $role = Role::User): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (name, email, password_hash, role_id) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $passwordHash, $role->id()]);
        return (int) $this->db->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
    }

    public function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return list<array{id:int,name:string,email:string,role:string}> */
    public function all(): array
    {
        return $this->db->query(
            'SELECT u.id, u.name, u.email, r.name AS role
               FROM users u
               JOIN roles r ON r.id = u.role_id
              ORDER BY u.name, u.id'
        )->fetchAll();
    }
}
