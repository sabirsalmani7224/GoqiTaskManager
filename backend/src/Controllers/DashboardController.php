<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Repositories\TaskRepository;
use App\Validation\Validator;

/**
 * GET /api/dashboard?date=YYYY-MM-DD
 *
 * The Home page for the signed-in user (admins included see their own
 * tasks here; the Tasks page is where admins see everyone's). `date` is the
 * browser's local date, so "today" means the user's today.
 */
final class DashboardController
{
    public function __construct(private readonly TaskRepository $tasks)
    {
    }

    public function show(Request $request): Response
    {
        $userId = $request->user()->id;
        $today = new \DateTimeImmutable(Validator::dashboardDate($request->query), new \DateTimeZone('UTC'));
        $tomorrow = $today->modify('+1 day');
        $weekEnd = $today->modify('+6 days');
        $monday = $today->modify('monday this week');

        $counts = $this->tasks->dashboardCounts($userId, $today->format('Y-m-d'), $monday->format('Y-m-d 00:00:00'));
        $dueByDay = $this->tasks->dueCountsByDay($userId, $today->format('Y-m-d'), $weekEnd->format('Y-m-d'));

        $week = [];
        for ($d = $today; $d <= $weekEnd; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            $week[] = ['date' => $key, 'count' => $dueByDay[$key] ?? 0];
        }

        return Response::json([
            'data' => [
                'today'  => $today->format('Y-m-d'),
                'counts' => $counts,
                'focus'  => array_map(TaskController::present(...), $this->tasks->focus($userId, $tomorrow->format('Y-m-d'))),
                'week'   => $week,
                'recent' => array_map(TaskController::present(...), $this->tasks->recentlyUpdated($userId)),
            ],
        ]);
    }
}
