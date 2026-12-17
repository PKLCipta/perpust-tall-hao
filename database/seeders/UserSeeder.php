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
                'username' => 'admin',
                'password' => 'password',
                'role' => User::ROLE_ADMIN,
            ]
        );

        User::updateOrCreate(
            ['email' => 'petugas@perpustakaan.test'],
            [
                'name' => 'Petugas Perpustakaan',
                'username' => 'petugas',
                'password' => 'password',
                'role' => User::ROLE_PETUGAS,
            ]
        );

        User::updateOrCreate(
            ['email' => 'peminjam@perpustakaan.test'],
            [
                'name' => 'Peminjam',
                'username' => 'peminjam',
                'password' => 'password',
                'role' => User::ROLE_PEMINJAM,
            ]
        );
    }
}
