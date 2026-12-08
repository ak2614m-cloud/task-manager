<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $userRole = Role::firstOrCreate(['name' => 'user']);

        // Demo accounts, all with the password "password"
        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'role_id' => $adminRole->id,
        ]);

        $alice = User::factory()->create([
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'role_id' => $userRole->id,
        ]);

        $bob = User::factory()->create([
            'name' => 'Bob',
            'email' => 'bob@example.com',
            'role_id' => $userRole->id,
        ]);

        // Some random tasks for each user
        foreach ([$admin, $alice, $bob] as $user) {
            Task::factory()->count(10)->for($user)->create();
        }
    }
}
