<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AcServiceSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedUser('ADMIN', 'System Admin', '03001234567', 'admin@acservice.com', 'Admin@123');
        $this->seedUser('TECHNICIAN', 'Ali Technician', '03007654321', 'ali.tech@acservice.com', 'Tech@123');

        foreach (['job_number', 'request_number'] as $counter) {
            $exists = DB::table('counters')->where('name', $counter)->exists();
            if (! $exists) {
                DB::table('counters')->insert([
                    'name' => $counter,
                    'value' => 0,
                ]);
            }
        }
    }

    private function seedUser(string $role, string $name, string $phone, string $email, string $password): void
    {
        $email = strtolower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        User::query()->create([
            'role' => $role,
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'password' => Hash::make($password),
            'is_active' => true,
        ]);
    }
}
