<?php

use App\Models\Task;
use App\Models\User;

test('stats are admin only', function () {
    $user = User::factory()->create();

    $this->withToken(auth('api')->login($user))
        ->getJson('/api/admin/stats')
        ->assertForbidden();
});

test('stats count tasks per user and status', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin']);
    $alice = User::factory()->create(['name' => 'Alice']);

    Task::factory()->count(2)->for($alice)->create(['status' => 'todo']);
    Task::factory()->for($alice)->create(['status' => 'done']);

    $response = $this->withToken(auth('api')->login($admin))
        ->getJson('/api/admin/stats')
        ->assertOk();

    $aliceRow = collect($response->json())->firstWhere('user_id', $alice->id);

    // Counts should be real numbers in the JSON, not strings
    expect($aliceRow['total'])->toBe(3);
    expect($aliceRow['todo'])->toBe(2);
    expect((int) $aliceRow['in_progress'])->toBe(0);
    expect((int) $aliceRow['done'])->toBe(1);

    // Users with no tasks still show up with zeros
    $adminRow = collect($response->json())->firstWhere('user_id', $admin->id);
    expect((int) $adminRow['total'])->toBe(0);
});
