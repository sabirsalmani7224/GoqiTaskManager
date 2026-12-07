<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Repositories\AuditLogRepository;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;

/** Admin-only endpoints. The admin check is applied as route middleware. */
final class AdminController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TaskRepository $tasks,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** GET /api/admin/users — used for the owner picker and filter. */
    public function users(Request $request): Response
    {
        return Response::json(['data' => array_map(AuthController::presentUser(...), $this->users->all())]);
    }

    /** GET /api/admin/stats — task counts per user, by status. */
    public function stats(Request $request): Response
    {
        $rows = array_map(static fn (array $r) => [
            'user_id'     => (int) $r['user_id'],
            'name'        => $r['name'],
            'email'       => $r['email'],
            'role'        => $r['role'],
            'total'       => (int) $r['total'],
            'todo'        => (int) $r['todo'],
            'in_progress' => (int) $r['in_progress'],
            'done'        => (int) $r['done'],
        ], $this->tasks->countsPerUser());

        return Response::json(['data' => $rows]);
    }

    /** GET /api/admin/audit-logs */
    public function auditLogs(Request $request): Response
    {
        return Response::json(['data' => $this->audit->recent(50)]);
    }
}
