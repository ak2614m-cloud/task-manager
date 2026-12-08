<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    // GET /api/admin/stats - how many tasks each user has, split by status.
    // One GROUP BY query instead of counting in PHP or running a query per user.
    public function stats(Request $request)
    {
        if (! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Only admins can see this.'], 403);
        }

        $rows = DB::table('users')
            // LEFT JOIN so users with zero tasks are still listed
            ->leftJoin('tasks', 'tasks.user_id', '=', 'users.id')
            ->select('users.id as user_id', 'users.name', 'users.email')
            ->selectRaw('COUNT(tasks.id) as total')
            ->selectRaw("SUM(CASE WHEN tasks.status = 'todo' THEN 1 ELSE 0 END) as todo")
            ->selectRaw("SUM(CASE WHEN tasks.status = 'in-progress' THEN 1 ELSE 0 END) as in_progress")
            ->selectRaw("SUM(CASE WHEN tasks.status = 'done' THEN 1 ELSE 0 END) as done")
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderBy('users.name')
            ->get();

        return response()->json($rows);
    }
}
