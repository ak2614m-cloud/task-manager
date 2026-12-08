<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Adds a lot of data so EXPLAIN shows realistic plans (see docs/queries.md).
// Run with: php artisan db:seed --class=BulkTaskSeeder
class BulkTaskSeeder extends Seeder
{
    public function run(): void
    {
        $userRole = Role::firstOrCreate(['name' => 'user']);

        $users = User::factory()->count(50)->create(['role_id' => $userRole->id]);
        $userIds = $users->pluck('id')->all();

        // Insert 20,000 tasks in batches of 1,000 (much faster than one by one)
        for ($batch = 0; $batch < 20; $batch++) {
            $rows = [];

            for ($i = 0; $i < 1000; $i++) {
                $created = now()->subMinutes(rand(0, 60 * 24 * 365));

                $rows[] = [
                    'user_id' => $userIds[array_rand($userIds)],
                    'title' => 'Task '.($batch * 1000 + $i),
                    'description' => null,
                    'status' => Task::STATUSES[array_rand(Task::STATUSES)],
                    'priority' => Task::PRIORITIES[array_rand(Task::PRIORITIES)],
                    'due_date' => null,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
            }

            DB::table('tasks')->insert($rows);
        }
    }
}
