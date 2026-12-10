
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Livewire\Livewire;

function createBookForPetugasLoanTest(int $stock = 10): Book
{
    $category = Category::create([
        'name' => 'Kategori Petugas',
    ]);

    return Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => $stock,
    ]);
}

function createLoanForPetugasTest(
    User $borrower,
    Book $book,
    string $status = 'pending',
    int $quantity = 2,
    ?string $dueDate = '2026-12-08',
): Loan {
    return Loan::create([
        'user_id' => $borrower->id,
        'book_id' => $book->id,
        'quantity' => $quantity,
        'loan_date' => '2026-12-01',
        'due_date' => $dueDate,
        'status' => $status,
    ]);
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

test('petugas can approve pending loan and book stock is reduced', function () {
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

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'stock' => 8,
    ]);
});

test('petugas cannot approve loan when book stock is insufficient', function () {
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

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'stock' => 1,
    ]);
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

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'stock' => 10,
    ]);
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

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'stock' => 10,
    ]);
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

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'stock' => 8,
    ]);
});

test('admin cannot access petugas loan page', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin)
        ->get(route('petugas.loans.index'))
        ->assertForbidden();
});
