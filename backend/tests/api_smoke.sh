#!/usr/bin/env bash
# End-to-end API checks against a running server with the default seed data.
#
#   php bin/seed.php && php -S localhost:8000 -t public public/index.php
#   ./tests/api_smoke.sh [base_url]
#
# Covers status codes for auth (401), RBAC (403), validation (422),
# CRUD, pagination/filtering, refresh-token rotation and logout.

set -u
BASE="${1:-http://localhost:8000}/api"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
PASS=0
FAIL=0

# check <expected_status> <description> <curl args...>
check() {
  local expected="$1" desc="$2"; shift 2
  local status
  status=$(curl -s -o "$TMP/body" -w '%{http_code}' "$@")
  if [[ "$status" == "$expected" ]]; then
    PASS=$((PASS + 1)); printf '  \033[32m✓\033[0m %-55s %s\n' "$desc" "$status"
  else
    FAIL=$((FAIL + 1)); printf '  \033[31m✗\033[0m %-55s got %s, want %s\n    %s\n' "$desc" "$status" "$expected" "$(head -c 300 "$TMP/body")"
  fi
}
json() { php -r '$d=json_decode(file_get_contents($argv[1]), true); foreach (explode(".", $argv[2]) as $k) { $d = $d[$k] ?? null; } echo is_scalar($d) ? $d : json_encode($d);' "$TMP/body" "$1"; }
login() { curl -s -c "$TMP/jar_$1" -X POST "$BASE/auth/login" -H 'Content-Type: application/json' -d "{\"email\":\"$1@example.com\",\"password\":\"$2\"}" | php -r 'echo json_decode(stream_get_contents(STDIN))->access_token ?? "";'; }
J=(-H 'Content-Type: application/json')

echo "Authentication"
check 200 "health check" "$BASE/health"
check 401 "list tasks without a token" "$BASE/tasks"
check 401 "garbage bearer token" "$BASE/tasks" -H 'Authorization: Bearer abc.def.ghi'
check 401 "login with wrong password" -X POST "$BASE/auth/login" "${J[@]}" -d '{"email":"alice@example.com","password":"nope"}'
check 401 "login with unknown email (same message)" -X POST "$BASE/auth/login" "${J[@]}" -d '{"email":"nobody@example.com","password":"nope"}'
check 422 "login with empty body" -X POST "$BASE/auth/login" "${J[@]}" -d '{}'
check 422 "register with weak password" -X POST "$BASE/auth/register" "${J[@]}" -d '{"name":"X","email":"x@example.com","password":"short"}'
check 409 "register duplicate email (case-insensitive)" -X POST "$BASE/auth/register" "${J[@]}" -d '{"name":"X","email":"ALICE@Example.com","password":"Passw0rd!"}'
EMAIL="smoke$(date +%s)$RANDOM@example.com"
check 201 "register new user" -X POST "$BASE/auth/register" "${J[@]}" -d "{\"name\":\"Smoke\",\"email\":\"$EMAIL\",\"password\":\"Passw0rd!\"}"
[[ "$(json user.role)" == "user" ]] && echo "  ✓ new accounts are always role=user" || { echo "  ✗ registration role"; FAIL=$((FAIL+1)); }

ALICE=$(login alice 'Alice@123'); BOB=$(login bob 'Bob@12345'); ADMIN=$(login admin 'Admin@123')
A=(-H "Authorization: Bearer $ALICE"); B=(-H "Authorization: Bearer $BOB"); AD=(-H "Authorization: Bearer $ADMIN")

echo "Task CRUD (as alice)"
check 422 "create with invalid fields" -X POST "$BASE/tasks" "${A[@]}" "${J[@]}" -d '{"title":" ","status":"started","priority":"urgent","due_date":"2026-02-30"}'
check 400 "create with malformed JSON" -X POST "$BASE/tasks" "${A[@]}" "${J[@]}" -d '{oops'
check 201 "create task" -X POST "$BASE/tasks" "${A[@]}" "${J[@]}" -d '{"title":"Smoke task","priority":"high","due_date":"2027-01-15"}'
TID=$(json data.id)
check 200 "read own task" "$BASE/tasks/$TID" "${A[@]}"
check 200 "PATCH status" -X PATCH "$BASE/tasks/$TID" "${A[@]}" "${J[@]}" -d '{"status":"in-progress"}'
[[ "$(json data.status)" == "in-progress" ]] && echo "  ✓ status updated" || { echo "  ✗ status not updated"; FAIL=$((FAIL+1)); }
check 200 "PUT full update" -X PUT "$BASE/tasks/$TID" "${A[@]}" "${J[@]}" -d '{"title":"Smoke task v2","status":"done","priority":"low"}'
check 422 "PUT without title" -X PUT "$BASE/tasks/$TID" "${A[@]}" "${J[@]}" -d '{"status":"done"}'
check 200 "list filtered by status=done" "$BASE/tasks?status=done" "${A[@]}"
check 200 "list page 2 with per_page=2" "$BASE/tasks?page=2&per_page=2" "${A[@]}"
[[ "$(json meta.page)" == "2" && "$(json meta.per_page)" == "2" ]] && echo "  ✓ pagination meta correct" || { echo "  ✗ pagination meta"; FAIL=$((FAIL+1)); }
check 422 "list with invalid status" "$BASE/tasks?status=bogus" "${A[@]}"
check 422 "list with per_page=1000" "$BASE/tasks?per_page=1000" "${A[@]}"
check 405 "unsupported method" -X DELETE "$BASE/tasks" "${A[@]}"
check 404 "unknown endpoint" "$BASE/nope" "${A[@]}"

