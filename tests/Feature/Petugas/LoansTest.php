
<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\User;
use Livewire\Livewire;

function createBookForPetugasLoanTest(int $stock = 10): Book
{
    $category = Category::create([
        'name' => 'Kategori Petugas',
    ]);

    $book = Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => $stock,
    ]);

    if ($stock > 0) {
        $batch = BookBatch::create([
            'book_id' => $book->id,
            'batch_code' => 'TEST-' . $book->id,
            'quantity' => $stock,
            'notes' => 'Data pengujian.',
        ]);

        for ($i = 1; $i <= $stock; $i++) {
            BookItem::create([
                'book_id' => $book->id,
                'book_batch_id' => $batch->id,
                'barcode' => 'TEST-' . $book->id . '-' . $i,
                'condition' => BookItem::CONDITION_GOOD,
                'status' => BookItem::STATUS_AVAILABLE,
            ]);
        }
    }

    return $book;
}

function createLoanForPetugasTest(
    User $borrower,
    Book $book,
    string $status = 'pending',
    int $quantity = 2,
    ?string $dueDate = '2026-12-08',
): Loan {
    $loan = Loan::create([
        'user_id' => $borrower->id,
        'book_id' => $book->id,
        'quantity' => $quantity,
        'loan_date' => '2026-12-01',
        'due_date' => $dueDate,
        'status' => $status,
    ]);

    if (in_array($status, ['approved', 'return_requested'], true)) {
        $bookItems = BookItem::query()
            ->where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->orderBy('id')
            ->limit($quantity)
            ->get();

        foreach ($bookItems as $bookItem) {
            $bookItem->update([
                'status' => BookItem::STATUS_BORROWED,
            ]);

            LoanItem::create([
                'loan_id' => $loan->id,
                'book_item_id' => $bookItem->id,
            ]);
        }
    }

    return $loan;
}

test('petugas can view loan list', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
    ]);

    $book = createBookForPetugasLoanTest();

    createLoanForPetugasTest($borrower, $book);

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->assertSee('Budi Santoso')
        ->assertSee('budi@example.com')
        ->assertSee('Belajar Laravel');
});

test('petugas can search loans by borrower name', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower1 = User::factory()->create([
        'name' => 'Budi Santoso',
    ]);

    $borrower2 = User::factory()->create([
        'name' => 'Andi Wijaya',
    ]);

    $book = createBookForPetugasLoanTest();

    createLoanForPetugasTest($borrower1, $book);
    createLoanForPetugasTest($borrower2, $book);

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->set('search', 'Budi Santoso')
        ->assertSee('Budi Santoso')
        ->assertDontSee('Andi Wijaya');
});

test('petugas can filter loans by status', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower1 = User::factory()->create([
        'name' => 'Peminjam Pending',
    ]);

    $borrower2 = User::factory()->create([
        'name' => 'Peminjam Approved',
    ]);

    $book = createBookForPetugasLoanTest();

    createLoanForPetugasTest($borrower1, $book, 'pending');
    createLoanForPetugasTest($borrower2, $book, 'approved');

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->set('statusFilter', 'pending')
        ->assertSee('Peminjam Pending')
        ->assertDontSee('Peminjam Approved');
});

test('petugas can approve pending loan and allocate book items', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower = User::factory()->create();

    $book = createBookForPetugasLoanTest(10);

    $loan = createLoanForPetugasTest(
        $borrower,
        $book,
        'pending',
        2,
    );

    $this->travelTo(now()->parse('2026-12-09'));

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->call('approve', $loan->id)
        ->assertHasNoErrors();

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'approved',
        'loan_date' => '2026-12-09 00:00:00',
        'due_date' => '2026-12-23 00:00:00',
    ]);

    $this->assertSame(
        2,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_BORROWED)
            ->count()
    );

    $this->assertSame(
        8,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->count()
    );

    $this->assertSame(
        2,
        LoanItem::where('loan_id', $loan->id)->count()
    );
});

test('petugas cannot approve loan when book items are insufficient', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower = User::factory()->create();

    $book = createBookForPetugasLoanTest(1);

    $loan = createLoanForPetugasTest(
        $borrower,
        $book,
        'pending',
        2,
    );

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->call('approve', $loan->id)
        ->assertHasErrors('approval');

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'pending',
    ]);

    $this->assertSame(
        1,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->count()
    );

    $this->assertSame(
        0,
        LoanItem::where('loan_id', $loan->id)->count()
    );
});

test('petugas can reject pending loan', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower = User::factory()->create();

    $book = createBookForPetugasLoanTest();

    $loan = createLoanForPetugasTest(
        $borrower,
        $book,
        'pending',
    );

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->call('reject', $loan->id)
        ->assertHasNoErrors();

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'rejected',
    ]);

    $this->assertSame(
        10,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->count()
    );
});

test('petugas can confirm book return and calculate fine', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower = User::factory()->create();

    $book = createBookForPetugasLoanTest(8);

    $loan = createLoanForPetugasTest(
        $borrower,
        $book,
        'return_requested',
        2,
        '2026-12-07',
    );

    $this->travelTo(now()->parse('2026-12-09'));

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->call('returnBook', $loan->id)
        ->assertHasNoErrors();

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'returned',
        'return_date' => '2026-12-09 00:00:00',
        'fine_amount' => 4000,
    ]);

    $this->assertSame(
        8,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->count()
    );

    $this->assertSame(
        0,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_BORROWED)
            ->count()
    );

    $this->assertSame(
        2,
        LoanItem::where('loan_id', $loan->id)
            ->whereNotNull('returned_at')
            ->count()
    );
});

test('petugas cannot confirm return when loan is not return requested', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $borrower = User::factory()->create();

    $book = createBookForPetugasLoanTest(8);

    $loan = createLoanForPetugasTest(
        $borrower,
        $book,
        'approved',
        2,
    );

    $this->actingAs($petugas);

    Livewire::test('petugas.loans.index')
        ->call('returnBook', $loan->id)
        ->assertHasErrors('return');

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'approved',
    ]);

    $this->assertSame(
        2,
        BookItem::where('book_id', $book->id)
            ->where('status', BookItem::STATUS_BORROWED)
            ->count()
    );

    $this->assertSame(
        0,
        LoanItem::where('loan_id', $loan->id)
            ->whereNotNull('returned_at')
            ->count()
    );
});

test('admin cannot access petugas loan page', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin)
        ->get(route('petugas.loans.index'))
        ->assertForbidden();
});
