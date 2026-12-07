# Schema & Query Optimization (Task 3)

- Schema DDL: [`schema.sql`](schema.sql)
- The queries the app runs, ready to `EXPLAIN`: [`queries.sql`](queries.sql)
- Raw `EXPLAIN ANALYZE` output: [`explain/after.txt`](explain/after.txt), [`explain/before_vs_after_indexes.txt`](explain/before_vs_after_indexes.txt)
- Timing script: [`../backend/bin/benchmark.php`](../backend/bin/benchmark.php)

All numbers below come from MySQL 26.10 (InnoDB) on a laptop, with **50 users and 50,008 tasks**
(`php backend/bin/seed.php --bulk=50000`). Each figure is the median of 7 warm runs.

---

## 1. Schema

```
roles (id PK, name UNIQUE)
  1 ──< users (id PK, email UNIQUE, role_id FK → roles)
          1 ──< tasks (id PK, user_id FK → users ON DELETE CASCADE)
          1 ──< refresh_tokens (token_hash UNIQUE, user_id FK, ON DELETE CASCADE)
          1 ──< audit_logs (actor_id FK, ON DELETE SET NULL)
```

| Decision | Why |
|---|---|
| `roles` lookup table + `users.role_id` FK | The spec asks for roles as an entity. Adding a role is an `INSERT`, not an `ALTER TABLE` on `users`. The API maps it to a PHP `enum Role`. |
| `tasks.status` / `priority` as `ENUM` | Small fixed sets. They take 1 byte each, so the composite indexes stay narrow, and the database rejects bad values even if a bug skips app validation. Trade-off: adding a value needs an `ALTER`. A lookup table would be better if statuses were user-configurable. |
| `tasks.user_id` FK `ON DELETE CASCADE` | A user's tasks have no meaning without the user. |
| `audit_logs.actor_id` FK `ON DELETE SET NULL` | Audit history must outlive the admin who made the change. |
| `users.email UNIQUE` | Used for login lookups. It is also the source of truth for "email already taken" (the API catches error 1062 for the race between two simultaneous registrations). Emails are lower-cased before storage, so the unique check is effectively case-insensitive. |
| `CHECK (CHAR_LENGTH(TRIM(title)) > 0)` | Defence in depth: blank titles are rejected even outside the API. |
| `refresh_tokens.token_hash CHAR(64) UNIQUE` | Only the SHA-256 hash is stored, so a DB leak doesn't hand out live sessions. The unique index makes lookup a single-row read. |
| `DATETIME` stored in UTC | The connection runs `SET time_zone = '+00:00'`, and the API returns ISO-8601 `…Z`. The browser formats it in local time. |
| `utf8mb4` | Full Unicode, including emoji, in titles and descriptions. |

## 2. Indexes on `tasks`, and the query each one serves

InnoDB stores the primary key (`id`) at the end of every secondary index. So `(user_id, status, created_at)`
is physically `(user_id, status, created_at, id)`, which matches the `ORDER BY created_at DESC, id DESC`
sort exactly. MySQL can read the index backwards and never sort.

| Index | Serves | Notes |
|---|---|---|
| `idx_tasks_user_status_created (user_id, status, created_at)` | **Q1** a user's tasks by status, newest first. **Q1b** its `COUNT(*)`. **Q3** per-user counts. The FK on `user_id`. | Equality columns first (`user_id`, `status`), then the sort column. Its leftmost prefix `(user_id)` also covers "all my tasks" with no status filter, and it satisfies the FK, so no separate `user_id` index is needed. |
| `idx_tasks_status_created (status, created_at)` | **Q2** admin view filtered by status | Without it, admin + status filter falls back to a full scan and a sort. |
| `idx_tasks_created (created_at)` | **Q2b** admin view with no filter | Lets "newest first" read the index backwards instead of sorting 50k rows. |

**Indexes I chose not to add:**
- `priority` or `due_date`: the app doesn't filter or sort on them yet. Each extra index slows every write.
- A separate `(user_id)` index: redundant, because the composite index's leftmost prefix already covers it.

## 3. The queries, with plans

### Q1. A user's tasks by status (the hottest query)

```sql
SELECT … FROM (SELECT t.id FROM tasks t
                WHERE t.user_id = ? AND t.status = ?
                ORDER BY t.created_at DESC, t.id DESC LIMIT ? OFFSET ?) page
JOIN tasks t ON t.id = page.id
JOIN users u ON u.id = t.user_id
ORDER BY t.created_at DESC, t.id DESC;
```