echo "Dashboard & search"
check 401 "dashboard without a token" "$BASE/dashboard"
check 200 "dashboard for today" "$BASE/dashboard?date=$(date +%F)" "${A[@]}"
[[ -n "$(json data.counts.open)" && "$(json data.week)" == \[* ]] && echo "  ✓ dashboard has counts and a 7-day week" || { echo "  ✗ dashboard shape"; FAIL=$((FAIL+1)); }
check 422 "dashboard with impossible date" "$BASE/dashboard?date=2026-02-30" "${A[@]}"
check 200 "search by title" "$BASE/tasks?q=Smoke" "${A[@]}"
[[ "$(json meta.total)" == "1" && -n "$(json meta.status_counts.done)" ]] && echo "  ✓ search narrows results and returns tab counts" || { echo "  ✗ search"; FAIL=$((FAIL+1)); }
check 200 "LIKE wildcards are escaped" "$BASE/tasks?q=%25" "${A[@]}"
[[ "$(json meta.total)" == "0" ]] && echo "  ✓ '%' matches literally, not everything" || { echo "  ✗ wildcard not escaped"; FAIL=$((FAIL+1)); }

echo "Authorization (RBAC)"
check 403 "bob reads alice's task" "$BASE/tasks/$TID" "${B[@]}"
check 403 "bob updates alice's task" -X PATCH "$BASE/tasks/$TID" "${B[@]}" "${J[@]}" -d '{"status":"todo"}'
check 403 "bob deletes alice's task" -X DELETE "$BASE/tasks/$TID" "${B[@]}"
ALICE_ID=$(curl -s "$BASE/auth/me" "${A[@]}" | php -r 'echo json_decode(stream_get_contents(STDIN))->user->id;')
check 403 "bob lists alice's tasks via ?user_id" "$BASE/tasks?user_id=$ALICE_ID" "${B[@]}"
check 403 "bob creates a task owned by alice" -X POST "$BASE/tasks" "${B[@]}" "${J[@]}" -d "{\"title\":\"x\",\"user_id\":$ALICE_ID}"
check 403 "bob calls admin stats" "$BASE/admin/stats" "${B[@]}"
check 403 "bob calls admin users" "$BASE/admin/users" "${B[@]}"
check 200 "bob's list only contains bob's tasks" "$BASE/tasks?per_page=100" "${B[@]}"
OWNERS=$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo implode(",", array_unique(array_map(fn($t)=>$t["owner"]["email"], $d["data"])));' "$TMP/body")
[[ "$OWNERS" == "bob@example.com" ]] && echo "  ✓ owners: $OWNERS" || { echo "  ✗ leaked owners: $OWNERS"; FAIL=$((FAIL+1)); }

echo "Admin"
check 200 "admin lists all tasks" "$BASE/tasks" "${AD[@]}"
check 200 "admin filters by owner" "$BASE/tasks?user_id=$ALICE_ID" "${AD[@]}"
check 200 "admin updates alice's task" -X PATCH "$BASE/tasks/$TID" "${AD[@]}" "${J[@]}" -d '{"priority":"high"}'
check 422 "admin assigns to non-existent user" -X PATCH "$BASE/tasks/$TID" "${AD[@]}" "${J[@]}" -d '{"user_id":999999}'
check 200 "admin stats" "$BASE/admin/stats" "${AD[@]}"
check 200 "audit log" "$BASE/admin/audit-logs" "${AD[@]}"
[[ "$(json data.0.action)" == "task.update" ]] && echo "  ✓ admin change was audited" || { echo "  ✗ audit log missing"; FAIL=$((FAIL+1)); }
check 204 "admin deletes alice's task" -X DELETE "$BASE/tasks/$TID" "${AD[@]}"
check 404 "deleted task is gone" "$BASE/tasks/$TID" "${A[@]}"

echo "Sessions"
cp "$TMP/jar_alice" "$TMP/jar_old"
check 200 "refresh rotates the refresh token" -X POST "$BASE/auth/refresh" -b "$TMP/jar_alice" -c "$TMP/jar_alice"
check 401 "replaying the old refresh token is rejected" -X POST "$BASE/auth/refresh" -b "$TMP/jar_old"
check 401 "...and revokes the whole token family" -X POST "$BASE/auth/refresh" -b "$TMP/jar_alice"
check 204 "logout" -X POST "$BASE/auth/logout" -b "$TMP/jar_bob"
check 401 "refresh after logout" -X POST "$BASE/auth/refresh" -b "$TMP/jar_bob"

echo
echo "Passed: $PASS  Failed: $FAIL"
[[ $FAIL -eq 0 ]]
