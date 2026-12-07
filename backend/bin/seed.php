<?php

declare(strict_types=1);

/*
 * Seeds demo users and tasks. Wipes existing users/tasks first.
 *
 *   php bin/seed.php              # 3 users + a handful of tasks
 *   php bin/seed.php --bulk=50000 # also generate N random tasks (for EXPLAIN)
 *
 * Demo logins (local development only):
 *   admin@example.com / Admin@123   (admin)
 *   alice@example.com / Alice@123   (user)
 *   bob@example.com   / Bob@12345   (user)
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Config;
use App\Database;
use App\Domain\Role;

Config::load(dirname(__DIR__) . '/.env');
$db = Database::connection();

// Relative due dates ("today", "+1 day") should match the machine's local
// calendar day, which is what the browser sends to /api/dashboard.
$localTz = getenv('TZ') ?: (preg_match('#zoneinfo/(.+)$#', (string) @readlink('/etc/localtime'), $m) ? $m[1] : 'UTC');
date_default_timezone_set($localTz);

$bulk = 0;
foreach ($argv as $arg) {
    if (preg_match('/^--bulk=(\d+)$/', $arg, $m)) {
        $bulk = (int) $m[1];
    }
}

$db->exec('DELETE FROM audit_logs');
$db->exec('DELETE FROM refresh_tokens');
$db->exec('DELETE FROM tasks');
$db->exec('DELETE FROM users');

$insertUser = $db->prepare('INSERT INTO users (name, email, password_hash, role_id) VALUES (?, ?, ?, ?)');
$users = [
    ['Admin',       'admin@example.com', 'Admin@123', Role::Admin],
    ['Alice Sharma', 'alice@example.com', 'Alice@123', Role::User],
    ['Bob Mehta',    'bob@example.com',   'Bob@12345', Role::User],
];
$ids = [];
foreach ($users as [$name, $email, $password, $role]) {
    $insertUser->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role->id()]);
    $ids[$email] = (int) $db->lastInsertId();
}

$insertTask = $db->prepare(
    'INSERT INTO tasks (user_id, title, description, status, priority, due_date, created_at)
     VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP() - INTERVAL ? MINUTE)'
);
$samples = [
    ['alice@example.com', 'Set up project repository', 'Initialise Git and add README', 'done', 'high', '-3 days', 600],
    ['alice@example.com', 'Design database schema', 'Users, roles, tasks with indexes', 'in-progress', 'high', '+1 day', 500],
    ['alice@example.com', 'Write API documentation', null, 'todo', 'medium', '+5 days', 400],
    ['alice@example.com', 'Review pull requests', 'Check the auth middleware PR', 'todo', 'low', null, 300],
    ['alice@example.com', 'Fix pagination on mobile', 'Buttons overflow under 375px', 'todo', 'high', 'today', 280],
    ['alice@example.com', 'Reply to QA feedback', null, 'todo', 'medium', '-2 days', 270],
    ['alice@example.com', 'Write unit tests for validator', null, 'in-progress', 'medium', '+3 days', 260],
    ['bob@example.com',   'Fix login redirect bug', 'Users land on a blank page after login', 'in-progress', 'high', '+2 days', 450],
    ['bob@example.com',   'Update dependencies', null, 'todo', 'low', '+10 days', 350],
    ['bob@example.com',   'Prepare sprint demo', 'Slides plus a live walkthrough', 'done', 'medium', '-1 day', 250],
    ['bob@example.com',   'Check slow query log', null, 'todo', 'medium', '-1 day', 240],
    ['admin@example.com', 'Rotate JWT secret', 'Schedule for next maintenance window', 'todo', 'high', '+7 days', 200],
    ['admin@example.com', 'Review access for new joiners', null, 'todo', 'medium', 'today', 190],
    ['admin@example.com', 'Approve Q1 roadmap', null, 'in-progress', 'high', '+1 day', 180],
    ['admin@example.com', 'Audit admin actions', null, 'done', 'low', '-1 day', 170],
];
foreach ($samples as [$email, $title, $desc, $status, $priority, $due, $ago]) {
    $insertTask->execute([
        $ids[$email], $title, $desc, $status, $priority,
        $due === null ? null : date('Y-m-d', strtotime($due)), $ago,
    ]);
}
// Seeded "done" tasks count as completed when they were created.
$db->exec("UPDATE tasks SET completed_at = created_at WHERE status = 'done' AND completed_at IS NULL");

if ($bulk > 0) {
    // Extra users so the per-user stats and admin views have realistic spread.
    $userIds = array_values($ids);
    for ($i = 1; $i <= 47; $i++) {
        $insertUser->execute(["Load User {$i}", "load{$i}@example.com", password_hash('Load@1234', PASSWORD_DEFAULT), Role::User->id()]);
        $userIds[] = (int) $db->lastInsertId();
    }

    $statuses = ['todo', 'in-progress', 'done'];
    $priorities = ['low', 'medium', 'high'];
    $batch = 1000;
    $db->beginTransaction();
    for ($done = 0; $done < $bulk; $done += $batch) {
        $n = min($batch, $bulk - $done);
        $rows = [];
        $params = [];
        for ($i = 0; $i < $n; $i++) {
            $rows[] = '(?, ?, ?, ?, ?, UTC_TIMESTAMP() - INTERVAL ? MINUTE)';
            array_push(
                $params,
                $userIds[array_rand($userIds)],
                'Generated task #' . ($done + $i + 1),
                $statuses[array_rand($statuses)],
                $priorities[array_rand($priorities)],
                mt_rand(0, 1) ? date('Y-m-d', strtotime('+' . mt_rand(-30, 60) . ' days')) : null,
                mt_rand(1000, 525600),   // spread over the last year
            );
        }
        $db->prepare(
            'INSERT INTO tasks (user_id, title, status, priority, due_date, created_at) VALUES ' . implode(',', $rows)
        )->execute($params);
    }
    $db->commit();
}

$count = (int) $db->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
$userCount = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
echo "Seeded {$userCount} users and {$count} tasks.\n";
