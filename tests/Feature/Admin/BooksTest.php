
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Livewire\Livewire;

test('admin can view book list', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Teknologi',
    ]);

    Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 5,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->assertSee('Belajar Laravel')
        ->assertSee('Teknologi');
});

test('admin can create a book', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Komputer',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('openCreate')
        ->set('category_id', (string) $category->id)
        ->set('title', 'Belajar PHP')
        ->set('author', 'Jane Doe')
        ->set('publisher', 'ABC')
        ->set('publication_year', '2025')
        ->set('stock', '10')
        ->set('description', 'Buku PHP')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showCreateModal', false);

    $this->assertDatabaseHas('books', [
        'category_id' => $category->id,
        'title' => 'Belajar PHP',
        'author' => 'Jane Doe',
        'stock' => 10,
    ]);
});

test('book title is required', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Pendidikan',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('openCreate')
        ->set('category_id', (string) $category->id)
        ->set('title', '')
        ->set('author', 'John Doe')
        ->set('publisher', 'ABC')
        ->set('publication_year', '2025')
        ->set('stock', '5')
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
        ->set('stock', '5')
        ->call('save')
        ->assertHasErrors(['category_id' => 'exists']);
});

test('admin can edit a book', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Teknologi',
    ]);

    $book = Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar PHP',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2024,
        'stock' => 5,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('edit', $book->id)
        ->assertSet('showEditModal', true)
        ->set('title', 'Belajar Laravel')
        ->set('stock', '10')
        ->call('update')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $this->assertDatabaseHas('books', [
        'id' => $book->id,
        'title' => 'Belajar Laravel',
        'stock' => 10,
    ]);
});

test('admin can delete a book', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Komputer',
    ]);

    $book = Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Database',
        'author' => 'Jane Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 3,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->call('confirmDelete', $book->id)
        ->assertSet('showDeleteModal', true)
        ->call('delete')
        ->assertHasNoErrors()
        ->assertSet('showDeleteModal', false);

    $this->assertDatabaseMissing('books', [
        'id' => $book->id,
    ]);
});

test('admin can search books by title', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Teknologi',
    ]);

    Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 5,
    ]);

    Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Python',
        'author' => 'Jane Doe',
        'publisher' => 'XYZ',
        'publication_year' => 2025,
        'stock' => 3,
    ]);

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

    $technology = Category::create([
        'name' => 'Teknologi',
    ]);

    $history = Category::create([
        'name' => 'Sejarah',
    ]);

    Book::create([
        'category_id' => $technology->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'ABC',
        'publication_year' => 2025,
        'stock' => 5,
    ]);

    Book::create([
        'category_id' => $history->id,
        'title' => 'Sejarah Indonesia',
        'author' => 'Jane Doe',
        'publisher' => 'XYZ',
        'publication_year' => 2025,
        'stock' => 3,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.books.index')
        ->set('categoryFilter', (string) $technology->id)
        ->assertSee('Belajar Laravel')
        ->assertDontSee('Sejarah Indonesia');
});
