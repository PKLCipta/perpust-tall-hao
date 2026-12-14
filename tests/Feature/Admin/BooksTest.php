
<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\User;
use Livewire\Livewire;

function createBookForAdminTest(Category $category, int $stock = 0): Book
{
    $book = Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 0,
    ]);

    if ($stock > 0) {
        $batch = BookBatch::create([
            'book_id' => $book->id,
            'batch_code' => 'TEST-' . $book->id,
            'procurement_date' => now()->toDateString(),
            'quantity' => $stock,
            'notes' => 'Data pengujian',
        ]);

        foreach (range(1, $stock) as $number) {
            BookItem::create([
                'book_id' => $book->id,
                'book_batch_id' => $batch->id,
                'barcode' => "TEST-{$book->id}-{$number}",
                'condition' => BookItem::CONDITION_GOOD,
                'status' => BookItem::STATUS_AVAILABLE,
            ]);
        }
    }

    return $book;
}

test('admin can view book list with available item count', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create(['name' => 'Teknologi']);

    $book = createBookForAdminTest($category, 5);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->assertSee($book->title)
        ->assertSee('Teknologi')
        ->assertSee('5');
});

test('admin can create a book without stock input', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create(['name' => 'Komputer']);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('openCreate')
        ->set('category_id', (string) $category->id)
        ->set('title', 'Belajar PHP')
        ->set('author', 'Jane Doe')
        ->set('publisher', 'ABC')
        ->set('publication_year', '2025')
        ->set('description', 'Buku PHP')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showCreateModal', false);

    $this->assertDatabaseHas('books', [
        'category_id' => $category->id,
        'title' => 'Belajar PHP',
        'author' => 'Jane Doe',
    ]);

    $book = Book::where('title', 'Belajar PHP')->firstOrFail();

    $this->assertDatabaseCount('book_items', 0);
});

test('book title is required', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create(['name' => 'Pendidikan']);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('openCreate')
        ->set('category_id', (string) $category->id)
        ->set('title', '')
        ->set('author', 'John Doe')
        ->set('publisher', 'ABC')
        ->set('publication_year', '2025')
        ->call('save')
        ->assertHasErrors(['title' => 'required']);
});

test('book category must exist', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('openCreate')
        ->set('category_id', '999999')
        ->set('title', 'Belajar Database')
        ->set('author', 'John Doe')
        ->set('publisher', 'ABC')
        ->set('publication_year', '2025')
        ->call('save')
        ->assertHasErrors(['category_id' => 'exists']);
});

test('admin can edit book identity without changing physical items', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create(['name' => 'Teknologi']);

    $book = createBookForAdminTest($category, 5);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('edit', $book->id)
        ->assertSet('showEditModal', true)
        ->set('title', 'Belajar Laravel')
        ->call('update')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'title' => 'Belajar Laravel',
    ]);

    $this->assertDatabaseCount('book_items', 5);
});

test('admin cannot delete a book that has physical items', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create(['name' => 'Komputer']);

    $book = createBookForAdminTest($category, 3);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('confirmDelete', $book->id)
        ->call('delete')
        ->assertSet('showDeleteModal', true);

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
    ]);
});

test('admin can search books by title', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create(['name' => 'Teknologi']);

    $book = createBookForAdminTest($category);
    $book->update(['title' => 'Belajar Laravel']);

    $otherBook = createBookForAdminTest($category);
    $otherBook->update(['title' => 'Belajar Python']);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->set('search', 'Laravel')
        ->assertSee('Belajar Laravel')
        ->assertDontSee('Belajar Python');
});

test('admin can filter books by category', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $technology = Category::create(['name' => 'Teknologi']);
    $history = Category::create(['name' => 'Sejarah']);

    $technologyBook = createBookForAdminTest($technology);
    $technologyBook->update(['title' => 'Belajar Laravel']);

    $historyBook = createBookForAdminTest($history);
    $historyBook->update(['title' => 'Sejarah Indonesia']);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->set('categoryFilter', (string) $technology->id)
        ->assertSee('Belajar Laravel')
        ->assertDontSee('Sejarah Indonesia');
});
