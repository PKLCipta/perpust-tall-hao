<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->string('batch_code')->unique();
            $table->date('procurement_date')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('supplier')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('book_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->foreignId('book_batch_id')->constrained('book_batches')->restrictOnDelete();
            $table->string('barcode')->unique();
            $table->string('condition')->default('good');
            $table->string('status')->default('available');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['book_id', 'status']);
        });

        Schema::create('loan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->restrictOnDelete();
            $table->foreignId('book_item_id')->constrained('book_items')->restrictOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();

            $table->unique(['loan_id', 'book_item_id']);
            $table->index('book_item_id');
        });

        DB::transaction(function () {
            $books = DB::table('books')->orderBy('id')->get();

            foreach ($books as $book) {
                $activeLoans = DB::table('loans')
                    ->where('book_id', $book->id)
                    ->whereIn('status', ['approved', 'return_requested'])
                    ->orderBy('id')
                    ->get();

                $borrowedQuantity = $activeLoans->sum('quantity');
                $totalQuantity = $book->stock + $borrowedQuantity;

                if ($totalQuantity === 0) {
                    continue;
                }

                $timestamp = now();

                $batchId = DB::table('book_batches')->insertGetId([
                    'book_id' => $book->id,
                    'batch_code' => 'MIG-BOOK-'.str_pad($book->id, 6, '0', STR_PAD_LEFT),
                    'procurement_date' => null,
                    'quantity' => $totalQuantity,
                    'notes' => 'Migrasi stok dari sistem lama.',
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $sequence = 1;

                foreach ($activeLoans as $loan) {
                    for ($i = 0; $i < $loan->quantity; $i++) {
                        $itemId = DB::table('book_items')->insertGetId([
                            'book_id' => $book->id,
                            'book_batch_id' => $batchId,
                            'barcode' => 'MIG-'.$book->id.'-'.str_pad((string) $sequence++, 5, '0', STR_PAD_LEFT),
                            'condition' => 'good',
                            'status' => 'borrowed',
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ]);

                        DB::table('loan_items')->insert([
                            'loan_id' => $loan->id,
                            'book_item_id' => $itemId,
                            'returned_at' => null,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ]);
                    }
                }

                for ($i = 0; $i < $book->stock; $i++) {
                    DB::table('book_items')->insert([
                        'book_id' => $book->id,
                        'book_batch_id' => $batchId,
                        'barcode' => 'MIG-'.$book->id.'-'.str_pad((string) $sequence++, 5, '0', STR_PAD_LEFT),
                        'condition' => 'good',
                        'status' => 'available',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_items');
        Schema::dropIfExists('book_items');
        Schema::dropIfExists('book_batches');
    }
};
