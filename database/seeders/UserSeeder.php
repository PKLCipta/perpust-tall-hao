<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@perpustakaan.test'],
            [
                'name' => 'Administrator',
                'password' => config('app.admin_password') ?: 'password',
                'role' => User::ROLE_ADMIN,
            ]
        );

        User::updateOrCreate(
            ['email' => 'petugas@perpustakaan.test'],
            [
                'name' => 'Petugas Perpustakaan',
                'password' => config('app.petugas_password') ?: 'password',
                'role' => User::ROLE_PETUGAS,
            ]
        );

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
