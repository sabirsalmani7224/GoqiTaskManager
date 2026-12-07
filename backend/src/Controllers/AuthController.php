<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\JwtService;
use App\Config;
use App\Domain\Role;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\UserRepository;
use App\Validation\Validator;

/**
 * Token model:
 *  - Access token: short-lived JWT (15 min), returned in the JSON body. The
 *    React app keeps it in memory only (not localStorage), so XSS can't
 *    simply read a long-lived credential out of storage.
 *  - Refresh token: random 256-bit value in an HttpOnly, SameSite=Strict
 *    cookie scoped to /api/auth. Stored server-side as a SHA-256 hash, so
 *    it can be revoked (logout) and is rotated on every use.
 */
final class AuthController
{
    private const COOKIE = 'refresh_token';
    private const COOKIE_PATH = '/api/auth';
    /** bcrypt hash of a throwaway string; same cost as real hashes. */
    private const DUMMY_HASH = '$2y$12$xnNG34kIb7mkW9r2Cax9X.Kzduh7hD7vqrm6QnH4pAasAaSqPjEte';

    public function __construct(
        private readonly UserRepository $users,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly JwtService $jwt,
        private readonly int $refreshTtl,
    ) {
    }

    public function register(Request $request): Response
    {
        $data = Validator::registration($request->json());

        if ($this->users->findByEmailWithHash($data['email']) !== null) {
            throw HttpException::conflict('An account with this email already exists');
        }

        try {
            $id = $this->users->create($data['name'], $data['email'], password_hash($data['password'], PASSWORD_DEFAULT));
        } catch (\PDOException $e) {
            // Unique key still guards the race where two requests pass the check above.
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw HttpException::conflict('An account with this email already exists');
            }
            throw $e;
        }

        // Public registration always creates a regular user; admins are seeded.
        return $this->issueSession($id, Role::User, 201);
    }

    public function login(Request $request): Response
    {
        $data = Validator::login($request->json());
        $user = $this->users->findByEmailWithHash($data['email']);

        // Verify against a dummy hash when the email is unknown so response
        // time doesn't reveal which emails are registered.
        $hash = $user['password_hash'] ?? self::DUMMY_HASH;
        $ok = password_verify($data['password'], $hash);

        if ($user === null || !$ok) {
            // Same message for both cases: no account enumeration.
            throw HttpException::unauthorized('Invalid email or password');
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash((int) $user['id'], password_hash($data['password'], PASSWORD_DEFAULT));
        }

        return $this->issueSession((int) $user['id'], Role::from($user['role']));
    }

    public function refresh(Request $request): Response
    {
        $raw = $request->cookies[self::COOKIE] ?? '';
        if (!is_string($raw) || $raw === '') {
            throw HttpException::unauthorized('No refresh token');
        }

        $row = $this->refreshTokens->findByHash(hash('sha256', $raw));
        if ($row === null) {
            throw HttpException::unauthorized('Invalid refresh token');
        }
        if ((int) $row['revoked'] === 1) {
            // A revoked token being replayed means it was probably stolen:
            // kill every session for this user (refresh-token reuse detection).
            $this->refreshTokens->revokeAllForUser((int) $row['user_id']);
            throw HttpException::unauthorized('Refresh token reuse detected; please log in again');
        }
        if ((int) $row['expired'] === 1) {
            throw HttpException::unauthorized('Session expired; please log in again');
        }
        // Rotation: the old token is single-use. revoke() is atomic, so two
        // concurrent refreshes with the same token can't both succeed.
        if (!$this->refreshTokens->revoke((int) $row['id'])) {
            throw HttpException::unauthorized('Invalid refresh token');
        }

        $user = $this->users->findById((int) $row['user_id']);
        if ($user === null) {
            throw HttpException::unauthorized('Account no longer exists');
        }
        return $this->issueSession((int) $user['id'], Role::from($user['role']));
    }

    public function logout(Request $request): Response
    {
        $raw = $request->cookies[self::COOKIE] ?? '';
        if (is_string($raw) && $raw !== '') {
            $this->refreshTokens->deleteByHash(hash('sha256', $raw));
        }
        return Response::noContent()->withCookie(self::COOKIE, '', $this->cookieOptions(time() - 3600));
    }

    public function me(Request $request): Response
    {
        $user = $this->users->findById($request->user()->id);
        if ($user === null) {
            throw HttpException::unauthorized('Account no longer exists');
        }
        return Response::json(['user' => self::presentUser($user)]);
    }

    private function issueSession(int $userId, Role $role, int $status = 200): Response
    {
        $refresh = bin2hex(random_bytes(32));
        $refreshExpires = time() + $this->refreshTtl;
        $this->refreshTokens->create($userId, hash('sha256', $refresh), $refreshExpires);

        $user = $this->users->findById($userId);

        return Response::json([
            'access_token' => $this->jwt->issue($userId, $role),
            'token_type'   => 'Bearer',
            'expires_in'   => $this->jwt->ttl(),
            'user'         => self::presentUser($user ?? []),
        ], $status)->withCookie(self::COOKIE, $refresh, $this->cookieOptions($refreshExpires));
    }

    /** @return array<string, mixed> */
    private function cookieOptions(int $expires): array
    {
        return [
            'expires'  => $expires,
            'path'     => self::COOKIE_PATH,
            'httponly' => true,
            'secure'   => Config::get('APP_ENV', 'production') !== 'local',
            'samesite' => 'Strict',
        ];
    }

    /** @param array<string, mixed> $user */
    public static function presentUser(array $user): array
    {
        return [
            'id'    => (int) ($user['id'] ?? 0),
            'name'  => $user['name'] ?? '',
            'email' => $user['email'] ?? '',
            'role'  => $user['role'] ?? 'user',
        ];
    }
}
