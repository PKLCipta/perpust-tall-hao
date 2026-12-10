<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Livewire\Livewire;

function createPetugasForReportTest(): User
{
    return User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);
}

function createBookForPetugasReportTest(
    string $title = 'Buku Laporan Laravel',
    string $categoryName = 'Kategori Laporan',
): Book {
    $category = Category::create([
        'name' => $categoryName,
    ]);

    return Book::create([
        'category_id' => $category->id,
        'title' => $title,
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 10,
    ]);
}

function createLoanForPetugasReportTest(
    User $borrower,
    Book $book,
    string $status = 'pending',
    string $loanDate = '2026-12-01',
    int $fine = 0,
): Loan {
    return Loan::create([
        'user_id' => $borrower->id,
        'book_id' => $book->id,
        'quantity' => 2,
        'loan_date' => $loanDate,
        'due_date' => '2026-12-15',
        'return_date' => $status === 'returned' ? '2026-12-10' : null,
        'status' => $status,
        'fine_amount' => $fine,
    ]);
}

function petugasReportComponent(User $petugas)
{
    test()->actingAs($petugas);

    return Livewire::test('petugas.reports.index');
}

test('petugas can view loan report page', function () {
    $borrower = User::factory()->create(['name' => 'Budi Laporan']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower, $book);

    petugasReportComponent(createPetugasForReportTest())
        ->assertSee('Budi Laporan')
        ->assertSee('Buku Laporan Laravel');
});

test('admin cannot access petugas report page', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin)
        ->get(route('petugas.reports.index'))
        ->assertForbidden();
});

test('petugas can search report by borrower name', function () {
    $borrower1 = User::factory()->create(['name' => 'Budi Laporan']);
    $borrower2 = User::factory()->create(['name' => 'Andi Laporan']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book);
    createLoanForPetugasReportTest($borrower2, $book);

    petugasReportComponent(createPetugasForReportTest())
        ->set('search', 'Budi Laporan')
        ->assertSee('Budi Laporan')
        ->assertDontSee('Andi Laporan');
});

test('petugas can search report by borrower email', function () {
    // Email tidak ditampilkan di tabel, jadi yang di-assert adalah nama peminjamnya.
    $borrower1 = User::factory()->create([
        'name' => 'Budi Email',
        'email' => 'budi-laporan@example.com',
    ]);

    $borrower2 = User::factory()->create([
        'name' => 'Andi Email',
        'email' => 'andi-laporan@example.com',
    ]);

    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book);
    createLoanForPetugasReportTest($borrower2, $book);

    petugasReportComponent(createPetugasForReportTest())
        ->set('search', 'budi-laporan@example.com')
        ->assertSee('Budi Email')
        ->assertDontSee('Andi Email');
});

test('petugas can search report by book title', function () {
    $borrower1 = User::factory()->create();
    $borrower2 = User::factory()->create();

    $book1 = createBookForPetugasReportTest();
    $book2 = createBookForPetugasReportTest(
        'Buku Pemrograman Dart',
        'Kategori Laporan Kedua',
    );

    createLoanForPetugasReportTest($borrower1, $book1);
    createLoanForPetugasReportTest($borrower2, $book2);

    petugasReportComponent(createPetugasForReportTest())
        ->set('search', 'Buku Pemrograman Dart')
        ->assertSee('Buku Pemrograman Dart')
        ->assertDontSee('Buku Laporan Laravel');
});

test('petugas can filter report by status', function () {
    $borrower1 = User::factory()->create(['name' => 'Peminjam Pending']);
    $borrower2 = User::factory()->create(['name' => 'Peminjam Returned']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book, 'pending');
    createLoanForPetugasReportTest($borrower2, $book, 'returned');

    petugasReportComponent(createPetugasForReportTest())
        ->set('statusFilter', 'pending')
        ->assertSee('Peminjam Pending')
        ->assertDontSee('Peminjam Returned');
});

test('report ignores unknown status filter', function () {
    $borrower = User::factory()->create(['name' => 'Peminjam Status Asing']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower, $book, 'pending');

    petugasReportComponent(createPetugasForReportTest())
        ->set('statusFilter', 'status-tidak-ada')
        ->assertSee('Peminjam Status Asing');
});

test('petugas can filter report by start date', function () {
    $borrower1 = User::factory()->create(['name' => 'Peminjam Lama']);
    $borrower2 = User::factory()->create(['name' => 'Peminjam Baru']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book, 'pending', '2026-11-20');
    createLoanForPetugasReportTest($borrower2, $book, 'pending', '2026-12-05');

    petugasReportComponent(createPetugasForReportTest())
        ->set('startDate', '2026-12-01')
        ->assertSee('Peminjam Baru')
        ->assertDontSee('Peminjam Lama');
});

