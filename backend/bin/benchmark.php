<?php

declare(strict_types=1);

/*
 * Times the "before" and "after" versions of the main queries (median of 7).
 * Run after:  php bin/seed.php --bulk=50000
 *   php bin/benchmark.php
 * Results are discussed in database/QUERY_OPTIMIZATION.md.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Config;
use App\Database;

Config::load(dirname(__DIR__) . '/.env');
$pdo = Database::connection();

$q = [
 'Q3 join-then-group' => "SELECT u.id, COUNT(t.id), COALESCE(SUM(t.status='todo'),0) FROM users u LEFT JOIN tasks t ON t.user_id=u.id GROUP BY u.id,u.name,u.email ORDER BY 2 DESC, u.name",
 'Q3 pre-aggregate'   => "SELECT u.id, COALESCE(c.total,0) total FROM users u LEFT JOIN (SELECT user_id, COUNT(*) total, SUM(status='todo') todo, SUM(status='in-progress') ip, SUM(status='done') d FROM tasks GROUP BY user_id) c ON c.user_id=u.id ORDER BY total DESC, u.name",
 'Q2b offset 900 plain'    => "SELECT t.*, u.name FROM tasks t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC, t.id DESC LIMIT 10 OFFSET 900",
 'Q2b offset 900 deferred' => "SELECT t.*, u.name FROM (SELECT id FROM tasks ORDER BY created_at DESC, id DESC LIMIT 10 OFFSET 900) p JOIN tasks t ON t.id=p.id JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC, t.id DESC",
 'Q2b offset 40000 plain'    => "SELECT t.*, u.name FROM tasks t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC, t.id DESC LIMIT 10 OFFSET 40000",
 'Q2b offset 40000 deferred' => "SELECT t.*, u.name FROM (SELECT id FROM tasks ORDER BY created_at DESC, id DESC LIMIT 10 OFFSET 40000) p JOIN tasks t ON t.id=p.id JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC, t.id DESC",
 'Q2 status off 10000 plain'    => "SELECT t.*, u.name FROM tasks t JOIN users u ON u.id=t.user_id WHERE t.status='in-progress' ORDER BY t.created_at DESC, t.id DESC LIMIT 10 OFFSET 10000",
 'Q2 status off 10000 deferred' => "SELECT t.*, u.name FROM (SELECT id FROM tasks WHERE status='in-progress' ORDER BY created_at DESC, id DESC LIMIT 10 OFFSET 10000) p JOIN tasks t ON t.id=p.id JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC, t.id DESC",
 'Q1 no composite idx' => "SELECT t.*, u.name FROM tasks t IGNORE INDEX (idx_tasks_user_status_created,idx_tasks_status_created,idx_tasks_created) JOIN users u ON u.id=t.user_id WHERE t.user_id=(SELECT id FROM users WHERE email='alice@example.com') AND t.status='todo' ORDER BY t.created_at DESC, t.id DESC LIMIT 10",
 'Q1 with composite idx' => "SELECT t.*, u.name FROM (SELECT id FROM tasks WHERE user_id=(SELECT id FROM users WHERE email='alice@example.com') AND status='todo' ORDER BY created_at DESC, id DESC LIMIT 10) p JOIN tasks t ON t.id=p.id JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC, t.id DESC",
];
foreach ($q as $name => $sql) {
  $pdo->query($sql)->fetchAll(); // warm
  $ts = [];
  for ($i=0;$i<7;$i++){ $s=hrtime(true); $pdo->query($sql)->fetchAll(); $ts[]=(hrtime(true)-$s)/1e6; }
  sort($ts); printf("%-32s median %6.2f ms\n", $name, $ts[3]);
}
