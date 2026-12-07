<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domain\Role;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Issues and verifies short-lived access tokens (HS256).
 *
 * The algorithm is pinned on decode via Key(..., 'HS256'), which blocks the
 * classic "alg: none" / algorithm-confusion attacks.
 */
final class JwtService
{
    private const ALG    = 'HS256';
    private const ISSUER = 'task-manager-api';

    public function __construct(
        #[\SensitiveParameter] private readonly string $secret,
        private readonly int $ttlSeconds,
    ) {
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('JWT secret must be at least 32 characters');
        }
    }

    public function ttl(): int
    {
        return $this->ttlSeconds;
    }

    public function issue(int $userId, Role $role, ?int $now = null): string
    {
        $now ??= time();
        return JWT::encode([
            'iss'  => self::ISSUER,
            'sub'  => (string) $userId,
            'role' => $role->value,
            'iat'  => $now,
            'nbf'  => $now,
            'exp'  => $now + $this->ttlSeconds,
        ], $this->secret, self::ALG);
    }

    /**
     * @throws TokenException when the token is invalid, tampered with or expired
     */
    public function verify(string $token): AuthUser
    {
        try {
            $claims = JWT::decode($token, new Key($this->secret, self::ALG));
        } catch (ExpiredException) {
            throw new TokenException('Access token has expired');
        } catch (\Throwable) {
            throw new TokenException('Invalid access token');
        }

        $role = Role::tryFrom((string) ($claims->role ?? ''));
        if (($claims->iss ?? null) !== self::ISSUER || !ctype_digit((string) ($claims->sub ?? '')) || $role === null) {
            throw new TokenException('Invalid access token');
        }
        return new AuthUser((int) $claims->sub, $role);
    }
}
