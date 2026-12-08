# Task Manager — PHP / MySQL / React, with AI Chat

A full-stack task manager with a PHP REST API, a MySQL database and a React front end.
It has JWT authentication, role-based access control (admin / user) and an **AI Chat** powered by Google Gemini.

## ✨ Highlight: AI Chat

Describe what needs to happen in plain English. The AI turns it into ready-to-create tasks.

> **You:** "We launch the new landing page next Friday. Bob does the design, Alice writes the copy, and someone needs to set up analytics by tomorrow."
>
> **AI Chat:** proposes 3 tasks, each with a title, a short description, a priority, a real due date (Friday's date, not the word "Friday") and an assignee: Bob, Alice, and you for analytics.

- **Splits requirements into tasks.** Each task gets a verb-first title, a short description, a priority (high / medium / low) and a due date. Relative dates like "tomorrow", "next Friday" or "end of month" become real dates.
- **Assigns them to people.**
  - Admins: the AI picks the right teammate when you name someone ("Bob does the design"), and you can change the assignee before creating.
  - Regular users: tasks are always assigned to themselves.
- **You stay in control.** Nothing is created until you review the list: untick tasks, change priorities or assignees, then click **Create**.
- **It remembers the conversation.** Follow-ups like *"also add a QA pass the day before"* work, and tasks you already created aren't suggested twice.
- **It's safe by design.**
  - The Gemini key stays on the server.
  - The AI's answer must match a JSON schema, and is then re-checked by the same validator as the rest of the API.
  - Tasks are created through the normal `POST /api/tasks`, so permissions and the audit log still apply.

Open it from **AI Chat** in the sidebar. Setup is one line in `backend/.env` (see [Running it locally](#running-it-locally)).

## Other pages

The UI has a sidebar layout:
- **Home:** a dashboard with open / due today / late / done-this-week counts, a Focus list and a 7-day view.
- **Tasks:** status tabs with counts, search, and an owner filter for admins.
- **AI Chat:** described above.
- **Admin console** (admins only): workload per person and an activity log.

| Task | Status |
|---|---|
| 1. Full-stack CRUD app | ✅ Done |
| 2. Authentication & authorization | ✅ Done, including bonus **refresh tokens** (rotated, with reuse detection) and **audit logging of admin actions** |
| 3. Database design & query optimization | ✅ Done: schema, queries, `EXPLAIN ANALYZE`, and two tuning changes with measured before/after numbers |
| 4–6. Docker, Node/Postgres, Cloud | Not attempted |
| 7. AI | ✅ **AI Chat**: Gemini turns plain-English requirements into prioritised, dated, assigned tasks |

**Time spent:** _4 Hours_

---

## Stack

- **Backend:** PHP 8.2+ (written on 8.5) with no framework. It uses Composer, PSR-4 autoloading, PSR-12 style,
  PDO with real prepared statements, and `firebase/php-jwt`. Tests use PHPUnit 11 and a curl smoke-test script.
- **Database:** MySQL 8+ with InnoDB and utf8mb4.
- **AI:** the Google Gemini API (`gemini-3.5-flash-lite` by default), called from PHP with curl and structured JSON output.
- **Frontend:** React 19, React Router 7 and Vite. It uses plain CSS, an inline SVG icon set, and no UI library.

## Running it locally

Prerequisites: PHP ≥ 8.2 with `pdo_mysql` and `curl`, Composer, MySQL ≥ 8, Node ≥ 20, and a free Gemini API key for AI Chat.

```bash
# 1. Database: schema plus a least-privilege app user
mysql -u root < database/schema.sql
mysql -u root -e "CREATE USER 'task_app'@'localhost' IDENTIFIED BY 'choose-a-password';
                  GRANT SELECT, INSERT, UPDATE, DELETE ON task_manager.* TO 'task_app'@'localhost';"

# 2. Backend
cd backend
cp .env.example .env            # set DB_PASS, JWT_SECRET (openssl rand -hex 32) and GEMINI_API_KEY
composer install
php bin/seed.php                # demo users + tasks
php -S localhost:8000 -t public public/index.php

# 3. Frontend (new terminal)
cd frontend
npm install
npm run dev                     # http://localhost:5173  (proxies /api to :8000)
```

### Enabling AI Chat

1. Create a free API key at [Google AI Studio](https://aistudio.google.com/apikey).
2. Put it in `backend/.env`. `backend/.env.example` has the template:
   ```ini
   GEMINI_API_KEY=your-key-here
   GEMINI_MODEL=gemini-3.5-flash-lite   # optional: any Gemini model that supports generateContent
   ```
3. Restart nothing: PHP reads `.env` on every request. Open **AI Chat** in the sidebar.

Without a key, the rest of the app works normally, and AI Chat shows "AI is not configured on the server".
`backend/.env` is git-ignored, so the key is never committed.

**Demo accounts** (created by `bin/seed.php`, for local use only):

| Email | Password | Role |
|---|---|---|
| admin@example.com | Admin@123 | admin |
| alice@example.com | Alice@123 | user |
| bob@example.com | Bob@12345 | user |

### Tests

```bash
cd backend
vendor/bin/phpunit             # 21 unit tests: validation and JWT (expiry, tampering, alg=none)
./tests/api_smoke.sh           # 48 end-to-end checks against the running API (run after a fresh seed)
```

### Reproducing the Task 3 numbers

```bash
cd backend
php bin/seed.php --bulk=50000  # 50 users, ~50k tasks
mysql -u root -t < ../database/queries.sql
php bin/benchmark.php
php bin/seed.php               # back to the small demo data set
```

---

## API

All responses are JSON. Errors have the shape `{"error": {"message": "...", "details": {"field": "..."}}}`.

| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/api/auth/register` | — | 201. Always creates a `user`, never an admin. 409 if the email is taken. |
| POST | `/api/auth/login` | — | 200 `{access_token, expires_in, user}` and sets the refresh cookie |
| POST | `/api/auth/refresh` | refresh cookie | Rotates the refresh token and returns a new access token |
| POST | `/api/auth/logout` | refresh cookie | 204. Deletes the refresh token and clears the cookie |
| GET | `/api/auth/me` | Bearer | The current user |
| GET | `/api/tasks?status=&q=&page=&per_page=&user_id=` | Bearer | Paginated list. `q` searches titles. `user_id` is admin-only. `meta.status_counts` feeds the tab badges. |
| POST | `/api/tasks` | Bearer | 201 plus a `Location` header. Only admins may set `user_id`. |
| GET | `/api/tasks/{id}` | Bearer | 403 if the task isn't yours (unless you're an admin) |
| PUT | `/api/tasks/{id}` | Bearer | Full replace. `title` is required. |
| PATCH | `/api/tasks/{id}` | Bearer | Partial update, e.g. `{"status":"done"}` |
| DELETE | `/api/tasks/{id}` | Bearer | 204 |
| GET | `/api/dashboard?date=YYYY-MM-DD` | Bearer | Home page data for the caller's own tasks: counts, focus list, the next 7 days, recently updated. `date` is the browser's local date. |
| POST | `/api/ai/plan` | Bearer | AI Chat. Body `{message, history?, date?}`. Gemini turns the requirement into **proposed** tasks (title, description, priority, due date, assignee). Creates nothing; the UI creates the confirmed ones via `POST /api/tasks`. Regular users can only get themselves as assignee. |
| GET | `/api/admin/users` | Bearer + admin | Feeds the owner picker and filter |
| GET | `/api/admin/stats` | Bearer + admin | Task counts per user, by status |
| GET | `/api/admin/audit-logs` | Bearer + admin | The 50 most recent admin actions |

**Status codes used:**

| Code | Meaning here |
|---|---|
| 200 / 201 / 204 | Success |
| 400 | Malformed JSON |
| 401 | Missing, invalid or expired token, or bad login |
| 403 | Logged in but not allowed |
| 404 | Not found |
| 405 | Wrong method |
| 409 | Duplicate email |
| 422 | Validation errors, listed per field |
| 500 | Server error (no internals leaked outside `APP_ENV=local`) |

**Task fields:**

| Field | Rule |
|---|---|
| `title` | Required, at most 200 characters |
| `description` | Optional, at most 5000 characters |
| `status` | `todo`, `in-progress` or `done` |
| `priority` | `low`, `medium` or `high` |
| `due_date` | `YYYY-MM-DD` or null; impossible dates like `2026-02-30` are rejected |
| `owner` | `user_id` |

## Project layout

```
backend/
  public/index.php            front controller
  src/App.php                 composition root: wiring, routes, exception → JSON
  src/Http/                   Request, Response, Router, HttpException
  src/Auth/                   JwtService, AuthGuard (401/403 middleware), AuthUser
  src/Controllers/            Auth, Task, Dashboard, Admin
  src/Repositories/           all SQL lives here (User, Task, RefreshToken, AuditLog)
  src/Validation/Validator.php  server-side validation and whitelisting
  src/Domain/                 Role, TaskStatus, TaskPriority enums
  bin/seed.php, bin/benchmark.php
  tests/                      PHPUnit tests + api_smoke.sh
database/
  schema.sql                  DDL: tables, FKs, constraints, indexes
  queries.sql                 the app's main queries, ready to EXPLAIN
  QUERY_OPTIMIZATION.md       index choices, plans, measured tuning (Task 3 write-up)
  explain/                    raw EXPLAIN ANALYZE output
frontend/src/
  api/client.js               fetch wrapper: in-memory token, silent refresh on 401
  auth/AuthContext.jsx        session state; restores the session on load
  auth/ProtectedRoute.jsx     redirects to /login; admin-only routes
  pages/                      Login, Register, Home, Tasks, Admin
  components/                 Layout (sidebar + top bar), TaskList, TaskForm, Menu, Avatar, Icon, …
  lib/                        useTasks / useAdminUsers hooks, date helpers, client-side validation
  assets/goqii-logo.jpg       logo taken from the assessment PDF
```

---

## Key design decisions

### Authentication

- **Passwords** are hashed with `password_hash()` (bcrypt via `PASSWORD_DEFAULT`) and checked with
  `password_verify()`. Old hashes are upgraded on login with `password_needs_rehash()`.
  Passwords longer than 72 bytes are rejected, because bcrypt would otherwise silently truncate them.
- **Login doesn't reveal which emails exist.** An unknown email and a wrong password get the same message. For
  unknown emails the API still verifies against a dummy hash, so response time doesn't give it away either.
- **Two tokens:**
  - **Access token:** a JWT signed with HS256, valid for 15 minutes. The React app keeps it in memory only,
    never in `localStorage`, so an XSS bug can't read a long-lived credential out of storage.
  - **Refresh token:** a random 256-bit value in an `HttpOnly; SameSite=Strict` cookie, valid for 14 days and
    scoped to `/api/auth`. It is stored in the database only as a SHA-256 hash.
- **Rotation and reuse detection.** Each refresh revokes the old token and issues a new one. If a revoked token
  is ever presented again, it was probably stolen, so every session for that user is revoked.
- **Logout deletes the refresh token.** Its access token stays valid for at most 15 minutes. That's the usual
  JWT trade-off, and it is kept small by the short TTL.
- **The JWT algorithm is pinned** when decoding, which blocks `alg: none` and algorithm-confusion attacks.
  There are tests for both.
- **The role is re-read from the database on every request** (one primary-key lookup). Demoting or deleting a
  user takes effect immediately instead of when their token expires.

### Authorization (RBAC)

The API enforces it in `AuthGuard` (401 vs 403) and `TaskController`. The UI only mirrors it.
- **A user** always has their task list forced to their own id, whatever the client sends. Reading, updating
  or deleting someone else's task returns **403**. Asking for another user's list via `?user_id=`, or creating
  a task for someone else, also returns 403.
- **An admin** can see and manage every task, filter by owner and reassign tasks. Changes an admin makes to
  other users' tasks are written to `audit_logs`.
- **Registration** can never create an admin.
- **On the React side,** `ProtectedRoute` redirects to `/login` when logged out and redirects non-admins away
  from `/admin`. The Admin nav link, owner filter and owner picker are only rendered for admins. This is a UX
  layer only; the API is the real security boundary.

### API & validation

- **Validation:** every field is validated on the server and normalised. Unknown fields are dropped, so the
  client can't mass-assign values. React validates the same rules first for instant feedback, then shows the
  server's 422 field errors next to the matching inputs.
- **SQL injection:** all values are bound parameters, with `ATTR_EMULATE_PREPARES = false`. The only dynamic
  SQL is column names, and those come from a fixed whitelist.
- **Pagination:** `page` and `per_page` (capped at 100), with `meta.total` and `total_pages`. Ordering is
  `created_at DESC, id DESC`, so pages are stable.

### Frontend

- The access token is held in memory. On a 401, the client refreshes once and retries. Concurrent requests
  share a single refresh, which matters because rotation means two parallel refreshes would trip reuse
  detection.
- Filters, search and the current page live in the URL (`?status=done&q=api&page=2`), so reload and back/forward work.
- **Quick task:** the top-bar button, or pressing <kbd>N</kbd> anywhere, opens the new-task dialog. Pages
  re-fetch through a shared `dataVersion` counter passed down from the layout.
- **Dates:** "due today" uses the browser's local date, sent to `/api/dashboard`, not the server's UTC day.
  `completed_at` is set when a task becomes done and cleared if it's reopened. That makes "Done this week"
  accurate, rather than guessing from `updated_at`.
- The UI handles loading, empty and error states (with Retry). Each row shows its own busy state while it
  updates. Stale requests are cancelled with `AbortController`.

### AI Chat (Gemini)

- **Propose, then confirm.** `/api/ai/plan` only returns suggestions. The user can untick tasks, change the priority or the assignee (admins), then click Create. That goes through the normal `POST /api/tasks`, so validation, RBAC and the audit log apply unchanged.
- **The model's output is untrusted.** The response is constrained with a JSON schema, then every task is re-checked with `Validator::task`. Assignees are forced into the allowed set: everyone for admins, only yourself for users.
- **The key stays server-side.** It's in `GEMINI_API_KEY`, sent as a header (not in the URL), and the browser never calls Google.
- **Reliability.** Transient 429/5xx responses are retried with backoff; after that the user gets a clear error.
- **Context.** The last 10 chat turns are sent as context, with already-created tasks marked, so follow-ups like "also add QA the day before" work without duplicating tasks.

### Database (Task 3)

See [`database/QUERY_OPTIMIZATION.md`](database/QUERY_OPTIMIZATION.md). In short:
- **Composite indexes** are built to match the queries: equality columns first, then the sort column.
  InnoDB's implicit primary-key suffix covers the `id` tiebreaker.
- **Composite index on a user's tasks:** 50k rows went from a full scan to a covering-index range read,
  **15.3 ms → 0.15 ms**.
- **Deferred join for pagination:** deep pages went **29.9 ms → 0.3 ms** at offset 900, and
  **49.8 ms → 6.7 ms** at offset 40,000.
- **Per-user counts:** grouping before the join removed the temp table, **33.7 ms → 13.9 ms**.

## Known limitations / next steps

- **Login rate limiting.** There is none yet. I'd add a per-IP and per-account limit (e.g. Redis or a
  `login_attempts` table).
- **Multiple tabs.** Two tabs refreshing at the same moment can trigger reuse detection and log the user out.
  A short grace window for the previous token, or a cross-tab lock, would fix it.
- **Password reset.** Not built. It would use a single-use, hashed, expiring token table like
  `refresh_tokens`, plus email delivery.
- **Keyset pagination.** The next step at large scale; see the optimization doc.
- **Search uses `LIKE '%term%'`,** which can't use an index. It's fine at this size; a `FULLTEXT` index is the
  next step.
- **No React tests.** I'd add Vitest and React Testing Library for `TaskForm` validation and the
  `ProtectedRoute` redirects.
- **Admin 403 vs 404.** For another user's task the API returns 403 (as the spec asks), which confirms the task
  id exists. Some systems return 404 instead to avoid revealing that.
