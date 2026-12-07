<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domain\Role;
use App\Http\HttpException;
use App\Http\Request;
use App\Repositories\UserRepository;

/**
 * Route middleware.
 *  - authenticate(): 401 unless a valid, unexpired bearer token is present.
 *  - requireAdmin(): 403 unless the authenticated user is an admin.
 */
final class AuthGuard
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly UserRepository $users,
    ) {
    }

    public function authenticate(Request $request): void
    {
        $token = $request->bearerToken();
        if ($token === null) {
            throw HttpException::unauthorized();
        }
        try {
            $claimed = $this->jwt->verify($token);
        } catch (TokenException $e) {
            throw HttpException::unauthorized($e->getMessage());
        }

        // Re-read the role from the DB: a JWT can't be "un-issued", so this
        // makes role changes and account deletion take effect immediately
        // instead of after the token expires. It is a single PK lookup.
        $row = $this->users->findById($claimed->id);
        if ($row === null) {
            throw HttpException::unauthorized('Account no longer exists');
        }
        $request->user = new AuthUser((int) $row['id'], Role::from($row['role']));
    }

    public function requireAdmin(Request $request): void
    {
        if (!$request->user()->isAdmin()) {
            throw HttpException::forbidden('Admin access required');
        }
    }
}
