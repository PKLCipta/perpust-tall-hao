<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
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
            'stock' => fake()->numberBetween(5, 20),
            'description' => fake()->paragraph(),
        ];
    }

    public function unavailable(): static
    {
        return $this->state(fn () => [
            'stock' => 0,
        ]);
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Book $book) {
            $batch = BookBatch::create([
                'book_id' => $book->id,
                'batch_code' => 'FACTORY-'.$book->id,
                'procurement_date' => now()->toDateString(),
                'quantity' => $book->stock,
                'notes' => 'Data factory pengujian.',
            ]);

            for ($i = 1; $i <= $book->stock; $i++) {
                BookItem::create([
                    'book_id' => $book->id,
                    'book_batch_id' => $batch->id,
                    'barcode' => 'FACTORY-'.$book->id.'-'.$i,
                    'condition' => BookItem::CONDITION_GOOD,
                    'status' => BookItem::STATUS_AVAILABLE,
                ]);
            }
        });
    }
}
