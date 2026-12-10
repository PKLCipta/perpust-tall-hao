<?php

use App\Models\User;

test('admin is redirected to admin dashboard', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $response = $this->actingAs($user)
        ->get(route('dashboard'));

    $response->assertRedirect(route('admin.dashboard'));
});

test('petugas is redirected to petugas dashboard', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $response = $this->actingAs($user)
        ->get(route('dashboard'));

    $response->assertRedirect(route('petugas.dashboard'));
});

test('peminjam is redirected to peminjam dashboard', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_PEMINJAM,
    ]);

    $response = $this->actingAs($user)
        ->get(route('dashboard'));

    $response->assertRedirect(route('peminjam.dashboard'));
});

test('petugas cannot access admin dashboard', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_PETUGAS,
    ]);

    $response = $this->actingAs($user)
        ->get(route('admin.dashboard'));

    $response->assertForbidden();
});

test('peminjam cannot access admin dashboard', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_PEMINJAM,
    ]);

    $response = $this->actingAs($user)
        ->get(route('admin.dashboard'));

    $response->assertForbidden();
});

test('admin cannot access petugas dashboard', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_ADMIN,
    ]);

    $response = $this->actingAs($user)
        ->get(route('petugas.dashboard'));

    $response->assertForbidden();
});
