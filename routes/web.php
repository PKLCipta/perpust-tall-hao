
<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'peminjam.books.index')->name('home');

Route::get('/language/{locale}', function (string $locale) {
    if (! in_array($locale, ['id', 'en'], true)) {
        abort(404);
    }

    session(['locale' => $locale]);

    return redirect()->back();
})->name('language.switch');

// Redirect dashboard berdasarkan role
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        return match (auth()->user()->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'petugas' => redirect()->route('petugas.dashboard'),
            'peminjam' => redirect()->route('peminjam.dashboard'),
            default => abort(403),
        };
    })->name('dashboard');
});

// ADMIN
Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::view('/dashboard', 'dashboard')->name('dashboard');

        Route::livewire('/analytics', 'analytics.index')->name('analytics');

        Route::livewire('/users', 'admin.users.index')
            ->name('users.index');

        Route::livewire('/categories', 'admin.categories.index')
            ->name('categories.index');

        Route::livewire('/books', 'admin.books.index')
            ->name('books.index');

        Route::livewire('/inventory', 'admin.inventory.index')
            ->name('inventory.index');

        Route::livewire('/loans', 'admin.loans.index')
            ->name('loans.index');
        Route::livewire('/activity-logs', 'admin.activity-logs.index')
            ->name('activity-logs.index');
    });

// PETUGAS
Route::middleware(['auth', 'verified', 'role:petugas'])
    ->prefix('petugas')
    ->name('petugas.')
    ->group(function () {
        Route::view('/dashboard', 'dashboard')
            ->name('dashboard');

        Route::livewire('/analytics', 'analytics.index')->name('analytics');

        Route::livewire('/loans', 'petugas.loans.index')
            ->name('loans.index');
        Route::livewire('/reports', 'petugas.reports.index')
            ->name('reports.index');
    });

// PEMINJAM
Route::middleware(['auth', 'verified', 'role:peminjam'])
    ->prefix('peminjam')
    ->name('peminjam.')
    ->group(function () {
        Route::view('/dashboard', 'dashboard')
            ->name('dashboard');

        Route::livewire('/books', 'peminjam.books.index')
            ->name('books.index');
        Route::livewire('/loans', 'peminjam.loans.index')
            ->name('loans.index');

    });

require __DIR__.'/settings.php';