```
-> Covering index lookup on t using idx_tasks_user_status_created
     (user_id = @uid, status = 'todo') (reverse)   rows=10
-> Single-row index lookup on t using PRIMARY     loops=10
-> Single-row index lookup on u using PRIMARY     loops=10
```

| | Plan | Time |
|---|---|---|
| Without the composite index | `Table scan on t` (50,008 rows) → filter → `Sort` | **15.3 ms** |
| With it | Covering index range read in reverse order, stops after 10 rows | **0.15 ms** (~100×) |

The `COUNT(*)` for the pager is a `Covering index lookup` on the same index and never touches table rows.

### Q2. Admin: all tasks with owner info

Same shape as Q1, using `idx_tasks_status_created` (filtered) or `idx_tasks_created` (unfiltered).
The join to `users` is a `Single-row index lookup on u using PRIMARY` for each of the 10 rows on the page.

### Q3. Task counts per user (admin dashboard)

```sql
SELECT u.id, u.name, u.email, COALESCE(c.total,0) total, …
  FROM users u
  LEFT JOIN (SELECT user_id, COUNT(*) total,
                    SUM(status='todo') todo, SUM(status='in-progress') in_progress, SUM(status='done') done
               FROM tasks GROUP BY user_id) c ON c.user_id = u.id
 ORDER BY total DESC, u.name;
```

```
-> Group aggregate: count(0), sum(...), ...
   -> Covering index scan on tasks using idx_tasks_user_status_created   rows=50008
```

The `LEFT JOIN` keeps users with zero tasks in the result.

## 4. Tuning I did, with measurements

### 4a. Deferred join for pagination

`LIMIT 10 OFFSET n` makes MySQL produce and then discard `n` rows. In the naive version those are full rows
joined to `users`. For admin pages past the first few, the optimizer decided random lookups were too expensive
and switched to **a full table scan and filesort**:

```
-- naive, OFFSET 900
-> Limit/Offset: 10/900
   -> Nested loop inner join  loops=910
      -> Sort: t.created_at DESC, t.id DESC
         -> Table scan on t   rows=50008
```

Fix: page through the **index only** (`SELECT id … LIMIT … OFFSET …`, which is covering), then fetch full rows
and owner info for just those 10 ids.

```
-- deferred join, OFFSET 900
-> Covering index scan on t using idx_tasks_created (reverse)  rows=910
-> Single-row index lookup on t using PRIMARY   loops=10
```

| Page | Naive | Deferred join |
|---|---|---|
| Admin, unfiltered, offset 900 | 29.9 ms | **0.30 ms** |
| Admin, unfiltered, offset 40,000 | 49.8 ms | **6.7 ms** |
| Admin, status filter, offset 10,000 | 13.6 ms | **2.7 ms** |

Implemented in `TaskRepository::paginate()`.

### 4b. Aggregate before joining (Q3)

The first version did `users LEFT JOIN tasks … GROUP BY u.id`. MySQL grouped 50k joined rows into a
**temporary table**:

```
-> Aggregate using temporary table
   -> Nested loop left join
```

Grouping `tasks` by `user_id` first lets MySQL stream through `idx_tasks_user_status_created`. That index is
already ordered by `user_id` and holds `status`, so it is covering. This gives a `Group aggregate` with no temp
table, and the result joins 50 summary rows to `users`.

| | Time |
|---|---|
| Join, then group | 33.7 ms |
| Group, then join | **13.9 ms** |

Implemented in `TaskRepository::countsPerUser()`.

## 5. What I'd do next at larger scale

- **Keyset (cursor) pagination.** Replace `OFFSET` with `WHERE (created_at, id) < (?, ?)`, so every page costs
  the same no matter how deep. I kept page numbers because the spec asks for basic pagination and the UI shows
  "page X of Y". The deferred join already limits the cost of `OFFSET`.
- **Approximate or cached totals.** `COUNT(*)` for the admin "all tasks" view still reads the whole index
  (~50k entries, a few ms). At millions of rows I'd cache it or show "10,000+".
- **Pre-computed counters.** For a dashboard hit constantly, I'd maintain a `user_task_counts` table, updated
  in the same transaction as task writes, instead of aggregating on every request.
- **Full-text search.** Searching titles would need a `FULLTEXT(title, description)` index, not `LIKE '%…%'`.
