
<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Livewire\Livewire;

function createPeminjamForBookTest(): User
{
    return User::factory()->create([
        'role' => User::ROLE_PEMINJAM,
    ]);
}

function createBookForPeminjamTest(
    string $title = 'Buku Laravel',
    string $author = 'John Doe',
    string $publisher = 'ABC Publisher',
    int $stock = 10,
    ?Category $category = null,
): Book {
    $category ??= Category::create([
        'name' => 'Kategori '.uniqid(),
    ]);

    $book = Book::create([
        'category_id' => $category->id,
        'title' => $title,
        'author' => $author,
        'publisher' => $publisher,
        'publication_year' => 2025,
        'stock' => $stock,
    ]);

    if ($stock > 0) {
        $batch = BookBatch::create([
            'book_id' => $book->id,
            'batch_code' => 'TEST-'.$book->id,
            'quantity' => $stock,
            'procurement_date' => now()->toDateString(),
            'notes' => 'Data pengujian',
        ]);

        for ($i = 1; $i <= $stock; $i++) {
            BookItem::create([
                'book_id' => $book->id,
                'book_batch_id' => $batch->id,
                'barcode' => "TEST-{$book->id}-{$i}",
                'condition' => BookItem::CONDITION_GOOD,
                'status' => BookItem::STATUS_AVAILABLE,
            ]);
        }
    }

    return $book;
}

function peminjamBookComponent(User $user)
{
    test()->actingAs($user);

    return Livewire::test('peminjam.books.index');
}

test('peminjam dapat melihat katalog buku', function () {
    $user = createPeminjamForBookTest();
    $book = createBookForPeminjamTest();

    peminjamBookComponent($user)
        ->assertSee($book->title)
        ->assertSee($book->author);
});

test('peminjam dapat mencari buku berdasarkan judul', function () {
    $user = createPeminjamForBookTest();

    $book = createBookForPeminjamTest(title: 'Belajar Laravel');
    createBookForPeminjamTest(title: 'Belajar PHP');

    peminjamBookComponent($user)
        ->set('search', 'Laravel')
        ->assertSee($book->title)
        ->assertDontSee('Belajar PHP');
});

test('peminjam dapat mencari buku berdasarkan penulis', function () {
    $user = createPeminjamForBookTest();

    $book = createBookForPeminjamTest(
        title: 'Buku Pemrograman',
        author: 'John Programmer',
    );

    createBookForPeminjamTest(
        title: 'Buku Database',
        author: 'Jane Doe',
    );

    peminjamBookComponent($user)
        ->set('search', 'John Programmer')
        ->assertSee($book->title)
        ->assertDontSee('Buku Database');
});

test('peminjam dapat mencari buku berdasarkan penerbit', function () {
    $user = createPeminjamForBookTest();

    $book = createBookForPeminjamTest(
        title: 'Buku Laravel',
        publisher: 'Penerbit Teknologi',
    );

    createBookForPeminjamTest(
        title: 'Buku Database',
        publisher: 'Penerbit Pendidikan',
    );

    peminjamBookComponent($user)
        ->set('search', 'Penerbit Teknologi')
        ->assertSee($book->title)
        ->assertDontSee('Buku Database');
});

test('peminjam dapat memfilter buku berdasarkan kategori', function () {
    $user = createPeminjamForBookTest();

    $category = Category::create([
        'name' => 'Pemrograman',
    ]);

    $book = createBookForPeminjamTest(
        title: 'Buku Laravel',
        category: $category,
    );

    createBookForPeminjamTest(
        title: 'Buku Akuntansi',
    );

    peminjamBookComponent($user)
        ->set('categoryFilter', (string) $category->id)
        ->assertSee($book->title)
        ->assertDontSee('Buku Akuntansi');
});

test('katalog menampilkan maksimal dua belas buku per halaman', function () {
    $user = createPeminjamForBookTest();

    foreach (range(1, 13) as $number) {
        createBookForPeminjamTest(
            title: sprintf('Buku %02d', $number),
        );
    }

    peminjamBookComponent($user)
        ->assertSee('Buku 01')
        ->assertSee('Buku 12')
        ->assertDontSee('Buku 13');
});

test('peminjam dapat membuka modal pengajuan peminjaman', function () {
    $user = createPeminjamForBookTest();
    $book = createBookForPeminjamTest();

    peminjamBookComponent($user)
        ->call('openBorrowModal', $book->id)
        ->assertSet('showBorrowModal', true)
        ->assertSet('selectedBookId', $book->id)
        ->assertSet('quantity', 1);
});

test('peminjam dapat menutup modal pengajuan peminjaman', function () {
    $user = createPeminjamForBookTest();
    $book = createBookForPeminjamTest();

    peminjamBookComponent($user)
        ->call('openBorrowModal', $book->id)
        ->set('quantity', 2)
        ->call('closeBorrowModal')
        ->assertSet('showBorrowModal', false)
        ->assertSet('selectedBookId', null)
        ->assertSet('quantity', 1);
});

test('peminjam dapat mengajukan peminjaman buku', function () {
    $user = createPeminjamForBookTest();
    $book = createBookForPeminjamTest();

    peminjamBookComponent($user)
        ->call('openBorrowModal', $book->id)
        ->set('quantity', 2)
        ->call('borrow')
        ->assertHasNoErrors()
        ->assertSet('showBorrowModal', false);

    $this->assertDatabaseHas('loans', [
        'user_id' => $user->id,
        'book_id' => $book->id,
        'quantity' => 2,
        'loan_date' => now()->toDateString().' 00:00:00',
        'due_date' => null,
        'return_date' => null,
        'status' => 'pending',
        'fine_amount' => 0,
    ]);

    expect($book->fresh()->stock)->toBe(10);

    $loan = Loan::query()
        ->where('user_id', $user->id)
        ->where('book_id', $book->id)
        ->firstOrFail();

    $this->assertDatabaseHas('activity_log', [
        'subject_type' => Loan::class,
        'subject_id' => $loan->id,
        'event' => 'borrow_requested',
    ]);
});

test('peminjam tidak dapat mengajukan jumlah melebihi stok buku', function () {
    $user = createPeminjamForBookTest();
    $book = createBookForPeminjamTest(stock: 2);

    peminjamBookComponent($user)
        ->call('openBorrowModal', $book->id)
        ->set('quantity', 3)
        ->call('borrow')
        ->assertHasErrors('quantity');

    $this->assertDatabaseCount('loans', 0);
    expect($book->fresh()->stock)->toBe(2);
});

test('peminjam tidak dapat mengajukan jumlah kurang dari satu', function () {
    $user = createPeminjamForBookTest();
    $book = createBookForPeminjamTest();

    peminjamBookComponent($user)
        ->call('openBorrowModal', $book->id)
        ->set('quantity', 0)
        ->call('borrow')
        ->assertHasErrors('quantity');

    $this->assertDatabaseCount('loans', 0);
});
