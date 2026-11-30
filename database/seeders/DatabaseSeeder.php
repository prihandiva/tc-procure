<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed Users with simple usernames requested
        User::updateOrCreate(
            ['username' => 'superadmin'],
            [
                'email' => 'admin@tcprocure.test',
                'name' => 'Super Administrator',
                'role' => UserRole::SUPERADMIN,
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['username' => 'tc'],
            [
                'email' => 'bliskyway@gmail.com',
                'name' => 'Supervisor Training Center',
                'role' => UserRole::SPV,
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['username' => 'vendor'],
            [
                'email' => 'fitriaramadhaniprihandiva@gmail.com',
                'name' => 'Admin Yulia Catering',
                'role' => UserRole::VENDOR,
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $this->call(MasterDataSeeder::class);
    }
}
