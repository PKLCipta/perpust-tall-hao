
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Livewire\Livewire;

test('admin can view category list', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    Category::create([
        'name' => 'Fiksi',
        'description' => 'Buku cerita fiksi',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->assertSee('Fiksi')
        ->assertSee('Buku cerita fiksi');
});

test('admin can create a category', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('openCreate')
        ->set('name', 'Teknologi')
        ->set('description', 'Buku tentang teknologi')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showCreateModal', false);

    $this->assertDatabaseHas('categories', [
        'name' => 'Teknologi',
        'description' => 'Buku tentang teknologi',
    ]);
});

test('category name is required', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('openCreate')
        ->set('name', '')
        ->call('save')
        ->assertHasErrors(['name' => 'required']);
});

test('category name must be unique', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    Category::create([
        'name' => 'Sejarah',
        'description' => 'Buku sejarah',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('openCreate')
        ->set('name', 'Sejarah')
        ->call('save')
        ->assertHasErrors(['name' => 'unique']);
});

test('admin can edit a category', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Komputer',
        'description' => 'Kategori lama',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('edit', $category->id)
        ->assertSet('showEditModal', true)
        ->set('name', 'Teknologi')
        ->set('description', 'Kategori baru')
        ->call('update')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Teknologi',
        'description' => 'Kategori baru',
    ]);
});

test('admin cannot edit category with duplicate name', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    Category::create(['name' => 'Fiksi']);
    $category = Category::create(['name' => 'Sejarah']);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('edit', $category->id)
        ->set('name', 'Fiksi')
        ->call('update')
        ->assertHasErrors(['name' => 'unique']);
});

test('admin can delete an unused category', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Olahraga',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('confirmDelete', $category->id)
        ->assertSet('showDeleteModal', true)
        ->call('delete')
        ->assertHasNoErrors()
        ->assertSet('showDeleteModal', false);

    $this->assertDatabaseMissing('categories', [
        'id' => $category->id,
    ]);
});

test('admin cannot delete a category that has books', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $category = Category::create([
        'name' => 'Pendidikan',
    ]);

    Book::create([
        'category_id' => $category->id,
        'title' => 'Belajar Laravel',
        'author' => 'John Doe',
        'publisher' => 'Penerbit ABC',
        'publication_year' => 2025,
        'stock' => 5,
        'description' => 'Buku pembelajaran Laravel',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.categories.index')
        ->call('confirmDelete', $category->id)
        ->call('delete')
        ->assertHasErrors(['delete'])
        ->assertSet('showDeleteModal', true);

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Pendidikan',
    ]);
});
