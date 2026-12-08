<?php

use App\Models\Task;
use App\Models\User;

// Small helper: log in a user and return the auth header for requests
function loginAs(User $user): array
{
    return ['Authorization' => 'Bearer '.auth('api')->login($user)];
}

beforeEach(function () {
    $this->alice = User::factory()->create();
    $this->bob = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

// ---------- Listing ----------

test('listing tasks needs a token', function () {
    $this->getJson('/api/tasks')->assertUnauthorized();
});

test('a user only sees their own tasks', function () {
    Task::factory()->count(3)->for($this->alice)->create();
    Task::factory()->count(2)->for($this->bob)->create();

    $response = $this->getJson('/api/tasks', loginAs($this->alice))->assertOk();

    expect($response->json('total'))->toBe(3);
    expect(collect($response->json('data'))->pluck('user_id')->unique()->all())->toBe([$this->alice->id]);
});

test('an admin sees everyone\'s tasks with owner info', function () {
    Task::factory()->count(3)->for($this->alice)->create();
    Task::factory()->count(2)->for($this->bob)->create();

    $this->getJson('/api/tasks', loginAs($this->admin))
        ->assertOk()
        ->assertJsonPath('total', 5)
        ->assertJsonStructure(['data' => [['id', 'title', 'status', 'user' => ['id', 'name', 'email']]]]);
});

test('an admin can filter by user', function () {
    Task::factory()->count(3)->for($this->alice)->create();
    Task::factory()->count(2)->for($this->bob)->create();

    $this->getJson('/api/tasks?user_id='.$this->bob->id, loginAs($this->admin))
        ->assertJsonPath('total', 2);
});

test('a normal user cannot use the user filter to see other tasks', function () {
    Task::factory()->count(2)->for($this->bob)->create();

    $this->getJson('/api/tasks?user_id='.$this->bob->id, loginAs($this->alice))
        ->assertJsonPath('total', 0);
});

test('tasks can be filtered by status', function () {
    Task::factory()->count(2)->for($this->alice)->create(['status' => 'done']);
    Task::factory()->count(3)->for($this->alice)->create(['status' => 'todo']);

    $response = $this->getJson('/api/tasks?status=done', loginAs($this->alice));

    $response->assertJsonPath('total', 2);
    expect(collect($response->json('data'))->pluck('status')->unique()->all())->toBe(['done']);
});

test('tasks are paginated', function () {
    Task::factory()->count(12)->for($this->alice)->create();

    $this->getJson('/api/tasks?per_page=5&page=3', loginAs($this->alice))
        ->assertOk()
        ->assertJsonPath('total', 12)
        ->assertJsonPath('current_page', 3)
        ->assertJsonPath('last_page', 3)
        ->assertJsonCount(2, 'data');
});

test('bad list filters are rejected', function () {
    $headers = loginAs($this->alice);

    $this->getJson('/api/tasks?status=bogus', $headers)->assertStatus(422);
    $this->getJson('/api/tasks?per_page=1000', $headers)->assertStatus(422);
});

// ---------- Create ----------

test('a user can create a task with defaults', function () {
    $this->postJson('/api/tasks', ['title' => 'Buy milk'], loginAs($this->alice))
        ->assertCreated()
        ->assertJsonPath('title', 'Buy milk')
        ->assertJsonPath('status', 'todo')
        ->assertJsonPath('priority', 'medium')
        ->assertJsonPath('user_id', $this->alice->id);
});

test('creating a task validates input', function () {
    $this->postJson('/api/tasks', [
        'title' => '',
        'status' => 'later',
        'priority' => 'urgent',
        'due_date' => '31/12/2026',
    ], loginAs($this->alice))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['title', 'status', 'priority', 'due_date']);
});

test('a normal user cannot create a task for someone else', function () {
    $this->postJson('/api/tasks', ['title' => 'Sneaky', 'user_id' => $this->bob->id], loginAs($this->alice))
        ->assertCreated()
        ->assertJsonPath('user_id', $this->alice->id);
});

test('an admin can create a task for another user', function () {
    $this->postJson('/api/tasks', ['title' => 'For Alice', 'user_id' => $this->alice->id], loginAs($this->admin))
        ->assertCreated()
        ->assertJsonPath('user_id', $this->alice->id);
});

// ---------- View / update / delete ----------

test('a user can update their own task', function () {
    $task = Task::factory()->for($this->alice)->create(['status' => 'todo']);

    $this->putJson("/api/tasks/{$task->id}", ['status' => 'done'], loginAs($this->alice))
        ->assertOk()
        ->assertJsonPath('status', 'done');
});

test('a user cannot move their task to another user', function () {
    $task = Task::factory()->for($this->alice)->create();

    $this->putJson("/api/tasks/{$task->id}", ['user_id' => $this->bob->id], loginAs($this->alice))
        ->assertOk()
        ->assertJsonPath('user_id', $this->alice->id);
});

test('a user cannot touch someone else\'s task', function () {
    $task = Task::factory()->for($this->bob)->create();
    $headers = loginAs($this->alice);

    $this->getJson("/api/tasks/{$task->id}", $headers)->assertForbidden();
    $this->putJson("/api/tasks/{$task->id}", ['title' => 'Hacked'], $headers)->assertForbidden();
    $this->deleteJson("/api/tasks/{$task->id}", [], $headers)->assertForbidden();

    expect($task->fresh()->title)->not->toBe('Hacked');
});

test('an admin can update and delete any task', function () {
    $task = Task::factory()->for($this->bob)->create();
    $headers = loginAs($this->admin);

    $this->putJson("/api/tasks/{$task->id}", ['title' => 'Fixed by admin'], $headers)
        ->assertOk()
        ->assertJsonPath('title', 'Fixed by admin');

    $this->deleteJson("/api/tasks/{$task->id}", [], $headers)->assertNoContent();
    expect(Task::find($task->id))->toBeNull();
});

test('a user can delete their own task', function () {
    $task = Task::factory()->for($this->alice)->create();

    $this->deleteJson("/api/tasks/{$task->id}", [], loginAs($this->alice))->assertNoContent();
});

test('a missing task returns 404', function () {
    $this->getJson('/api/tasks/9999', loginAs($this->alice))->assertNotFound();
});
