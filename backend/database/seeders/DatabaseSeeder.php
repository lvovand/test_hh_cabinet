<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => 'manager@example.com'], [
            'name' => 'Анна Соколова',
            'password' => env('DEMO_MANAGER_PASSWORD', 'demo-manager'),
        ]);

        $this->call(DemoSeeder::class);
    }
}
