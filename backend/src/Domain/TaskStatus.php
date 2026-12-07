<?php

declare(strict_types=1);

namespace App\Domain;

enum TaskStatus: string
{
    case Todo       = 'todo';
    case InProgress = 'in-progress';
    case Done       = 'done';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s) => $s->value, self::cases());
    }
}
