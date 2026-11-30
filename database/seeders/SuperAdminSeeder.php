<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('suitflow.super_admin');

        if (empty($config['email']) || empty($config['password'])) {
            $this->command?->error('Set SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD in .env first.');

            return;
        }

        $email = Str::lower($config['email']);

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->info('Super admin already exists.');

            return;
        }

        $user = new User([
            'name' => $config['name'],
            'email' => $email,
            'password' => $config['password'],
        ]);
        $user->is_super_admin = true;
        $user->save();

        $this->command?->info("Super admin created: {$email}");
    }
}
