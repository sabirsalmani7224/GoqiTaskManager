<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domain\Role;

/** The authenticated caller, built from verified JWT claims. */
final readonly class AuthUser
{
    public function __construct(
        public int $id,
        public Role $role,
    ) {
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}
