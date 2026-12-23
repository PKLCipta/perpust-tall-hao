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

new class extends Component {
    use WithPagination;

    public string $startDate;
    public string $endDate;

    public string $userSortBy = 'loan_count';
    public string $userSortDirection = 'desc';

    public string $bookSortBy = 'loan_count';
    public string $bookSortDirection = 'desc';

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
        unset($this->userLoanStats, $this->popularBooks, $this->activeUsers, $this->totalLoans);
    }

    /**
     * Mengatur sorting statistik pengguna.
     */
    public function sortUsers(string $column, string $direction): void
    {
        $allowedColumns = [
            'name',
            'email',
            'loan_count',
            'last_loan_date',
        ];

        if (
            ! in_array($column, $allowedColumns, true) ||
            ! in_array($direction, ['asc', 'desc'], true)
        ) {
            return;
        }

        $this->userSortBy = $column;
        $this->userSortDirection = $direction;

        $this->resetPage();
        unset($this->userLoanStats);
    }

    /**
     * Mengatur sorting buku populer.
     */
    public function sortBooks(string $column, string $direction): void
    {
        $allowedColumns = [
            'title',
            'author',
            'loan_count',
        ];

        if (
            ! in_array($column, $allowedColumns, true) ||
            ! in_array($direction, ['asc', 'desc'], true)
        ) {
            return;
        }

        $this->bookSortBy = $column;
        $this->bookSortDirection = $direction;

        unset($this->popularBooks);
    }

    public function userSortDirectionFor(string $column): string
    {
        return $this->userSortBy === $column
            ? $this->userSortDirection
            : 'default';
    }

    public function bookSortDirectionFor(string $column): string
    {
        return $this->bookSortBy === $column
            ? $this->bookSortDirection
            : 'default';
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

    /**
     * Statistik peminjaman pengguna.
     */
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
            ->where('users.role', 'peminjam')
            ->leftJoinSub($periodLoans, 'period_loans', function ($join) {
                $join->on('users.id', '=', 'period_loans.user_id');
            })
            ->leftJoinSub($lastLoans, 'last_loans', function ($join) {
                $join->on('users.id', '=', 'last_loans.user_id');
            })
            ->select('users.*')
            ->selectRaw('COALESCE(period_loans.loan_count, 0) as loan_count')
            ->addSelect('last_loans.last_loan_date')
            ->orderBy($this->userSortBy, $this->userSortDirection)
            ->orderBy('users.id', 'desc')
            ->paginate(10);
    }

    /**
     * Daftar buku paling sering dipinjam.
     */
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
            ->orderBy($this->bookSortBy, $this->bookSortDirection)
            ->orderBy('books.id', 'desc')
            ->limit(10)
            ->get();
    }
};
?>

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.analytics.title') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.analytics.description') }}
        </flux:text>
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
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="lg">
                {{ __('messages.analytics.user_history_title') }}
            </flux:heading>

            <flux:text class="mt-1">
                {{ __('messages.analytics.user_history_description') }}
            </flux:text>
        </div>

        @php($users = $this->userLoanStats())

        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column style="padding-left:1.5rem;">
                        {{ __('messages.common.number') }}
                    </flux:table.column>

                    @foreach ([
                        'name' => __('messages.analytics.user_name'),
                        'email' => __('messages.analytics.email'),
                        'loan_count' => __('messages.analytics.loan_count'),
                        'last_loan_date' => __('messages.analytics.last_loan'),
                    ] as $column => $label)
                        <flux:table.column :style="$loop->last ? 'padding-right:1.5rem;' : null">
                            <div class="flex items-center gap-2">
                                <span>{{ $label }}</span>

                                <span class="inline-flex flex-col leading-none">
                                    <button
                                        type="button"
                                        wire:click="sortUsers('{{ $column }}', 'asc')"
                                        title="Ascending"
                                        aria-label="Ascending"
                                        class="{{ $this->userSortDirectionFor($column) === 'asc'
                                            ? 'text-blue-600'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' }}"
                                    >
                                        <flux:icon name="chevron-up" class="size-3" />
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="sortUsers('{{ $column }}', 'desc')"
                                        title="Descending"
                                        aria-label="Descending"
                                        class="{{ $this->userSortDirectionFor($column) === 'desc'
                                            ? 'text-blue-600'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' }}"
                                    >
                                        <flux:icon name="chevron-down" class="size-3" />
                                    </button>
                                </span>
                            </div>
                        </flux:table.column>
                    @endforeach
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($users as $user)
                        <flux:table.row :key="'user-stat-' . $user->id">
                            <flux:table.cell style="padding-left:1.5rem;">
                                {{ $users->firstItem() + $loop->index }}
                            </flux:table.cell>

                            <flux:table.cell>
                                <div class="font-medium">
                                    {{ $user->name }}
                                </div>
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $user->email }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ number_format($user->loan_count) }}
                            </flux:table.cell>

                            <flux:table.cell style="padding-right:1.5rem;">
                                {{ $user->last_loan_date
                                    ? \Illuminate\Support\Carbon::parse($user->last_loan_date)->format('d/m/Y')
                                    : '-' }}
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="text-center">
                                {{ __('messages.analytics.no_user_data') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        {{-- Pagination Pengguna --}}
        <div class="flex justify-end">
            {{ $users->links() }}
        </div>
    </div>

    {{-- Buku Paling Sering Dipinjam --}}
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="lg">
                {{ __('messages.analytics.popular_books_title') }}
            </flux:heading>

            <flux:text class="mt-1">
                {{ __('messages.analytics.popular_books_description') }}
            </flux:text>
        </div>

        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column style="padding-left:1.5rem;">
                        {{ __('messages.analytics.rank') }}
                    </flux:table.column>

                    @foreach ([
                        'title' => __('messages.analytics.book_title'),
                        'author' => __('messages.analytics.author'),
                        'loan_count' => __('messages.analytics.loan_count'),
                    ] as $column => $label)
                        <flux:table.column :style="$loop->last ? 'padding-right:1.5rem;' : null">
                            <div class="flex items-center gap-2">
                                <span>{{ $label }}</span>

                                <span class="inline-flex flex-col leading-none">
                                    <button
                                        type="button"
                                        wire:click="sortBooks('{{ $column }}', 'asc')"
                                        title="Ascending"
                                        aria-label="Ascending"
                                        class="{{ $this->bookSortDirectionFor($column) === 'asc'
                                            ? 'text-blue-600'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' }}"
                                    >
                                        <flux:icon name="chevron-up" class="size-3" />
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="sortBooks('{{ $column }}', 'desc')"
                                        title="Descending"
                                        aria-label="Descending"
                                        class="{{ $this->bookSortDirectionFor($column) === 'desc'
                                            ? 'text-blue-600'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' }}"
                                    >
                                        <flux:icon name="chevron-down" class="size-3" />
                                    </button>
                                </span>
                            </div>
                        </flux:table.column>
                    @endforeach
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->popularBooks() as $index => $book)
                        <flux:table.row :key="'popular-book-' . $book->id">
                            <flux:table.cell style="padding-left:1.5rem;">
                                {{ $index + 1 }}
                            </flux:table.cell>

                            <flux:table.cell>
                                <div class="font-medium">
                                    {{ $book->title }}
                                </div>
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $book->author }}
                            </flux:table.cell>

                            <flux:table.cell style="padding-right:1.5rem;">
                                {{ number_format($book->loan_count) }}
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="text-center">
                                {{ __('messages.analytics.no_book_data') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    </div>

</div>