<?php

declare(strict_types=1);

namespace Tests;

use App\Auth\JwtService;
use App\Auth\TokenException;
use App\Domain\Role;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

final class JwtServiceTest extends TestCase
{
    private const SECRET = 'test-secret-that-is-at-least-32-characters-long';

    public function testIssuedTokenVerifiesWithUserAndRole(): void
    {
        $jwt = new JwtService(self::SECRET, 900);
        $user = $jwt->verify($jwt->issue(42, Role::Admin));

        self::assertSame(42, $user->id);
        self::assertTrue($user->isAdmin());
    }

    public function testExpiredTokenIsRejected(): void
    {
        $jwt = new JwtService(self::SECRET, 60);
        $token = $jwt->issue(1, Role::User, now: time() - 3600);

        $this->expectException(TokenException::class);
        $this->expectExceptionMessage('expired');
        $jwt->verify($token);
    }

    public function testTokenSignedWithAnotherSecretIsRejected(): void
    {
        $other = new JwtService(str_repeat('x', 40), 900);
        $this->expectException(TokenException::class);
        (new JwtService(self::SECRET, 900))->verify($other->issue(1, Role::User));
    }

    public function testRoleCannotBeEscalatedByEditingThePayload(): void
    {
        $jwt = new JwtService(self::SECRET, 900);
        [$header, , $signature] = explode('.', $jwt->issue(1, Role::User));
        $forgedPayload = JWT::urlsafeB64Encode(json_encode([
            'iss' => 'task-manager-api', 'sub' => '1', 'role' => 'admin',
            'iat' => time(), 'nbf' => time(), 'exp' => time() + 900,
        ]));

        $this->expectException(TokenException::class);
        $jwt->verify("{$header}.{$forgedPayload}.{$signature}");
    }

    public function testAlgNoneIsRejected(): void
    {
        $header = JWT::urlsafeB64Encode('{"typ":"JWT","alg":"none"}');
        $payload = JWT::urlsafeB64Encode(json_encode(['iss' => 'task-manager-api', 'sub' => '1', 'role' => 'admin', 'exp' => time() + 900]));

        $this->expectException(TokenException::class);
        (new JwtService(self::SECRET, 900))->verify("{$header}.{$payload}.");
    }

    public function testShortSecretIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new JwtService('too-short', 900);
    }
}
