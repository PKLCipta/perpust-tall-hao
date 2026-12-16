
<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $startDate;

    public string $endDate;

    private const COUNTED_STATUSES = [
        'pending',
        'approved',
        'return_requested',
        'returned',
    ];

    public function mount(): void
    {
        $this->startDate = now()->startOfMonth()->toDateString();
        $this->endDate = now()->toDateString();
    }

    private function filteredLoans(): Builder
    {
        return Loan::query()
            ->whereIn('status', self::COUNTED_STATUSES)
            ->whereBetween('loan_date', [
                $this->startDate,
                $this->endDate,
            ]);
    }

    public function applyFilters(): void
    {
        $this->validate(
            [
                'startDate' => ['required', 'date'],
                'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            ],
            [
                'startDate.required' => __('messages.analytics.validation.start_date_required'),
                'startDate.date' => __('messages.analytics.validation.start_date_invalid'),
                'endDate.required' => __('messages.analytics.validation.end_date_required'),
                'endDate.date' => __('messages.analytics.validation.end_date_invalid'),
                'endDate.after_or_equal' => __('messages.analytics.validation.end_date_after_start'),
            ],
            [
                'startDate' => __('messages.analytics.start_date'),
                'endDate' => __('messages.analytics.end_date'),
            ],
        );

        $this->resetPage();
    }

    #[Computed]
    public function totalUsers(): int
    {
        return User::query()->count();
    }

    #[Computed]
    public function activeUsers(): int
    {
        return $this->filteredLoans()
            ->distinct('user_id')
            ->count('user_id');
    }

    #[Computed]
    public function totalLoans(): int
    {
        return $this->filteredLoans()->count();
    }

    #[Computed]
    public function userLoanStats(): LengthAwarePaginator
    {
        $periodLoans = $this->filteredLoans()
            ->select('user_id')
            ->selectRaw('COUNT(*) as loan_count')
            ->groupBy('user_id');

        $lastLoans = Loan::query()
            ->whereIn('status', self::COUNTED_STATUSES)
            ->select('user_id')
            ->selectRaw('MAX(loan_date) as last_loan_date')
            ->groupBy('user_id');

        return User::query()
            ->where('role', 'peminjam')
            ->leftJoinSub($periodLoans, 'period_loans', function ($join) {
                $join->on('users.id', '=', 'period_loans.user_id');
            })
            ->leftJoinSub($lastLoans, 'last_loans', function ($join) {
                $join->on('users.id', '=', 'last_loans.user_id');
            })
            ->select('users.*')
            ->selectRaw('COALESCE(period_loans.loan_count, 0) as loan_count')
            ->addSelect('last_loans.last_loan_date')
            ->orderByDesc('loan_count')
            ->paginate(10);
    }

    #[Computed]
    public function popularBooks(): Collection
    {
        return Book::query()
            ->join('loans', 'books.id', '=', 'loans.book_id')
            ->whereIn('loans.status', self::COUNTED_STATUSES)
            ->whereBetween('loans.loan_date', [
                $this->startDate,
                $this->endDate,
            ])
            ->select('books.*')
            ->selectRaw('COUNT(loans.id) as loan_count')
            ->groupBy('books.id')
            ->orderByDesc('loan_count')
            ->limit(10)
            ->get();
    }
};
?>

