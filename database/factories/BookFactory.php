<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory
{
    public function definition(): array
    {
        $categoryId = Category::query()
            ->inRandomOrder()
            ->value('id');

        if (! $categoryId) {
            $categoryId = Category::create([
                'name' => 'Kategori '.fake()->unique()->word(),
                'description' => 'Kategori buku untuk data pengujian.',
            ])->id;
        }

        return [
            'category_id' => $categoryId,
            'title' => fake()->sentence(3),
            'author' => fake()->name(),
            'publisher' => fake()->company(),
            'publication_year' => fake()->numberBetween(2000, 2026),
            'stock' => fake()->numberBetween(0, 100),
            'description' => fake()->paragraph(),
        ];
    }
}
