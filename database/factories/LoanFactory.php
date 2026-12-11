<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->peminjam(),
            'book_id' => Book::factory(),
            'quantity' => 1,
            'loan_date' => today(),
            'due_date' => null,
            'return_date' => null,
            'fine_amount' => 0,
            'status' => 'pending',
            'notes' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => 'pending',
            'loan_date' => today(),
            'due_date' => null,
            'return_date' => null,
            'fine_amount' => 0,
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => 'approved',
            'loan_date' => today(),
            'due_date' => today()->addDays(14),
            'return_date' => null,
            'fine_amount' => 0,
        ]);
    }

    public function returnRequested(): static
    {
        return $this->state(fn () => [
            'status' => 'return_requested',
            'loan_date' => today()->subDays(2),
            'due_date' => today()->addDays(12),
            'return_date' => null,
            'fine_amount' => 0,
        ]);
    }

    public function returned(): static
    {
        return $this->state(fn () => [
            'status' => 'returned',
            'loan_date' => today()->subDays(20),
            'due_date' => today()->subDays(6),
            'return_date' => today()->subDays(5),
            'fine_amount' => 2000,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => 'rejected',
            'loan_date' => today()->subDay(),
            'due_date' => null,
            'return_date' => null,
            'fine_amount' => 0,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => 'cancelled',
            'loan_date' => today(),
            'due_date' => null,
            'return_date' => null,
            'fine_amount' => 0,
        ]);
    }
}
