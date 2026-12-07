<?php

declare(strict_types=1);

namespace App\Validation;

use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Http\HttpException;

/**
 * Server-side validation. Never trust the client: every field the React app
 * validates is validated again here. Returns a normalised, whitelisted
 * array (unknown fields are dropped) or throws a 422 with per-field errors.
 */
final class Validator
{
    /**
     * @param array<string, mixed> $input
     * @param bool $partial true for PATCH: only validate fields that are present
     * @return array<string, mixed>
     */
    public static function task(array $input, bool $partial = false): array
    {
        $errors = [];
        $out = [];

        if (!$partial || array_key_exists('title', $input)) {
            $title = $input['title'] ?? null;
            if (!is_string($title) || trim($title) === '') {
                $errors['title'] = 'Title is required';
            } elseif (mb_strlen(trim($title)) > 200) {
                $errors['title'] = 'Title must be at most 200 characters';
            } else {
                $out['title'] = trim($title);
            }
        }

        if (array_key_exists('description', $input)) {
            $desc = $input['description'];
            if ($desc !== null && !is_string($desc)) {
                $errors['description'] = 'Description must be text';
            } elseif (is_string($desc) && mb_strlen($desc) > 5000) {
                $errors['description'] = 'Description must be at most 5000 characters';
            } else {
                $out['description'] = ($desc === null || trim($desc) === '') ? null : trim($desc);
            }
        }

        if (array_key_exists('status', $input)) {
            if (!is_string($input['status']) || TaskStatus::tryFrom($input['status']) === null) {
                $errors['status'] = 'Status must be one of: ' . implode(', ', TaskStatus::values());
            } else {
                $out['status'] = $input['status'];
            }
        }

        if (array_key_exists('priority', $input)) {
            if (!is_string($input['priority']) || TaskPriority::tryFrom($input['priority']) === null) {
                $errors['priority'] = 'Priority must be one of: ' . implode(', ', TaskPriority::values());
            } else {
                $out['priority'] = $input['priority'];
            }
        }

        if (array_key_exists('due_date', $input)) {
            $due = $input['due_date'];
            if ($due === null || $due === '') {
                $out['due_date'] = null;
            } elseif (!is_string($due) || !self::isValidDate($due)) {
                $errors['due_date'] = 'Due date must be a valid date in YYYY-MM-DD format';
            } else {
                $out['due_date'] = $due;
            }
        }

        if (array_key_exists('user_id', $input)) {
            $uid = $input['user_id'];
            if (!is_int($uid) && !(is_string($uid) && ctype_digit($uid)) || (int) $uid < 1) {
                $errors['user_id'] = 'Owner must be a valid user id';
            } else {
                $out['user_id'] = (int) $uid;
            }
        }

        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        if ($partial && $out === []) {
            throw HttpException::validation(['_' => 'No updatable fields were provided']);
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name: string, email: string, password: string}
     */
    public static function registration(array $input): array
    {
        $errors = [];
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';

        if ($name === '') {
            $errors['name'] = 'Name is required';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Name must be at most 100 characters';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
            $errors['email'] = 'A valid email address is required';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters';
        } elseif (strlen($password) > 72) {
            // bcrypt silently truncates at 72 bytes; reject instead of surprising users.
            $errors['password'] = 'Password must be at most 72 characters';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must contain at least one letter and one number';
        }

        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        return ['name' => $name, 'email' => $email, 'password' => $password];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{email: string, password: string}
     */
    public static function login(array $input): array
    {
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $errors = [];
        if ($email === '') {
            $errors['email'] = 'Email is required';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        return ['email' => $email, 'password' => $password];
    }

    /**
     * Pagination + filter query params for GET /tasks.
     *
     * @param array<string, mixed> $query
     * @return array{page: int, per_page: int, status: ?string, user_id: ?int, q: ?string}
     */
    public static function taskListQuery(array $query): array
    {
        $errors = [];
        $page = self::positiveInt($query['page'] ?? '1');
        $perPage = self::positiveInt($query['per_page'] ?? '10');
        $status = $query['status'] ?? null;
        $userId = $query['user_id'] ?? null;
        $search = $query['q'] ?? null;

        if ($search !== null && (!is_string($search) || mb_strlen(trim($search)) > 100)) {
            $errors['q'] = 'Search must be at most 100 characters';
        }

        if ($page === null) {
            $errors['page'] = 'page must be a positive integer';
        }
        if ($perPage === null || $perPage > 100) {
            $errors['per_page'] = 'per_page must be between 1 and 100';
        }
        if ($status !== null && $status !== '' && (!is_string($status) || TaskStatus::tryFrom($status) === null)) {
            $errors['status'] = 'status must be one of: ' . implode(', ', TaskStatus::values());
        }
        if ($userId !== null && $userId !== '' && self::positiveInt($userId) === null) {
            $errors['user_id'] = 'user_id must be a positive integer';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        return [
            'page'     => (int) $page,
            'per_page' => (int) $perPage,
            'status'   => ($status === null || $status === '') ? null : (string) $status,
            'user_id'  => ($userId === null || $userId === '') ? null : self::positiveInt($userId),
            'q'        => (is_string($search) && trim($search) !== '') ? trim($search) : null,
        ];
    }

    /**
     * The caller's local calendar date (so "due today" matches the user's
     * day, not the server's UTC day). Defaults to the server date.
     *
     * @param array<string, mixed> $query
     */
    public static function dashboardDate(array $query): string
    {
        $date = $query['date'] ?? null;
        if ($date === null || $date === '') {
            return gmdate('Y-m-d');
        }
        if (!is_string($date) || !self::isValidDate($date)) {
            throw HttpException::validation(['date' => 'date must be a valid YYYY-MM-DD date']);
        }
        return $date;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value) && strlen($value) <= 9 && (int) $value > 0) {
            return (int) $value;
        }
        return null;
    }

    private static function isValidDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
