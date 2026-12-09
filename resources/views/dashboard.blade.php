
<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;

$user = auth()->user();

$totalUsers = 0;
$totalBooks = 0;
$totalLoans = 0;

$pendingLoans = 0;
$activeStaffLoans = 0;
$returnRequests = 0;

$totalApplications = 0;
$activeBorrowerLoans = 0;
$returnedBooks = 0;

if ($user->isAdmin()) {

    $totalUsers = User::count();

    $totalBooks = Book::count();

    $totalLoans = Loan::count();

} elseif ($user->isPetugas()) {

    $pendingLoans = Loan::where('status', 'pending')->count();

    $activeStaffLoans = Loan::where('status', 'approved')->count();

    $returnRequests = Loan::where('status', 'return_requested')->count();

} elseif ($user->isPeminjam()) {

    $loanQuery = Loan::where('user_id', $user->id);

    $totalApplications = (clone $loanQuery)->count();

    $activeBorrowerLoans = (clone $loanQuery)
        ->where('status', 'approved')
        ->count();

    $returnedBooks = (clone $loanQuery)
        ->where('status', 'returned')
        ->count();
}

?>

<x-layouts::app :title="__('messages.dashboard')">

    <div class="flex w-full min-w-0 flex-col gap-6">

        {{-- HEADER DASHBOARD --}}
        <div class="flex min-w-0 flex-col gap-1">

            <flux:heading size="xl">
                {{ __('messages.dashboard') }}
            </flux:heading>

            <flux:text class="break-words">
                {{ __('messages.welcome_user', ['name' => $user->name]) }}
                {{ __('messages.dashboard_summary') }}
            </flux:text>

        </div>

        {{-- DASHBOARD ADMIN --}}
        @if ($user->isAdmin())

            <div class="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-3">

                {{-- Total Pengguna --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.total_users') }}
                        </flux:text>

                        <flux:icon.users class="size-5 text-zinc-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($totalUsers) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.library_user_data') }}
                    </flux:text>

                </flux:card>

                {{-- Total Buku --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.total_books') }}
                        </flux:text>

                        <flux:icon.book-open class="size-5 text-zinc-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($totalBooks) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.library_book_collection') }}
                    </flux:text>

                </flux:card>

                {{-- Total Peminjaman --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.total_loans') }}
                        </flux:text>

                        <flux:icon.clipboard-document-check class="size-5 text-zinc-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($totalLoans) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.all_loan_transactions') }}
                    </flux:text>

                </flux:card>

            </div>

            <flux:card class="min-w-0">

                <flux:heading size="lg">
                    {{ __('messages.welcome_admin') }}
                </flux:heading>

                <flux:text class="mt-2 break-words">
                    {{ __('messages.admin_dashboard_description') }}
                </flux:text>

            </flux:card>

        {{-- DASHBOARD PETUGAS --}}
        @elseif ($user->isPetugas())

            <div class="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-3">

                {{-- Menunggu Persetujuan --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.pending_approval') }}
                        </flux:text>

                        <flux:icon.clock class="size-5 text-amber-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($pendingLoans) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.loan_applications') }}
                    </flux:text>

                </flux:card>

                {{-- Peminjaman Aktif --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.active_loans') }}
                        </flux:text>

                        <flux:icon.book-open class="size-5 text-green-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($activeStaffLoans) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.books_currently_borrowed') }}
                    </flux:text>

                </flux:card>

                {{-- Pengajuan Pengembalian --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.returns') }}
                        </flux:text>

                        <flux:icon.arrow-uturn-left class="size-5 text-blue-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($returnRequests) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.return_transactions') }}
                    </flux:text>

                </flux:card>

            </div>

            <flux:card class="min-w-0">

                <flux:heading size="lg">
                    {{ __('messages.welcome_staff') }}
                </flux:heading>

                <flux:text class="mt-2 break-words">
                    {{ __('messages.staff_dashboard_description') }}
                </flux:text>

            </flux:card>

        {{-- DASHBOARD PEMINJAM --}}
        @elseif ($user->isPeminjam())

            <div class="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-3">

                {{-- Total Pengajuan --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.total_applications') }}
                        </flux:text>

                        <flux:icon.clipboard-document-check class="size-5 text-zinc-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($totalApplications) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.loan_application_history') }}
                    </flux:text>

                </flux:card>

                {{-- Peminjaman Aktif --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.active_loans') }}
                        </flux:text>

                        <flux:icon.book-open class="size-5 text-green-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($activeBorrowerLoans) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.books_being_borrowed') }}
                    </flux:text>

                </flux:card>

                {{-- Buku Dikembalikan --}}
                <flux:card class="min-w-0">

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="break-words">
                            {{ __('messages.returned_books') }}
                        </flux:text>

                        <flux:icon.check-circle class="size-5 text-blue-500" />

                    </div>

                    <flux:heading size="xl" class="mt-3">
                        {{ number_format($returnedBooks) }}
                    </flux:heading>

                    <flux:text size="sm" class="break-words">
                        {{ __('messages.return_history') }}
                    </flux:text>

                </flux:card>

            </div>

            <flux:card class="min-w-0">

                <flux:heading size="lg">
                    {{ __('messages.welcome_borrower') }}
                </flux:heading>

                <flux:text class="mt-2 break-words">
                    {{ __('messages.borrower_dashboard_description') }}
                </flux:text>

            </flux:card>

        @endif

    </div>

</x-layouts::app>
