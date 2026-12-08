<?php

declare(strict_types=1);

namespace App;

/**
 * Reads configuration from real environment variables, falling back to a
 * .env file for local development. Nothing secret is hard-coded.
 */
final class Config
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $envFile): void
    {
        if (is_readable($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                if (preg_match('/^(["\'])(.*)\1/', $value, $m)) {
                    $value = $m[2];                                   // quoted: keep everything inside
                } else {
                    $value = trim(preg_replace('/(^|\s+)#.*$/', '', $value));  // unquoted: drop "# comment"
                }
                self::$values[$key] = $value;
            }
        }
    }

    public static function get(string $key, ?string $default = null): string
    {
        // A real environment variable always wins over the .env file.
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        if ($default !== null) {
            return $default;
        }
        throw new \RuntimeException("Missing required config value: {$key}");
    }

    public static function int(string $key, int $default): int
    {
        return (int) self::get($key, (string) $default);
    }
}
