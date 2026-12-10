
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Livewire\Livewire;

function createLoanForAdminTest(
    User $user,
    Book $book,
    string $status = 'pending',
): Loan {
    return Loan::create([
        'user_id' => $user->id,
        'book_id' => $book->id,
        'quantity' => 2,
        'loan_date' => '2026-12-01',
        'due_date' => '2026-12-08',
        'status' => $status,
    ]);
}

function createBookForAdminLoanTest(string $title = 'Belajar Laravel'): Book
{
    $category = Category::firstOrCreate([
        'name' => 'Teknologi',
    ]);

    return Book::create([
        'category_id' => $category->id,
        'title' => $title,
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 5,
    ]);
}

test('admin can view loan list', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $borrower = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
    ]);

    $book = createBookForAdminLoanTest();

    createLoanForAdminTest($borrower, $book);

    $this->actingAs($admin);

    Livewire::test('admin.loans.index')
        ->assertSee('Budi Santoso')
        ->assertSee('budi@example.com')
        ->assertSee('Belajar Laravel');
});

test('admin can search loans by borrower name', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $borrower1 = User::factory()->create([
        'name' => 'Budi Santoso',
    ]);

    $borrower2 = User::factory()->create([
        'name' => 'Andi Wijaya',
    ]);

    $book = createBookForAdminLoanTest();

    createLoanForAdminTest($borrower1, $book);
    createLoanForAdminTest($borrower2, $book);

    $this->actingAs($admin);

    Livewire::test('admin.loans.index')
        ->set('search', 'Budi Santoso')
        ->assertSee('Budi Santoso')
        ->assertDontSee('Andi Wijaya');
});

test('admin can search loans by book title', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $borrower = User::factory()->create();

    $book1 = createBookForAdminLoanTest('Belajar Laravel');
    $book2 = createBookForAdminLoanTest('Belajar Python');

    createLoanForAdminTest($borrower, $book1);
    createLoanForAdminTest($borrower, $book2);

    $this->actingAs($admin);

    Livewire::test('admin.loans.index')
        ->set('search', 'Laravel')
        ->assertSee('Belajar Laravel')
        ->assertDontSee('Belajar Python');
});

test('admin can filter loans by status', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $pendingBorrower = User::factory()->create([
        'name' => 'Peminjam Pending',
    ]);

    $approvedBorrower = User::factory()->create([
        'name' => 'Peminjam Approved',
    ]);

    $book = createBookForAdminLoanTest();

    createLoanForAdminTest($pendingBorrower, $book, 'pending');
    createLoanForAdminTest($approvedBorrower, $book, 'approved');

    $this->actingAs($admin);

    Livewire::test('admin.loans.index')
        ->set('statusFilter', 'pending')
        ->assertSee('Peminjam Pending')
        ->assertDontSee('Peminjam Approved');
});
