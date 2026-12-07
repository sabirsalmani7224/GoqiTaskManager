<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Thrown anywhere in the request lifecycle; the front controller turns it
 * into a JSON error response with the given status code.
 */
class HttpException extends \RuntimeException
{
    /** @param array<string, string> $details field => message, for 422s */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function badRequest(string $message): self { return new self(400, $message); }
    public static function unauthorized(string $message = 'Authentication required'): self { return new self(401, $message); }
    public static function forbidden(string $message = 'You do not have permission to perform this action'): self { return new self(403, $message); }
    public static function notFound(string $message = 'Resource not found'): self { return new self(404, $message); }
    public static function conflict(string $message): self { return new self(409, $message); }

    /** @param array<string, string> $errors */
    public static function validation(array $errors): self
    {
        return new self(422, 'Validation failed', $errors);
    }
}