test('petugas can filter report by end date', function () {
    $borrower1 = User::factory()->create(['name' => 'Peminjam Lama']);
    $borrower2 = User::factory()->create(['name' => 'Peminjam Baru']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book, 'pending', '2026-11-20');
    createLoanForPetugasReportTest($borrower2, $book, 'pending', '2026-12-05');

    petugasReportComponent(createPetugasForReportTest())
        ->set('endDate', '2026-11-30')
        ->assertSee('Peminjam Lama')
        ->assertDontSee('Peminjam Baru');
});

test('petugas can filter report by date range', function () {
    $borrower1 = User::factory()->create(['name' => 'Peminjam Dalam Rentang']);
    $borrower2 = User::factory()->create(['name' => 'Peminjam Di Luar Rentang']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book, 'pending', '2026-12-05');
    createLoanForPetugasReportTest($borrower2, $book, 'pending', '2026-11-20');

    petugasReportComponent(createPetugasForReportTest())
        ->set('startDate', '2026-12-01')
        ->set('endDate', '2026-12-10')
        ->assertSee('Peminjam Dalam Rentang')
        ->assertDontSee('Peminjam Di Luar Rentang');
});

test('petugas can filter report when date range is reversed', function () {
    $borrower1 = User::factory()->create(['name' => 'Peminjam Dalam Rentang']);
    $borrower2 = User::factory()->create(['name' => 'Peminjam Di Luar Rentang']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book, 'pending', '2026-12-05');
    createLoanForPetugasReportTest($borrower2, $book, 'pending', '2026-11-20');

    petugasReportComponent(createPetugasForReportTest())
        ->set('startDate', '2026-12-10')
        ->set('endDate', '2026-12-01')
        ->assertSee('Peminjam Dalam Rentang')
        ->assertDontSee('Peminjam Di Luar Rentang');
});

test('petugas can reset report filters', function () {
    petugasReportComponent(createPetugasForReportTest())
        ->set('search', 'Budi')
        ->set('statusFilter', 'pending')
        ->set('startDate', '2026-12-01')
        ->set('endDate', '2026-12-10')
        ->call('resetFilters')
        ->assertSet('search', '')
        ->assertSet('statusFilter', '')
        ->assertSet('startDate', '')
        ->assertSet('endDate', '');
});

test('report shows fine amount in rupiah format', function () {
    $borrower = User::factory()->create();
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower, $book, 'returned', '2026-12-01', 15000);

    petugasReportComponent(createPetugasForReportTest())
        ->assertSee('Rp15.000');
});

test('report statistics are calculated correctly without status filter', function () {
    $borrower = User::factory()->create();
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower, $book, 'pending');
    createLoanForPetugasReportTest($borrower, $book, 'approved');
    createLoanForPetugasReportTest($borrower, $book, 'returned');
    createLoanForPetugasReportTest($borrower, $book, 'return_requested');

    // `statistics` dikirim lewat with(), bukan properti publik,
    // jadi dibaca dengan viewData() dan bukan get().
    $statistics = petugasReportComponent(createPetugasForReportTest())
        ->viewData('statistics');

    expect($statistics['total'])->toBe(4)
        ->and($statistics['pending'])->toBe(1)
        ->and($statistics['approved'])->toBe(1)
        ->and($statistics['returned'])->toBe(1)
        ->and($statistics['return_requested'])->toBe(1);
});

test('report statistics respect search and date filters but ignore status filter', function () {
    $borrower1 = User::factory()->create(['name' => 'Budi Statistik']);
    $borrower2 = User::factory()->create(['name' => 'Andi Statistik']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower1, $book, 'pending', '2026-12-05');
    createLoanForPetugasReportTest($borrower1, $book, 'approved', '2026-12-06');
    createLoanForPetugasReportTest($borrower2, $book, 'returned', '2026-12-06');

    $statistics = petugasReportComponent(createPetugasForReportTest())
        ->set('search', 'Budi Statistik')
        ->set('statusFilter', 'pending')
        ->set('startDate', '2026-12-01')
        ->set('endDate', '2026-12-10')
        ->viewData('statistics');

    expect($statistics['total'])->toBe(2)
        ->and($statistics['pending'])->toBe(1)
        ->and($statistics['approved'])->toBe(1)
        ->and($statistics['returned'])->toBe(0);
});

test('petugas can export report to PDF', function () {
    $borrower = User::factory()->create(['name' => 'Budi PDF']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower, $book);

    petugasReportComponent(createPetugasForReportTest())
        ->call('exportPdf')
        ->assertFileDownloaded();
});

test('petugas can export report to Excel', function () {
    $borrower = User::factory()->create(['name' => 'Budi Excel']);
    $book = createBookForPetugasReportTest();

    createLoanForPetugasReportTest($borrower, $book);

    petugasReportComponent(createPetugasForReportTest())
        ->call('exportExcel')
        ->assertFileDownloaded();
});

test('petugas can export PDF when report is empty', function () {
    petugasReportComponent(createPetugasForReportTest())
        ->call('exportPdf')
        ->assertFileDownloaded();
});

test('petugas can export Excel when report is empty', function () {
    petugasReportComponent(createPetugasForReportTest())
        ->call('exportExcel')
        ->assertFileDownloaded();
});