<div class="space-y-6">
    {{-- Header --}}
    <div>
        <h1 class="text-2xl font-semibold">
            {{ __('messages.analytics.title') }}
        </h1>

        <p class="text-sm text-gray-500">
            {{ __('messages.analytics.description') }}
        </p>
    </div>

    {{-- Filter Periode --}}
    <div class="flex flex-wrap items-end gap-4">
        <flux:field>
            <flux:label>
                {{ __('messages.analytics.start_date') }}
            </flux:label>

            <flux:input type="date" wire:model="startDate" />
            <flux:error name="startDate" />
        </flux:field>

        <flux:field>
            <flux:label>
                {{ __('messages.analytics.end_date') }}
            </flux:label>

            <flux:input type="date" wire:model="endDate" />
            <flux:error name="endDate" />
        </flux:field>

        <flux:button wire:click="applyFilters" variant="primary">
            {{ __('messages.analytics.apply_filter') }}
        </flux:button>
    </div>

    {{-- Kartu Statistik --}}
    <div class="grid gap-4 md:grid-cols-3">
        <flux:card>
            <div class="text-sm text-gray-500">
                {{ __('messages.analytics.total_users') }}
            </div>

            <div class="mt-2 text-3xl font-semibold">
                {{ number_format($this->totalUsers()) }}
            </div>
        </flux:card>

        <flux:card>
            <div class="text-sm text-gray-500">
                {{ __('messages.analytics.active_users') }}
            </div>

            <div class="mt-2 text-3xl font-semibold">
                {{ number_format($this->activeUsers()) }}
            </div>
        </flux:card>

        <flux:card>
            <div class="text-sm text-gray-500">
                {{ __('messages.analytics.total_loans') }}
            </div>

            <div class="mt-2 text-3xl font-semibold">
                {{ number_format($this->totalLoans()) }}
            </div>
        </flux:card>
    </div>

    {{-- Statistik Peminjaman Pengguna --}}
    <flux:card class="space-y-4">
        <div>
            <flux:heading size="lg">
                {{ __('messages.analytics.user_history_title') }}
            </flux:heading>

            <flux:text>
                {{ __('messages.analytics.user_history_description') }}
            </flux:text>
        </div>

        @php($users = $this->userLoanStats())

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-left">
                        <th class="px-4 py-3">
                            {{ __('messages.analytics.user_name') }}
                        </th>

                        <th class="px-4 py-3">
                            {{ __('messages.analytics.email') }}
                        </th>

                        <th class="px-4 py-3 text-center">
                            {{ __('messages.analytics.loan_count') }}
                        </th>

                        <th class="px-4 py-3">
                            {{ __('messages.analytics.last_loan') }}
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($users as $user)
                        <tr wire:key="user-stat-{{ $user->id }}" class="border-b">
                            <td class="px-4 py-3 font-medium">
                                {{ $user->name }}
                            </td>

                            <td class="px-4 py-3">
                                {{ $user->email }}
                            </td>

                            <td class="px-4 py-3 text-center">
                                {{ number_format($user->loan_count) }}
                            </td>

                            <td class="px-4 py-3">
                                {{ $user->last_loan_date
                                    ? \Illuminate\Support\Carbon::parse($user->last_loan_date)->format('d/m/Y')
                                    : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-6 text-center text-gray-500">
                                {{ __('messages.analytics.no_user_data') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination Pengguna --}}
        <div>
            {{ $users->links() }}
        </div>
    </flux:card>

    {{-- Buku Paling Sering Dipinjam --}}
    <flux:card class="space-y-4">
        <div>
            <flux:heading size="lg">
                {{ __('messages.analytics.popular_books_title') }}
            </flux:heading>

            <flux:text>
                {{ __('messages.analytics.popular_books_description') }}
            </flux:text>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-left">
                        <th class="px-4 py-3">
                            {{ __('messages.analytics.rank') }}
                        </th>

                        <th class="px-4 py-3">
                            {{ __('messages.analytics.book_title') }}
                        </th>

                        <th class="px-4 py-3">
                            {{ __('messages.analytics.author') }}
                        </th>

                        <th class="px-4 py-3 text-center">
                            {{ __('messages.analytics.loan_count') }}
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($this->popularBooks() as $index => $book)
                        <tr wire:key="popular-book-{{ $book->id }}" class="border-b">
                            <td class="px-4 py-3">
                                {{ $index + 1 }}
                            </td>

                            <td class="px-4 py-3 font-medium">
                                {{ $book->title }}
                            </td>

                            <td class="px-4 py-3">
                                {{ $book->author }}
                            </td>

                            <td class="px-4 py-3 text-center">
                                {{ number_format($book->loan_count) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-6 text-center text-gray-500">
                                {{ __('messages.analytics.no_book_data') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </flux:card>
</div>
