<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoanSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $borrower = User::where('role', User::ROLE_PEMINJAM)
                ->firstOrFail();

            $books = [
                'Kancil dan Buaya' => Book::where('title', 'Kancil dan Buaya')->firstOrFail(),
                'Laravel untuk Pemula' => Book::where('title', 'Laravel untuk Pemula')->firstOrFail(),
                'Laskar Pelangi' => Book::where('title', 'Laskar Pelangi')->firstOrFail(),
            ];

            $today = now()->startOfDay();

            $samples = [
                [
                    'key' => 'pending',
                    'book' => $books['Kancil dan Buaya'],
                    'quantity' => 1,
                    'loan_date' => $today->toDateString(),
                    'due_date' => null,
                    'return_date' => null,
                    'status' => 'pending',
                ],
                [
                    'key' => 'approved',
                    'book' => $books['Laravel untuk Pemula'],
                    'quantity' => 1,
                    'loan_date' => $today->copy()->subDays(2)->toDateString(),
                    'due_date' => $today->copy()->addDays(12)->toDateString(),
                    'return_date' => null,
                    'status' => 'approved',
                ],
                [
                    'key' => 'returned',
                    'book' => $books['Laskar Pelangi'],
                    'quantity' => 1,
                    'loan_date' => $today->copy()->subDays(20)->toDateString(),
                    'due_date' => $today->copy()->subDays(6)->toDateString(),
                    'return_date' => $today->copy()->subDays(5)->toDateString(),
                    'status' => 'returned',
                ],
                [
                    'key' => 'rejected',
                    'book' => $books['Kancil dan Buaya'],
                    'quantity' => 1,
                    'loan_date' => $today->copy()->subDays(1)->toDateString(),
                    'due_date' => null,
                    'return_date' => null,
                    'status' => 'rejected',
                ],
            ];

            foreach ($samples as $sample) {
                $book = Book::whereKey($sample['book']->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $loan = Loan::firstOrCreate(
                    ['notes' => '[SEED] Contoh peminjaman '.$sample['key']],
                    [
                        'user_id' => $borrower->id,
                        'book_id' => $book->id,
                        'quantity' => $sample['quantity'],
                        'loan_date' => $sample['loan_date'],
                        'due_date' => $sample['due_date'],
                        'return_date' => $sample['return_date'],
                        'fine_amount' => 0,
                        'status' => $sample['status'],
                    ]
                );

                if (! $loan->wasRecentlyCreated && $loan->loanItems()->exists()) {
                    continue;
                }

                if (! in_array($sample['status'], ['approved', 'returned'], true)) {
                    continue;
                }

                $bookItems = BookItem::query()
                    ->where('book_id', $book->id)
                    ->where('status', BookItem::STATUS_AVAILABLE)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->limit($sample['quantity'])
                    ->get();

                if ($bookItems->count() !== $sample['quantity']) {
                    throw new RuntimeException(
                        'Stok buku tidak mencukupi untuk data peminjaman: '.$book->title
                    );
                }

                foreach ($bookItems as $bookItem) {
                    if ($sample['status'] === 'approved') {
                        $bookItem->update([
                            'status' => BookItem::STATUS_BORROWED,
                        ]);
                    }

                    LoanItem::create([
                        'loan_id' => $loan->id,
                        'book_item_id' => $bookItem->id,
                        'returned_at' => $sample['status'] === 'returned'
                            ? now()
                            : null,
                    ]);
                }
            }
        });
    }
}
