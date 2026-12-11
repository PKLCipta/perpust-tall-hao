<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $adminPassword = config('app.admin_password');
        $petugasPassword = config('app.petugas_password');

        if ($adminPassword) {
            User::updateOrCreate(
                ['email' => 'admin@perpustakaan.test'],
                [
                    'name' => 'Administrator',
                    'password' => $adminPassword,
                    'role' => User::ROLE_ADMIN,
                ]
            );
        }

        if ($petugasPassword) {
            User::updateOrCreate(
                ['email' => 'petugas@perpustakaan.test'],
                [
                    'name' => 'Petugas Perpustakaan',
                    'password' => $petugasPassword,
                    'role' => User::ROLE_PETUGAS,
                ]
            );
        }

        User::updateOrCreate(
            ['email' => 'peminjam@perpustakaan.test'],
            [
                'name' => 'Peminjam',
                'password' => 'password',
                'role' => User::ROLE_PEMINJAM,
            ]
        );
    }
}
