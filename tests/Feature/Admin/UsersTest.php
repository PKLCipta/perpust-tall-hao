<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('admin can view user list', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'role' => User::ROLE_PEMINJAM,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->assertSee('Budi Santoso')
        ->assertSee('budi@example.com');
});

test('admin can create a user', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->set('showCreateModal', true)
        ->set('name', 'Budi Santoso')
        ->set('username', 'budi')
        ->set('email', 'budi@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->set('role', 'peminjam')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showCreateModal', false);

    $this->assertDatabaseHas('users', [
        'name' => 'Budi Santoso',
        'username' => 'budi',
        'email' => 'budi@example.com',
        'role' => 'peminjam',
    ]);

    $user = User::where('email', 'budi@example.com')->firstOrFail();

    expect(Hash::check('password123', $user->password))->toBeTrue();
});

test('user email must be unique', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    User::factory()->create([
        'email' => 'budi@example.com',
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->set('showCreateModal', true)
        ->set('name', 'Budi Santoso')
        ->set('username', 'budi')
        ->set('email', 'budi@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->set('role', 'peminjam')
        ->call('save')
        ->assertHasErrors(['email' => 'unique']);
});

test('user password confirmation must match', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->set('showCreateModal', true)
        ->set('name', 'Budi Santoso')
        ->set('username', 'budi')
        ->set('email', 'budi@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'different123')
        ->set('role', 'peminjam')
        ->call('save')
        ->assertHasErrors(['password' => 'confirmed']);
});

test('admin can edit a user', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'role' => User::ROLE_PEMINJAM,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->call('edit', $user->id)
        ->assertSet('showEditModal', true)
        ->set('editName', 'Budi Wijaya')
        ->set('editEmail', 'budi.wijaya@example.com')
        ->set('editRole', 'petugas')
        ->call('update')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Budi Wijaya',
        'email' => 'budi.wijaya@example.com',
        'role' => 'petugas',
    ]);
});

test('admin can delete another user', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user = User::factory()->create([
        'name' => 'Budi Santoso',
        'role' => User::ROLE_PEMINJAM,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->call('confirmDelete', $user->id)
        ->assertSet('showDeleteModal', true)
        ->call('delete')
        ->assertSet('showDeleteModal', false);

    $this->assertDatabaseMissing('users', [
        'id' => $user->id,
    ]);
});

test('admin cannot delete own account', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->call('confirmDelete', $admin->id)
        ->call('delete')
        ->assertSet('showDeleteModal', false);

    $this->assertDatabaseHas('users', [
        'id' => $admin->id,
    ]);
});

test('editing user without new password keeps old password', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user = User::factory()->create([
        'name' => 'Budi Santoso',
        'password' => 'oldpassword123',
    ]);

    $oldPasswordHash = $user->password;

    $this->actingAs($admin);

    Livewire::test('admin.users.index')
        ->call('edit', $user->id)
        ->set('editName', 'Budi Wijaya')
        ->set('editPassword', '')
        ->call('update')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Budi Wijaya')
        ->and($user->password)->toBe($oldPasswordHash);
});
