
<?php

use App\Models\User;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function createActivityLogForAdminTest(
    User $user,
    string $description = 'Buku berhasil ditambahkan',
    string $logName = 'books',
    string $event = 'created',
): Activity {
    return activity($logName)
        ->causedBy($user)
        ->event($event)
        ->withProperties([
            'ip_address' => '127.0.0.1',
        ])
        ->log($description);
}

test('admin can view activity log list', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    createActivityLogForAdminTest(
        $admin,
        'Buku Laravel berhasil ditambahkan',
    );

    $this->actingAs($admin);

    Livewire::test('admin.activity-logs.index')
        ->assertSee('Buku Laravel berhasil ditambahkan')
        ->assertSee($admin->name)
        ->assertSee($admin->email);
});

test('admin can search activity by description', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    createActivityLogForAdminTest(
        $admin,
        'Buku Laravel berhasil ditambahkan',
    );

    createActivityLogForAdminTest(
        $admin,
        'Kategori berhasil dihapus',
        'categories',
        'deleted',
    );

    $this->actingAs($admin);

    Livewire::test('admin.activity-logs.index')
        ->set('search', 'Buku Laravel')
        ->assertSee('Buku Laravel berhasil ditambahkan')
        ->assertDontSee('Kategori berhasil dihapus');
});

test('admin can search activity by user name', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user1 = User::factory()->create([
        'name' => 'Budi Santoso',
    ]);

    $user2 = User::factory()->create([
        'name' => 'Andi Wijaya',
    ]);

    createActivityLogForAdminTest(
        $user1,
        'Aktivitas milik Budi',
    );

    createActivityLogForAdminTest(
        $user2,
        'Aktivitas milik Andi',
    );

    $this->actingAs($admin);

    Livewire::test('admin.activity-logs.index')
        ->set('search', 'Budi Santoso')
        ->assertSee('Aktivitas milik Budi')
        ->assertDontSee('Aktivitas milik Andi');
});

test('admin can search activity by user email', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $user1 = User::factory()->create([
        'email' => 'budi@example.com',
    ]);

    $user2 = User::factory()->create([
        'email' => 'andi@example.com',
    ]);

    createActivityLogForAdminTest(
        $user1,
        'Aktivitas Budi',
    );

    createActivityLogForAdminTest(
        $user2,
        'Aktivitas Andi',
    );

    $this->actingAs($admin);

    Livewire::test('admin.activity-logs.index')
        ->set('search', 'budi@example.com')
        ->assertSee('Aktivitas Budi')
        ->assertDontSee('Aktivitas Andi');
});

test('admin can filter activity by log name', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    createActivityLogForAdminTest(
        $admin,
        'Buku berhasil ditambahkan',
        'books',
    );

    createActivityLogForAdminTest(
        $admin,
        'Kategori berhasil ditambahkan',
        'categories',
    );

    $this->actingAs($admin);

    Livewire::test('admin.activity-logs.index')
        ->set('logName', 'books')
        ->assertSee('Buku berhasil ditambahkan')
        ->assertDontSee('Kategori berhasil ditambahkan');
});

test('petugas cannot access activity log page', function () {
    $petugas = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $this->actingAs($petugas)
        ->get(route('admin.activity-logs.index'))
        ->assertForbidden();
});

test('peminjam cannot access activity log page', function () {
    $peminjam = User::factory()->create([
        'role' => User::ROLE_PEMINJAM,
    ]);

    $this->actingAs($peminjam)
        ->get(route('admin.activity-logs.index'))
        ->assertForbidden();
});
