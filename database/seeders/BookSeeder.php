<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BookSeeder extends Seeder
{
    public function run(): void
    {
        $programming = Category::where('name', 'Pemrograman')->firstOrFail();
        $novel = Category::where('name', 'Novel')->firstOrFail();

        $books = [
            [
                'title' => 'Kancil dan Buaya',
                'category_id' => $novel->id,
                'author' => 'Anonim',
                'publisher' => 'Pustaka Cerita',
                'publication_year' => 2020,
                'stock' => 10,
                'description' => 'Cerita rakyat tentang kecerdikan seekor kancil.',
            ],
            [
                'title' => 'Laravel untuk Pemula',
                'category_id' => $programming->id,
                'author' => 'Andi Pratama',
                'publisher' => 'Informatika',
                'publication_year' => 2024,
                'stock' => 10,
                'description' => 'Panduan dasar mempelajari framework Laravel.',
            ],
            [
                'title' => 'Laskar Pelangi',
                'category_id' => $novel->id,
                'author' => 'Andrea Hirata',
                'publisher' => 'Bentang Pustaka',
                'publication_year' => 2005,
                'stock' => 8,
                'description' => 'Novel tentang perjuangan dan pendidikan.',
            ],
        ];

        DB::transaction(function () use ($books) {
            foreach ($books as $data) {
                $stock = $data['stock'];
                unset($data['stock']);

                $book = Book::updateOrCreate(
                    ['title' => $data['title']],
                    [...$data, 'stock' => $stock]
                );

                $batch = BookBatch::firstOrCreate(
                    ['batch_code' => 'SEEDER-'.$book->id],
                    [
                        'book_id' => $book->id,
                        'procurement_date' => now()->toDateString(),
                        'quantity' => $stock,
                        'notes' => 'Stok awal dari BookSeeder.',
                    ]
                );

                $existingItems = $batch->items()->count();
                $missingItems = max(0, $stock - $existingItems);

                for ($i = 1; $i <= $missingItems; $i++) {
                    BookItem::create([
                        'book_id' => $book->id,
                        'book_batch_id' => $batch->id,
                        'barcode' => 'SEEDER-'.$book->id.'-'.$i,
                        'condition' => BookItem::CONDITION_GOOD,
                        'status' => BookItem::STATUS_AVAILABLE,
                    ]);
                }
            }
        });
    }
}
