<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * All task SQL. Every value is bound as a parameter; the only dynamic SQL
 * is the list of column names in update(), which comes from a fixed
 * whitelist, never from user input.
 */
final class TaskRepository
{
    private const UPDATABLE = ['title', 'description', 'status', 'priority', 'due_date', 'user_id'];

    private const COLUMNS = 't.id, t.user_id, t.title, t.description, t.status, t.priority,
                             t.due_date, t.completed_at, t.created_at, t.updated_at,
                             u.name AS owner_name, u.email AS owner_email';

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Paginated list, newest first.
     *
     * $ownerId = null means "all owners" (admin view). Regular users always
     * get their own id passed in by the controller, so the WHERE user_id = ?
     * filter is what enforces row-level access, not the client.
     *
     * Query plans for each shape are documented in database/QUERY_OPTIMIZATION.md.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginate(?int $ownerId, ?string $status, ?string $search, int $page, int $perPage): array
    {
        [$whereSql, $params] = $this->where($ownerId, $status, $search);

        // COUNT(*) on tasks alone (no join needed) is index-only when there is no search term.
        $count = $this->db->prepare('SELECT COUNT(*) FROM tasks t' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $items = [];
        if ($total > 0) {
            // Deferred join: find the page's ids using only the (covering)
            // index, then fetch full rows + owner for just those 10 ids.
            // Without this, MySQL reads and discards OFFSET full rows; with
            // it, deep pages stay cheap (see QUERY_OPTIMIZATION.md).
            //
            // id DESC breaks ties between rows created in the same second so
            // pages are stable (no row shown twice or skipped).
            $stmt = $this->db->prepare(
                'SELECT ' . self::COLUMNS . '
                   FROM (SELECT t.id FROM tasks t' . $whereSql . '
                          ORDER BY t.created_at DESC, t.id DESC
                          LIMIT ? OFFSET ?) page
                   JOIN tasks t ON t.id = page.id
                   JOIN users u ON u.id = t.user_id
                  ORDER BY t.created_at DESC, t.id DESC'
            );
            $i = 1;
            foreach ($params as $p) {
                $stmt->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
            $stmt->bindValue($i, ($page - 1) * $perPage, PDO::PARAM_INT);
            $stmt->execute();
            $items = $stmt->fetchAll();
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Number of tasks in each status for the same owner/search scope as the
     * list (powers the tab counts). GROUP BY status over the covering index.
     *
     * @return array{todo: int, in-progress: int, done: int}
     */
    public function statusCounts(?int $ownerId, ?string $search): array
    {
        [$whereSql, $params] = $this->where($ownerId, null, $search);
        $stmt = $this->db->prepare('SELECT t.status, COUNT(*) AS n FROM tasks t' . $whereSql . ' GROUP BY t.status');
        $stmt->execute($params);

        $counts = ['todo' => 0, 'in-progress' => 0, 'done' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        return $counts;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT ' . self::COLUMNS . ' FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @param array<string, mixed> $data validated fields; must include user_id and title */
    public function create(array $data): int
    {
        $status = $data['status'] ?? 'todo';
        $stmt = $this->db->prepare(
            'INSERT INTO tasks (user_id, title, description, status, priority, due_date, completed_at)
             VALUES (:user_id, :title, :description, :status, :priority, :due_date,
                     IF(:is_done, UTC_TIMESTAMP(), NULL))'
        );
        $stmt->execute([
            'user_id'     => $data['user_id'],
            'title'       => $data['title'],
            'description' => $data['description'] ?? null,
            'status'      => $status,
            'priority'    => $data['priority'] ?? 'medium',
            'due_date'    => $data['due_date'] ?? null,
            'is_done'     => $status === 'done' ? 1 : 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $sets = [];
        $params = [];
        foreach (self::UPDATABLE as $column) {
            if (array_key_exists($column, $data)) {
                $sets[] = "`{$column}` = :{$column}";
                $params[$column] = $data[$column];
            }
        }
        if (array_key_exists('status', $data)) {
            // Keep the original completion time if it was already done;
            // clear it if the task is reopened. Feeds "Done this week".
            $sets[] = 'completed_at = IF(:is_done, COALESCE(completed_at, UTC_TIMESTAMP()), NULL)';
            $params['is_done'] = $data['status'] === 'done' ? 1 : 0;
        }
        if ($sets === []) {
            return;
        }
        $params['id'] = $id;
        $this->db->prepare('UPDATE tasks SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM tasks WHERE id = ?')->execute([$id]);
    }

    // ---- Home dashboard (always scoped to one user) -------------------------

    /**
     * One pass over the user's rows (located via the user_id prefix of
     * idx_tasks_user_status_created) for all four headline numbers.
     *
     * @return array{open: int, due_today: int, late: int, done_this_week: int}
     */
    public function dashboardCounts(int $userId, string $today, string $weekStartUtc): array
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(status <> 'done'), 0)                          AS open,
                    COALESCE(SUM(status <> 'done' AND due_date = :today), 0)    AS due_today,
                    COALESCE(SUM(status <> 'done' AND due_date < :today2), 0)   AS late,
                    COALESCE(SUM(status = 'done' AND completed_at >= :week), 0) AS done_this_week
               FROM tasks
              WHERE user_id = :uid"
        );
        $stmt->execute(['today' => $today, 'today2' => $today, 'week' => $weekStartUtc, 'uid' => $userId]);
        return array_map('intval', $stmt->fetch());
    }

    /**
     * Open tasks that are late or due by $until, most urgent first.
     * ORDER BY priority DESC uses the ENUM's internal order (high > medium > low).
     *
     * @return list<array<string, mixed>>
     */
    public function focus(int $userId, string $until, int $limit = 8): array
    {
        $stmt = $this->db->prepare(
            'SELECT ' . self::COLUMNS . '
               FROM tasks t JOIN users u ON u.id = t.user_id
              WHERE t.user_id = ? AND t.status <> \'done\'
                AND t.due_date IS NOT NULL AND t.due_date <= ?
              ORDER BY t.due_date ASC, t.priority DESC, t.id ASC
              LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $until);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Open tasks due on each day in [$from, $to].
     *
     * @return array<string, int> date => count
     */
    public function dueCountsByDay(int $userId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT due_date, COUNT(*) AS n FROM tasks
              WHERE user_id = ? AND status <> 'done' AND due_date BETWEEN ? AND ?
              GROUP BY due_date"
        );
        $stmt->execute([$userId, $from, $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['due_date']] = (int) $row['n'];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function recentlyUpdated(int $userId, int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            'SELECT ' . self::COLUMNS . '
               FROM tasks t JOIN users u ON u.id = t.user_id
              WHERE t.user_id = ?
              ORDER BY t.updated_at DESC, t.id DESC
              LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // ---- Admin --------------------------------------------------------------

    /**
     * Task counts per user, broken down by status (admin dashboard).
     *
     * Aggregates tasks first, then joins users. The inner GROUP BY user_id
     * streams over idx_tasks_user_status_created (already sorted by user_id,
     * and covering: user_id + status), so no temporary table is needed.
     * Grouping the joined rows instead was ~3x slower on 50k tasks.
     *
     * @return list<array<string, mixed>>
     */
    public function countsPerUser(): array
    {
        return $this->db->query(
            "SELECT u.id AS user_id, u.name, u.email, r.name AS role,
                    COALESCE(c.total, 0)       AS total,
                    COALESCE(c.todo, 0)        AS todo,
                    COALESCE(c.in_progress, 0) AS in_progress,
                    COALESCE(c.done, 0)        AS done
               FROM users u
               JOIN roles r ON r.id = u.role_id
               LEFT JOIN (
                    SELECT user_id,
                           COUNT(*)                     AS total,
                           SUM(status = 'todo')         AS todo,
                           SUM(status = 'in-progress')  AS in_progress,
                           SUM(status = 'done')         AS done
                      FROM tasks
                     GROUP BY user_id
               ) c ON c.user_id = u.id
              ORDER BY total DESC, u.name"
        )->fetchAll();
    }

    /**
     * Shared WHERE builder for the list, its total, and the tab counts.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(?int $ownerId, ?string $status, ?string $search): array
    {
        $where = [];
        $params = [];
        if ($ownerId !== null) {
            $where[] = 't.user_id = ?';
            $params[] = $ownerId;
        }
        if ($status !== null) {
            $where[] = 't.status = ?';
            $params[] = $status;
        }
        if ($search !== null) {
            // Escape LIKE wildcards so "50%" searches for a literal percent sign.
            // A leading-wildcard LIKE can't use a B-tree index; at scale this
            // would become a FULLTEXT index (see QUERY_OPTIMIZATION.md).
            $where[] = 't.title LIKE ?';
            $params[] = '%' . addcslashes($search, '%_\\') . '%';
        }
        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params];
    }
}
