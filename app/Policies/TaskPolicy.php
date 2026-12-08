<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

// Rule for every task action: you must own the task, or be an admin.
// Laravel finds this class automatically because of its name (Task -> TaskPolicy).
class TaskPolicy
{
    public function view(User $user, Task $task): bool
    {
        return $user->isAdmin() || $task->user_id === $user->id;
    }

    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }
}
