<?php

declare(strict_types=1);

namespace App;

use App\Ai\GeminiClient;
use App\Auth\AuthGuard;
use App\Auth\JwtService;
use App\Controllers\AdminController;
use App\Controllers\AiController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\TaskController;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repositories\AuditLogRepository;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;

/**
 * Composition root: wires dependencies by hand (no container needed at this
 * size), registers routes, and converts exceptions into JSON responses.
 */
final class App
{
    public static function handle(Request $request): Response
    {
        try {
            if ($request->method === 'OPTIONS') {
                return self::withCors(Response::noContent());
            }
            return self::withCors(self::router()->dispatch($request));
        } catch (HttpException $e) {
            $body = ['error' => ['message' => $e->getMessage()]];
            if ($e->details !== []) {
                $body['error']['details'] = $e->details;
            }
            $response = Response::json($body, $e->status);
            if ($e->status === 401) {
                $response->withHeader('WWW-Authenticate', 'Bearer');
            }
            return self::withCors($response);
        } catch (\Throwable $e) {
            // Log the real error server-side; never leak internals to clients.
            error_log((string) $e);
            $message = Config::get('APP_ENV', 'production') === 'local'
                ? $e->getMessage()
                : 'Internal server error';
            return self::withCors(Response::json(['error' => ['message' => $message]], 500));
        }
    }

    private static function router(): Router
    {
        $db = Database::connection();
        $users = new UserRepository($db);
        $tasks = new TaskRepository($db);
        $refreshTokens = new RefreshTokenRepository($db);
        $audit = new AuditLogRepository($db);
        $jwt = new JwtService(Config::get('JWT_SECRET'), Config::int('ACCESS_TOKEN_TTL', 900));

        $guard = new AuthGuard($jwt, $users);
        $auth = $guard->authenticate(...);
        $admin = $guard->requireAdmin(...);

        $authController = new AuthController($users, $refreshTokens, $jwt, Config::int('REFRESH_TOKEN_TTL', 1209600));
        $taskController = new TaskController($tasks, $users, $audit);
        $adminController = new AdminController($users, $tasks, $audit);
        $dashboardController = new DashboardController($tasks);
        $aiController = new AiController(
            new GeminiClient(Config::get('GEMINI_API_KEY', ''), Config::get('GEMINI_MODEL', 'gemini-3.5-flash-lite')),
            $users,
        );

        $r = new Router();

        // Health check (no auth, no DB) — handy for Docker/load balancers.
        $r->add('GET', '/api/health', static fn () => Response::json(['status' => 'ok']));

        // Auth
        $r->add('POST', '/api/auth/register', $authController->register(...));
        $r->add('POST', '/api/auth/login', $authController->login(...));
        $r->add('POST', '/api/auth/refresh', $authController->refresh(...));
        $r->add('POST', '/api/auth/logout', $authController->logout(...));
        $r->add('GET', '/api/auth/me', $authController->me(...), [$auth]);

        // Tasks — every route requires a valid access token.
        $r->add('GET', '/api/tasks', $taskController->index(...), [$auth]);
        $r->add('POST', '/api/tasks', $taskController->store(...), [$auth]);
        $r->add('GET', '/api/tasks/{id}', $taskController->show(...), [$auth]);
        $r->add('PUT', '/api/tasks/{id}', $taskController->update(...), [$auth]);
        $r->add('PATCH', '/api/tasks/{id}', $taskController->update(...), [$auth]);
        $r->add('DELETE', '/api/tasks/{id}', $taskController->destroy(...), [$auth]);

        // Home dashboard for the signed-in user.
        $r->add('GET', '/api/dashboard', $dashboardController->show(...), [$auth]);

        // AI Chat: proposes tasks from a free-text requirement (creates nothing).
        $r->add('POST', '/api/ai/plan', $aiController->plan(...), [$auth]);

        // Admin only — authenticate (401) first, then role check (403).
        $r->add('GET', '/api/admin/users', $adminController->users(...), [$auth, $admin]);
        $r->add('GET', '/api/admin/stats', $adminController->stats(...), [$auth, $admin]);
        $r->add('GET', '/api/admin/audit-logs', $adminController->auditLogs(...), [$auth, $admin]);

        return $r;
    }

    /**
     * In development the React app calls the API through the Vite proxy
     * (same origin), so CORS is only needed if the API is called directly.
     */
    private static function withCors(Response $response): Response
    {
        return $response
            ->withHeader('Access-Control-Allow-Origin', Config::get('CORS_ORIGIN', 'http://localhost:5173'))
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
            ->withHeader('Vary', 'Origin')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-store');
    }
}
