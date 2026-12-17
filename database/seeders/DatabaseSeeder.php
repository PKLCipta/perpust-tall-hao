<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            CategorySeeder::class,
            BookSeeder::class,
        ]);

        // Membuat 10 pengguna dummy.
        User::factory()->count(10)->create();

        // Membuat 10 buku dummy beserta batch dan item melalui BookFactory.
        Book::factory()->count(10)->create();

        $this->call([
            LoanSeeder::class,
        ]);
    }
}
