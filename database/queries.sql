-- =============================================================
-- The queries the app actually runs (backend/src/Repositories/TaskRepository.php).
-- Literal values are used here so they can be EXPLAINed directly; the app
-- binds every value as a prepared-statement parameter.
--
-- Reasoning and before/after timings: database/QUERY_OPTIMIZATION.md
-- Reproduce:  php backend/bin/seed.php --bulk=50000
--             mysql -u root -t < database/queries.sql
-- =============================================================
USE task_manager;
SET @uid = (SELECT id FROM users WHERE email = 'alice@example.com');

-- -------------------------------------------------------------
-- Q1. A user's tasks by status, newest first, one page.
--     GET /api/tasks?status=todo&page=1   (regular user; user_id is forced
--     to the caller's id server-side)
--     Index: idx_tasks_user_status_created (user_id, status, created_at [, id])
-- -------------------------------------------------------------
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority,
       t.due_date, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
  FROM (SELECT t.id FROM tasks t
         WHERE t.user_id = @uid AND t.status = 'todo'
         ORDER BY t.created_at DESC, t.id DESC
         LIMIT 10 OFFSET 0) page
  JOIN tasks t ON t.id = page.id
  JOIN users u ON u.id = t.user_id
 ORDER BY t.created_at DESC, t.id DESC;

-- Q1b. Total for the pagination footer (index-only, no table rows read).
EXPLAIN ANALYZE
SELECT COUNT(*) FROM tasks t WHERE t.user_id = @uid AND t.status = 'todo';

-- -------------------------------------------------------------
-- Q2. Admin: all users' tasks with owner info, filtered by status.
--     GET /api/tasks?status=in-progress&page=1001   (admin, deep page)
--     Index: idx_tasks_status_created (status, created_at [, id])
-- -------------------------------------------------------------
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority,
       t.due_date, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
  FROM (SELECT t.id FROM tasks t
         WHERE t.status = 'in-progress'
         ORDER BY t.created_at DESC, t.id DESC
         LIMIT 10 OFFSET 10000) page
  JOIN tasks t ON t.id = page.id
  JOIN users u ON u.id = t.user_id
 ORDER BY t.created_at DESC, t.id DESC;

-- Q2b. Admin, no filter.  Index: idx_tasks_created (created_at [, id])
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority,
       t.due_date, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
  FROM (SELECT t.id FROM tasks t
         ORDER BY t.created_at DESC, t.id DESC
         LIMIT 10 OFFSET 900) page
  JOIN tasks t ON t.id = page.id
  JOIN users u ON u.id = t.user_id
 ORDER BY t.created_at DESC, t.id DESC;

-- -------------------------------------------------------------
-- Q3. Task counts per user, by status (admin dashboard).
--     GET /api/admin/stats
--     Index: idx_tasks_user_status_created as a covering index; the inner
--     GROUP BY streams in index order, so no temporary table.
-- -------------------------------------------------------------
EXPLAIN ANALYZE
SELECT u.id AS user_id, u.name, u.email,
       COALESCE(c.total, 0)       AS total,
       COALESCE(c.todo, 0)        AS todo,
       COALESCE(c.in_progress, 0) AS in_progress,
       COALESCE(c.done, 0)        AS done
  FROM users u
  LEFT JOIN (
       SELECT user_id,
              COUNT(*)                    AS total,
              SUM(status = 'todo')        AS todo,
              SUM(status = 'in-progress') AS in_progress,
              SUM(status = 'done')        AS done
         FROM tasks
        GROUP BY user_id
  ) c ON c.user_id = u.id
 ORDER BY total DESC, u.name;

-- -------------------------------------------------------------
-- Login lookup: unique index on email => const access, one row.
-- -------------------------------------------------------------
EXPLAIN
SELECT u.id, u.name, u.email, u.password_hash, r.name AS role
  FROM users u JOIN roles r ON r.id = u.role_id
 WHERE u.email = 'alice@example.com';
