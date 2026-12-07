<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthUser;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AuditLogRepository;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;
use App\Validation\Validator;

/**
 * Authorization rules (enforced here, server-side):
 *  - user:  can list/create/read/update/delete only tasks they own.
 *           Touching someone else's task => 403. Cannot reassign ownership.
 *  - admin: can do everything on every task, including choosing the owner.
 *           Changes to other users' tasks are written to the audit log.
 */
final class TaskController
{
    public function __construct(
        private readonly TaskRepository $tasks,
        private readonly UserRepository $users,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** GET /api/tasks?status=&page=&per_page=&user_id= */
    public function index(Request $request): Response
    {
        $me = $request->user();
        $q = Validator::taskListQuery($request->query);

        if ($me->isAdmin()) {
            $ownerId = $q['user_id'];            // null => all users
        } else {
            if ($q['user_id'] !== null && $q['user_id'] !== $me->id) {
                throw HttpException::forbidden('You can only list your own tasks');
            }
            $ownerId = $me->id;                   // always scoped, whatever the client sends
        }

        $result = $this->tasks->paginate($ownerId, $q['status'], $q['q'], $q['page'], $q['per_page']);
        $totalPages = (int) max(1, ceil($result['total'] / $q['per_page']));

        return Response::json([
            'data' => array_map(self::present(...), $result['items']),
            'meta' => [
                'page'          => $q['page'],
                'per_page'      => $q['per_page'],
                'total'         => $result['total'],
                'total_pages'   => $totalPages,
                'status'        => $q['status'],
                'q'             => $q['q'],
                // Counts per status for the same owner + search scope (tab badges).
                'status_counts' => $this->tasks->statusCounts($ownerId, $q['q']),
            ],
        ]);
    }

    /** GET /api/tasks/{id} */
    public function show(Request $request): Response
    {
        $task = $this->findAuthorized($request);
        return Response::json(['data' => self::present($task)]);
    }

    /** POST /api/tasks */
    public function store(Request $request): Response
    {
        $me = $request->user();
        $data = Validator::task($request->json());
        $data['user_id'] = $this->resolveOwner($me, $data['user_id'] ?? null);

        $id = $this->tasks->create($data);
        $task = $this->tasks->find($id);

        if ($me->isAdmin() && $data['user_id'] !== $me->id) {
            $this->audit->record($me->id, 'task.create', 'task', $id, ['owner_id' => $data['user_id']]);
        }

        return Response::json(['data' => self::present($task)], 201)
            ->withHeader('Location', "/api/tasks/{$id}");
    }

    /** PUT /api/tasks/{id} (full replace) and PATCH /api/tasks/{id} (partial) */
    public function update(Request $request): Response
    {
        $me = $request->user();
        $task = $this->findAuthorized($request);
        $partial = $request->method === 'PATCH';
        $data = Validator::task($request->json(), $partial);

        if (array_key_exists('user_id', $data)) {
            $data['user_id'] = $this->resolveOwner($me, $data['user_id']);
        }
        if (!$partial) {
            // PUT replaces the resource: omitted optional fields reset to defaults.
            $data += ['description' => null, 'status' => 'todo', 'priority' => 'medium', 'due_date' => null];
        }

        $this->tasks->update((int) $task['id'], $data);
        $updated = $this->tasks->find((int) $task['id']);

        if ($me->isAdmin() && (int) $task['user_id'] !== $me->id) {
            $changes = [];
            foreach ($data as $field => $value) {
                if ($task[$field] !== $value) {
                    $changes[$field] = ['from' => $task[$field], 'to' => $value];
                }
            }
            $this->audit->record($me->id, 'task.update', 'task', (int) $task['id'], [
                'owner_id' => (int) $task['user_id'],
                'title'    => $task['title'],
                'changes'  => $changes,
            ]);
        }

        return Response::json(['data' => self::present($updated)]);
    }

    /** DELETE /api/tasks/{id} */
    public function destroy(Request $request): Response
    {
        $me = $request->user();
        $task = $this->findAuthorized($request);
        $this->tasks->delete((int) $task['id']);

        if ($me->isAdmin() && (int) $task['user_id'] !== $me->id) {
            $this->audit->record($me->id, 'task.delete', 'task', (int) $task['id'], [
                'owner_id' => (int) $task['user_id'],
                'title'    => $task['title'],
            ]);
        }
        return Response::noContent();
    }

    /** 404 if the task doesn't exist, 403 if it exists but isn't yours. */
    private function findAuthorized(Request $request): array
    {
        $me = $request->user();
        $task = $this->tasks->find((int) $request->params['id']);
        if ($task === null) {
            throw HttpException::notFound('Task not found');
        }
        if (!$me->isAdmin() && (int) $task['user_id'] !== $me->id) {
            throw HttpException::forbidden('You do not have access to this task');
        }
        return $task;
    }

    private function resolveOwner(AuthUser $me, ?int $requested): int
    {
        if ($requested === null || $requested === $me->id) {
            return $me->id;
        }
        if (!$me->isAdmin()) {
            throw HttpException::forbidden('Only admins can assign tasks to other users');
        }
        if (!$this->users->exists($requested)) {
            throw HttpException::validation(['user_id' => 'Owner does not exist']);
        }
        return $requested;
    }

    /** @param array<string, mixed> $t */
    public static function present(array $t): array
    {
        return [
            'id'          => (int) $t['id'],
            'title'       => $t['title'],
            'description' => $t['description'],
            'status'      => $t['status'],
            'priority'    => $t['priority'],
            'due_date'    => $t['due_date'],
            'completed_at' => self::iso($t['completed_at'] ?? null),
            'owner'       => [
                'id'    => (int) $t['user_id'],
                'name'  => $t['owner_name'],
                'email' => $t['owner_email'],
            ],
            'created_at'  => self::iso($t['created_at']),
            'updated_at'  => self::iso($t['updated_at']),
        ];
    }

    private static function iso(?string $mysqlUtc): ?string
    {
        return $mysqlUtc === null ? null : str_replace(' ', 'T', $mysqlUtc) . 'Z';
    }
}
