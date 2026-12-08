<?php

use App\Models\Task;
use App\Models\User;

test('admin user is admin and normal user is not', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    expect($admin->isAdmin())->toBeTrue();
    expect($user->isAdmin())->toBeFalse();
    expect($user->role->name)->toBe('user');
});

test('deleting a user also deletes their tasks', function () {
    $user = User::factory()->create();
    Task::factory()->count(3)->for($user)->create();

    $user->delete();

    expect(Task::count())->toBe(0);
});

test('seeder creates demo users and tasks', function () {
    $this->seed();

    expect(User::where('email', 'admin@example.com')->first()->isAdmin())->toBeTrue();
    expect(Task::count())->toBe(30);
});
