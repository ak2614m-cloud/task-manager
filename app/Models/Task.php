<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    use HasFactory;

    // Allowed values, used by validation and the factory
    public const STATUSES = ['todo', 'in-progress', 'done'];

    public const PRIORITIES = ['low', 'medium', 'high'];

    protected $fillable = ['user_id', 'title', 'description', 'status', 'priority', 'due_date'];

    // Same defaults as the database, so a new task shows them in the JSON right away
    protected $attributes = [
        'status' => 'todo',
        'priority' => 'medium',
    ];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
    ];

    // The owner of the task
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
