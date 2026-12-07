<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\AuthUser;

final class Request
{
    /** Set by the auth guard once the bearer token has been verified. */
    public ?AuthUser $user = null;

    /** @var array<string, string> route parameters, e.g. ['id' => '12'] */
    public array $params = [];

    /**
     * @param array<string, mixed>  $query
     * @param array<string, string> $headers lower-cased header names
     * @param array<string, string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        public readonly array $cookies,
        private readonly string $rawBody,
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach (getallheaders() ?: [] as $name => $value) {
            $headers[strtolower($name)] = $value;
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            rtrim($path, '/') ?: '/',
            $_GET,
            $headers,
            $_COOKIE,
            (string) file_get_contents('php://input'),
        );
    }

    /**
     * Decoded JSON body. Rejects malformed JSON and non-object bodies with 400.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if (trim($this->rawBody) === '') {
            return [];
        }
        try {
            $data = json_decode($this->rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw HttpException::badRequest('Request body must be valid JSON');
        }
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw HttpException::badRequest('Request body must be a JSON object');
        }
        return $data;
    }

    public function bearerToken(): ?string
    {
        $header = $this->headers['authorization'] ?? '';
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m) === 1) {
            return $m[1];
        }
        return null;
    }

    public function user(): AuthUser
    {
        if ($this->user === null) {
            throw HttpException::unauthorized();
        }
        return $this->user;
    }
}
