<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        Category::updateOrCreate(
            ['name' => 'Pemrograman'],
            ['description' => 'Buku tentang pemrograman dan pengembangan perangkat lunak.']
        );

        Category::updateOrCreate(
            ['name' => 'Novel'],
            ['description' => 'Buku cerita fiksi dan karya sastra.']
        );
    }
}
