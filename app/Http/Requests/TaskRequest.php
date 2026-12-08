<?php

namespace App\Http\Requests;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validation for creating (POST) and updating (PUT/PATCH) a task
class TaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked by TaskPolicy in the controller
    }

    public function rules(): array
    {
        // On update every field is optional, so you can send only { "status": "done" }
        $titleRules = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];

        return [
            'title' => [...$titleRules, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(Task::STATUSES)],
            'priority' => ['sometimes', Rule::in(Task::PRIORITIES)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
        ];
    }
}
