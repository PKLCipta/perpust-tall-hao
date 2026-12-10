
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Livewire\Livewire;

function createPeminjamForLoanTest(): User
{
    return User::factory()->create([
        'role' => User::ROLE_PEMINJAM,
    ]);
}

function createBookForPeminjamLoanTest(
    string $title = 'Buku Riwayat Laravel',
): Book {
    $category = Category::create([
        'name' => 'Kategori '.uniqid(),
    ]);

    return Book::create([
        'category_id' => $category->id,
        'title' => $title,
        'author' => 'John Doe',
        'publisher' => 'ABC Publisher',
        'publication_year' => 2025,
        'stock' => 10,
    ]);
}

function createLoanForPeminjamTest(
    User $user,
    Book $book,
    string $status = 'pending',
): Loan {
    return Loan::create([
        'user_id' => $user->id,
        'book_id' => $book->id,
        'quantity' => 2,
        'loan_date' => '2026-12-01',
        'due_date' => '2026-12-15',
        'return_date' => $status === 'returned' ? '2026-12-10' : null,
        'status' => $status,
        'fine_amount' => 0,
    ]);
}

function peminjamLoanComponent(User $user)
{
    test()->actingAs($user);

    return Livewire::test('peminjam.loans.index');
}

test('peminjam dapat melihat riwayat peminjamannya', function () {
    $user = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    createLoanForPeminjamTest($user, $book);

    peminjamLoanComponent($user)
        ->assertSee($book->title);
});

test('peminjam hanya dapat melihat riwayat miliknya sendiri', function () {
    $user = createPeminjamForLoanTest();
    $otherUser = createPeminjamForLoanTest();

    $ownBook = createBookForPeminjamLoanTest('Buku Milik Saya');
    $otherBook = createBookForPeminjamLoanTest('Buku Milik Orang Lain');

    createLoanForPeminjamTest($user, $ownBook);
    createLoanForPeminjamTest($otherUser, $otherBook);

    peminjamLoanComponent($user)
        ->assertSee($ownBook->title)
        ->assertDontSee($otherBook->title);
});

test('peminjam dapat mencari riwayat berdasarkan judul buku', function () {
    $user = createPeminjamForLoanTest();

    $book = createBookForPeminjamLoanTest('Buku Laravel');
    $otherBook = createBookForPeminjamLoanTest('Buku Database');

    createLoanForPeminjamTest($user, $book);
    createLoanForPeminjamTest($user, $otherBook);

    peminjamLoanComponent($user)
        ->set('search', 'Laravel')
        ->assertSee($book->title)
        ->assertDontSee($otherBook->title);
});

test('peminjam dapat memfilter riwayat berdasarkan status', function () {
    $user = createPeminjamForLoanTest();

    $pendingBook = createBookForPeminjamLoanTest('Buku Pending');
    $approvedBook = createBookForPeminjamLoanTest('Buku Approved');

    createLoanForPeminjamTest($user, $pendingBook, 'pending');
    createLoanForPeminjamTest($user, $approvedBook, 'approved');

    peminjamLoanComponent($user)
        ->set('statusFilter', 'approved')
        ->assertSee($approvedBook->title)
        ->assertDontSee($pendingBook->title);
});

test('riwayat menampilkan maksimal sepuluh transaksi per halaman', function () {
    $user = createPeminjamForLoanTest();

    foreach (range(1, 11) as $number) {
        $book = createBookForPeminjamLoanTest(
            sprintf('Buku Riwayat %02d', $number),
        );

        createLoanForPeminjamTest($user, $book);
    }

    peminjamLoanComponent($user)
        ->assertSee('Buku Riwayat 01')
        ->assertDontSee('Buku Riwayat 11');
});

test('peminjam dapat membatalkan pengajuan berstatus pending', function () {
    $user = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    $loan = createLoanForPeminjamTest($user, $book);

    peminjamLoanComponent($user)
        ->call('cancelLoan', $loan->id)
        ->assertHasNoErrors();

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'cancelled',
    ]);

    $this->assertDatabaseHas('activity_log', [
        'subject_type' => Loan::class,
        'subject_id' => $loan->id,
        'event' => 'cancelled',
    ]);
});

test('peminjam tidak dapat membatalkan peminjaman selain pending', function () {
    $user = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    $loan = createLoanForPeminjamTest($user, $book, 'approved');

    peminjamLoanComponent($user)
        ->call('cancelLoan', $loan->id)
        ->assertHasErrors('loan');

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'approved',
    ]);
});

test('peminjam dapat mengajukan pengembalian buku berstatus approved', function () {
    $user = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    $loan = createLoanForPeminjamTest($user, $book, 'approved');

    peminjamLoanComponent($user)
        ->call('requestReturn', $loan->id)
        ->assertHasNoErrors();

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'return_requested',
    ]);

    $this->assertDatabaseHas('activity_log', [
        'subject_type' => Loan::class,
        'subject_id' => $loan->id,
        'event' => 'return_requested',
    ]);
});

test('peminjam tidak dapat mengajukan pengembalian selain approved', function () {
    $user = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    $loan = createLoanForPeminjamTest($user, $book, 'pending');

    peminjamLoanComponent($user)
        ->call('requestReturn', $loan->id)
        ->assertHasErrors('loan');

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'status' => 'pending',
    ]);
});

test('peminjam tidak dapat membatalkan transaksi milik pengguna lain', function () {
    $user = createPeminjamForLoanTest();
    $otherUser = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    $loan = createLoanForPeminjamTest($otherUser, $book);

    peminjamLoanComponent($user)
        ->call('cancelLoan', $loan->id);

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'user_id' => $otherUser->id,
        'status' => 'pending',
    ]);

    $this->assertDatabaseMissing('activity_log', [
        'subject_type' => Loan::class,
        'subject_id' => $loan->id,
        'event' => 'cancelled',
    ]);
});

test('peminjam tidak dapat mengajukan pengembalian transaksi milik pengguna lain', function () {
    $user = createPeminjamForLoanTest();
    $otherUser = createPeminjamForLoanTest();
    $book = createBookForPeminjamLoanTest();

    $loan = createLoanForPeminjamTest($otherUser, $book, 'approved');

    peminjamLoanComponent($user)
        ->call('requestReturn', $loan->id);

    $this->assertDatabaseHas('loans', [
        'id' => $loan->id,
        'user_id' => $otherUser->id,
        'status' => 'approved',
    ]);

    $this->assertDatabaseMissing('activity_log', [
        'subject_type' => Loan::class,
        'subject_id' => $loan->id,
        'event' => 'return_requested',
    ]);
});
