<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('split.admin_email');

        User::query()
            ->where('email', 'admin@splitservices.com')
            ->where('email', '!=', $email)
            ->delete();

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Split Services Admin',
                'password' => Hash::make(config('split.admin_password')),
                'email_verified_at' => now(),
            ]
        );
    }
}
