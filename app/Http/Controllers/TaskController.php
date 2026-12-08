<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaskRequest;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    // GET /api/tasks?status=done&page=2&per_page=10
    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::in(Task::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'user_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();

        // Load the owner in the same query batch (avoids one query per task)
        $query = Task::with('user:id,name,email');

        if ($user->isAdmin()) {
            // Admins see everything, and can narrow it down to one user
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->user_id);
            }
        } else {
            // Normal users only ever see their own tasks
            $query->where('user_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $tasks = $query->latest()->paginate($request->integer('per_page', 10));

        return response()->json($tasks);
    }

    public function store(TaskRequest $request)
    {
        $data = $request->validated();
        $data['user_id'] = $this->ownerId($request);

        $task = Task::create($data);

        return response()->json($task->load('user:id,name,email'), 201);
    }

    public function show(Task $task)
    {
        Gate::authorize('view', $task);

        return response()->json($task->load('user:id,name,email'));
    }

    public function update(TaskRequest $request, Task $task)
    {
        Gate::authorize('update', $task);

        $data = $request->validated();

        // Only an admin may move a task to another user
        if (! $request->user()->isAdmin()) {
            unset($data['user_id']);
        }

        $task->update($data);

        return response()->json($task->load('user:id,name,email'));
    }

    public function destroy(Task $task)
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }

    // Who should own a new task? Admins can pick a user, everyone else gets themselves.
    private function ownerId(Request $request): int
    {
        if ($request->user()->isAdmin() && $request->filled('user_id')) {
            return (int) $request->user_id;
        }

        return $request->user()->id;
    }
}
