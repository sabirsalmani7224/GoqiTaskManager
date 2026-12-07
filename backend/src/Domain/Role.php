<?php

declare(strict_types=1);

namespace App\Domain;

/** Mirrors the rows of the `roles` table. */
enum Role: string
{
    case Admin = 'admin';
    case User  = 'user';

    public function id(): int
    {
        return match ($this) {
            self::Admin => 1,
            self::User  => 2,
        };
    }
}
