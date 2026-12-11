<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Seeder;

class BookSeeder extends Seeder
{
    public function run(): void
    {
        $programming = Category::where('name', 'Pemrograman')->firstOrFail();
        $novel = Category::where('name', 'Novel')->firstOrFail();

        Book::updateOrCreate(
            ['title' => 'Kancil dan Buaya'],
            [
                'category_id' => $novel->id,
                'author' => 'Anonim',
                'publisher' => 'Pustaka Cerita',
                'publication_year' => 2020,
                'stock' => 10,
                'description' => 'Cerita rakyat tentang kecerdikan seekor kancil.',
            ]
        );

        Book::updateOrCreate(
            ['title' => 'Laravel untuk Pemula'],
            [
                'category_id' => $programming->id,
                'author' => 'Andi Pratama',
                'publisher' => 'Informatika',
                'publication_year' => 2024,
                'stock' => 10,
                'description' => 'Panduan dasar mempelajari framework Laravel.',
            ]
        );

        Book::updateOrCreate(
            ['title' => 'Laskar Pelangi'],
            [
                'category_id' => $novel->id,
                'author' => 'Andrea Hirata',
                'publisher' => 'Bentang Pustaka',
                'publication_year' => 2005,
                'stock' => 8,
                'description' => 'Novel tentang perjuangan dan pendidikan.',
            ]
        );
    }
}
