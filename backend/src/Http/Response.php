<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /** @var array<string, string> */
    private array $headers = ['Content-Type' => 'application/json; charset=utf-8'];

    /** @var list<string> raw Set-Cookie header values */
    private array $cookies = [];

    public function __construct(
        public readonly int $status = 200,
        public readonly mixed $body = null,
    ) {
    }

    public static function json(mixed $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    /** @param array<string, mixed> $options */
    public function withCookie(string $name, string $value, array $options): self
    {
        $parts = [rawurlencode($name) . '=' . rawurlencode($value)];
        if (isset($options['expires'])) {
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s \G\M\T', (int) $options['expires']);
            $parts[] = 'Max-Age=' . max(0, (int) $options['expires'] - time());
        }
        $parts[] = 'Path=' . ($options['path'] ?? '/');
        if (!empty($options['secure'])) {
            $parts[] = 'Secure';
        }
        if (!empty($options['httponly'])) {
            $parts[] = 'HttpOnly';
        }
        $parts[] = 'SameSite=' . ($options['samesite'] ?? 'Lax');
        $this->cookies[] = implode('; ', $parts);
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        foreach ($this->cookies as $cookie) {
            header('Set-Cookie: ' . $cookie, false);
        }
        if ($this->status !== 204 && $this->body !== null) {
            echo json_encode($this->body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
    }
}
