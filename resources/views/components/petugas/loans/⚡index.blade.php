
<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public bool $showCreateModal = false;

    public ?int $borrowerId = null;

    public ?int $bookId = null;

    public int $quantity = 1;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->reset(['borrowerId', 'bookId', 'quantity']);

        $this->quantity = 1;
        $this->showCreateModal = true;
    }

    public function with(): array
    {
        $availableItems = fn ($query) => $query->where(
            'status',
            BookItem::STATUS_AVAILABLE
        );

        return [
            'loans' => Loan::query()
                ->with(['user', 'book.category'])
                ->when($this->search, function ($query) {
                    $query->where(function ($q) {
                        $q->whereHas('user', function ($userQuery) {
                            $userQuery->where(
                                'name',
                                'like',
                                "%{$this->search}%"
                            )->orWhere(
                                'email',
                                'like',
                                "%{$this->search}%"
                            );
                        })->orWhereHas('book', function ($bookQuery) {
                            $bookQuery->where(
                                'title',
                                'like',
                                "%{$this->search}%"
                            );
                        });
                    });
                })
                ->when(
                    $this->statusFilter,
                    fn ($query) => $query->where(
                        'status',
                        $this->statusFilter
                    )
                )
                ->latest()
                ->paginate(10),

            'borrowers' => $this->showCreateModal
                ? User::query()
                    ->where('role', 'peminjam')
                    ->orderBy('name')
                    ->get(['id', 'name', 'email'])
                : collect(),

            'books' => $this->showCreateModal
                ? Book::query()
                    ->whereHas('items', $availableItems)
                    ->withCount([
                        'items as available_items_count' => $availableItems,
                    ])
                    ->orderBy('title')
                    ->get()
                : collect(),
        ];
    }

    /**
     * Menjalankan operasi dalam transaksi.
     * ValidationException diteruskan ke form, error lain dicatat ke log.
     */
    private function transact(
        callable $callback,
        string $errorLog,
        array $context = []
    ): bool {
        try {
            DB::transaction($callback);

            return true;
        } catch (\Throwable $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            Log::error($errorLog, $context + [
                'user_id' => auth()->id(),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            session()->flash(
                'error',
                __('messages.loan_operation_failed')
            );

            return false;
        }
    }

    /**
     * Mengambil dan mengunci item buku yang tersedia.
     *
     * @return Collection<int, BookItem>
     */
    private function lockAvailableItems(
        Book $book,
        int $quantity,
        string $errorKey
    ): Collection {
        $items = BookItem::query()
            ->where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->orderBy('id')
            ->lockForUpdate()
            ->limit($quantity)
            ->get();

        if ($items->count() < $quantity) {
            throw ValidationException::withMessages([
                $errorKey => __('messages.insufficient_book_stock'),
            ]);
        }

        return $items;
    }

    /**
     * Menandai item buku sebagai dipinjam dan menautkannya ke peminjaman.
     *
     * @param Collection<int, BookItem> $bookItems
     */
    private function markBorrowed(
        Loan $loan,
        Collection $bookItems
    ): void {
        foreach ($bookItems as $bookItem) {
            $bookItem->update([
                'status' => BookItem::STATUS_BORROWED,
            ]);

            LoanItem::create([
                'loan_id' => $loan->id,
                'book_item_id' => $bookItem->id,
            ]);
        }
    }

    /**
     * Mencatat peminjaman langsung oleh petugas.
     */
    public function createLoan(): void
    {
        $validated = $this->validate([
            'borrowerId' => [
                'required',
                'integer',
                'exists:users,id',
            ],
            'bookId' => [
                'required',
                'integer',
                'exists:books,id',
            ],
            'quantity' => [
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $saved = $this->transact(function () use ($validated) {
            $borrower = User::query()
                ->whereKey($validated['borrowerId'])
                ->where('role', 'peminjam')
                ->lockForUpdate()
                ->first();

            if (! $borrower) {
                throw ValidationException::withMessages([
                    'borrowerId' => 'Akun yang dipilih bukan akun peminjam.',
                ]);
            }

            $book = Book::query()
                ->whereKey($validated['bookId'])
                ->lockForUpdate()
                ->firstOrFail();

            $bookItems = $this->lockAvailableItems(
                $book,
                $validated['quantity'],
                'quantity'
            );

            $loan = Loan::create([
                'user_id' => $borrower->id,
                'book_id' => $book->id,
                'quantity' => $validated['quantity'],
                'loan_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
                'status' => 'approved',
                'fine_amount' => 0,
                'is_staff_input' => true,
            ]);

            $this->markBorrowed($loan, $bookItems);

            activity()
                ->causedBy(auth()->user())
                ->performedOn($loan)
                ->event('created')
                ->withProperties([
                    'borrower' => $borrower->name,
                    'book_title' => $book->title,
                    'quantity' => $validated['quantity'],
                    'input_by_staff' => true,
                ])
                ->log(
                    auth()->user()->name
                    ." mencatat peminjaman buku \"{$book->title}\""
                    ." atas nama {$borrower->name}"
                );
        }, 'Gagal mencatat peminjaman oleh petugas.');

        if ($saved) {
            $this->reset([
                'borrowerId',
                'bookId',
                'quantity',
                'showCreateModal',
            ]);

            $this->quantity = 1;

            session()->flash(
                'success',
                'Peminjaman berhasil dicatat.'
            );
        }
    }

    /**
     * Menyetujui peminjaman biasa.
     */
    public function approve(int $id): void
    {
        $approved = $this->transact(function () use ($id) {
            $loan = Loan::with(['user', 'book'])
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($loan->status !== 'pending') {
                throw ValidationException::withMessages([
                    'approval' => __('messages.loan_already_processed'),
                ]);
            }

            $book = Book::whereKey($loan->book_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->markBorrowed(
                $loan,
                $this->lockAvailableItems(
                    $book,
                    $loan->quantity,
                    'approval'
                )
            );

            $loan->update([
                'status' => 'approved',
                'loan_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
            ]);

            activity()
                ->causedBy(auth()->user())
                ->performedOn($loan)
                ->event('approved')
                ->log(
                    auth()->user()->name
                    ." menyetujui peminjaman buku \"{$book->title}\""
                    ." oleh {$loan->user->name}"
                );
        }, 'Gagal menyetujui peminjaman.', [
            'loan_id' => $id,
        ]);

        if ($approved) {
            session()->flash(
                'success',
                __('messages.loan_approved_success')
            );
        }
    }

    /**
     * Menolak peminjaman.
     */
    public function reject(int $id): void
    {
        $rejected = $this->transact(function () use ($id) {
            $loan = Loan::with(['user', 'book'])
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($loan->status !== 'pending') {
                throw ValidationException::withMessages([
                    'rejection' => __('messages.loan_already_processed'),
                ]);
            }

            $loan->update([
                'status' => 'rejected',
            ]);

            activity()
                ->causedBy(auth()->user())
                ->performedOn($loan)
                ->event('rejected')
                ->log(
                    auth()->user()->name
                    ." menolak peminjaman buku \"{$loan->book->title}\""
                    ." oleh {$loan->user->name}"
                );
        }, 'Gagal menolak peminjaman.', [
            'loan_id' => $id,
        ]);

        if ($rejected) {
            session()->flash(
                'success',
                __('messages.loan_rejected_success')
            );
        }
    }

    /**
     * Mengonfirmasi pengembalian buku.
     *
     * Peminjaman biasa hanya dapat dikembalikan jika return_requested.
     * Peminjaman yang dicatat petugas dapat dikembalikan langsung
     * ketika statusnya approved.
     */
    public function returnBook(int $id): void
    {
        $returned = $this->transact(function () use ($id) {
            $loan = Loan::with(['user', 'book'])
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $isStaffInputReturn = $loan->is_staff_input
                && $loan->status === 'approved';

            $isRegularReturn = $loan->status === 'return_requested';

            if (
                (! $isStaffInputReturn && ! $isRegularReturn)
                || ! $loan->due_date
            ) {
                throw ValidationException::withMessages([
                    'return' => __('messages.invalid_return_request'),
                ]);
            }

            $today = now()->startOfDay();
            $dueDate = $loan->due_date->copy()->startOfDay();

            $lateDays = max(
                0,
                (int) $dueDate->diffInDays($today, false)
            );

            $fineAmount = $lateDays * 2000;

            $loanItems = LoanItem::query()
                ->where('loan_id', $loan->id)
                ->with('bookItem')
                ->lockForUpdate()
                ->get();

            $itemsInvalid = $loanItems->count() !== $loan->quantity
                || $loanItems->contains(
                    fn ($item) => ! $item->bookItem
                        || $item->bookItem->status !== BookItem::STATUS_BORROWED
                );

            if ($itemsInvalid) {
                throw ValidationException::withMessages([
                    'return' => __('messages.invalid_return_request'),
                ]);
            }

            foreach ($loanItems as $loanItem) {
                $loanItem->bookItem->update([
                    'status' => BookItem::STATUS_AVAILABLE,
                ]);

                $loanItem->update([
                    'returned_at' => now(),
                ]);
            }

            $loan->update([
                'status' => 'returned',
                'return_date' => $today->toDateString(),
                'fine_amount' => $fineAmount,
            ]);

            activity()
                ->causedBy(auth()->user())
                ->performedOn($loan)
                ->event('returned')
                ->withProperties([
                    'book_title' => $loan->book->title,
                    'borrower' => $loan->user->name,
                    'fine_amount' => $fineAmount,
                    'is_staff_input' => $loan->is_staff_input,
                ])
                ->log(
                    auth()->user()->name
                    ." mengonfirmasi pengembalian buku"
                    ." \"{$loan->book->title}\""
                    ." dari {$loan->user->name}."
                    ." Denda: Rp"
                    .number_format($fineAmount, 0, ',', '.')
                );
        }, 'Gagal mengonfirmasi pengembalian buku.', [
            'loan_id' => $id,
        ]);

        if ($returned) {
            session()->flash(
                'success',
                __('messages.return_confirmed_success')
            );
        }
    }
};
?>

@php
    // Label dan warna badge status peminjaman.
    $statusBadges = [
        'pending' => [__('messages.status_waiting'), 'amber'],
        'approved' => [__('messages.status_approved'), 'green'],
        'rejected' => [__('messages.status_rejected'), 'red'],
        'returned' => [__('messages.status_returned'), 'blue'],
        'return_requested' => [
            __('messages.status_return_verification'),
            'yellow',
        ],
    ];
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div>
            <flux:heading size="xl">
                {{ __('messages.loan_data') }}
            </flux:heading>

            <flux:text class="mt-1">
                {{ __('messages.manage_loans_description') }}
            </flux:text>
        </div>

        <flux:button
            variant="primary"
            icon="plus"
            wire:click="openCreateModal"
        >
            Catat Peminjaman
        </flux:button>
    </div>

    {{-- Notifikasi --}}
    @if (session('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    @if (session('error'))
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ session('error') }}
        </flux:callout>
    @endif

    @foreach (['approval', 'rejection', 'return'] as $errorKey)
        @error($errorKey)
            <flux:callout variant="danger" icon="exclamation-circle">
                {{ $message }}
            </flux:callout>
        @enderror
    @endforeach

    {{-- Modal Input Peminjaman --}}
    <flux:modal wire:model="showCreateModal" class="md:w-[500px]">
        <form wire:submit="createLoan" class="space-y-6">

            <div>
                <flux:heading size="lg">
                    Catat Peminjaman
                </flux:heading>

                <flux:text class="mt-1">
                    Masukkan data peminjaman atas nama peminjam.
                </flux:text>
            </div>

            {{-- Pilih Peminjam --}}
            <flux:field>
                <flux:label>
                    {{ __('messages.borrower') }}
                </flux:label>

                <flux:select
                    wire:model="borrowerId"
                    placeholder="Pilih akun peminjam"
                >
                    @foreach ($borrowers as $borrower)
                        <flux:select.option value="{{ $borrower->id }}">
                            {{ $borrower->name }} ({{ $borrower->email }})
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:error name="borrowerId" />
            </flux:field>

            {{-- Pilih Buku --}}
            <flux:field>
                <flux:label>
                    {{ __('messages.book_title') }}
                </flux:label>

                <flux:select
                    wire:model="bookId"
                    placeholder="Pilih buku"
                >
                    @foreach ($books as $book)
                        <flux:select.option value="{{ $book->id }}">
                            {{ $book->title }}
                            (Tersedia: {{ $book->available_items_count }})
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:error name="bookId" />
            </flux:field>

            {{-- Jumlah --}}
            <flux:field>
                <flux:label>
                    {{ __('messages.quantity') }}
                </flux:label>

                <flux:input
                    type="number"
                    wire:model="quantity"
                    min="1"
                />

                <flux:error name="quantity" />
            </flux:field>

            <flux:callout variant="info" icon="information-circle">
                Peminjaman akan langsung disetujui. Batas pengembalian
                adalah 14 hari sejak tanggal peminjaman.
            </flux:callout>

            {{-- Tombol --}}
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">
                        Batal
                    </flux:button>
                </flux:modal.close>

                <flux:button
                    type="submit"
                    variant="primary"
                    wire:loading.attr="disabled"
                    wire:target="createLoan"
                >
                    <span wire:loading.remove wire:target="createLoan">
                        Simpan Peminjaman
                    </span>

                    <span wire:loading wire:target="createLoan">
                        Menyimpan...
                    </span>
                </flux:button>
            </div>

        </form>
    </flux:modal>

    {{-- Toolbar --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-3 flex-wrap">

            <div class="w-80 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.search_borrower_book')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div class="w-56 max-w-full">
                <flux:select wire:model.live="statusFilter">
                    <flux:select.option value="">
                        {{ __('messages.all_statuses') }}
                    </flux:select.option>

                    @foreach (
                        [
                            'pending',
                            'approved',
                            'rejected',
                            'returned',
                            'return_requested',
                        ] as $value
                    )
                        <flux:select.option value="{{ $value }}">
                            {{ __("messages.status_{$value}") }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

        </div>
    </div>

    {{-- Tabel Peminjaman --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>
            <flux:table.columns>
                <flux:table.column style="padding-left:1.5rem;">
                    {{ __('messages.number') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.borrower') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.book_title') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.quantity') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.loan_date') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.due_date') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.status_label') }}
                </flux:table.column>

                <flux:table.column
                    align="end"
                    style="padding-right:1.5rem;"
                >
                    {{ __('messages.actions') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($loans as $loan)
                    @php
                        $status = $statusBadges[$loan->status]
                            ?? [__('messages.status_unknown'), 'zinc'];
                    @endphp

                    <flux:table.row :key="$loan->id">

                        <flux:table.cell style="padding-left:1.5rem;">
                            {{ $loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $loan->user->name }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $loan->user->email }}
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->book->title }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->quantity }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->loan_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->due_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex flex-col items-start gap-1">
                                <flux:badge
                                    size="sm"
                                    :color="$status[1]"
                                >
                                    {{ $status[0] }}
                                </flux:badge>

                                @if ($loan->is_staff_input)
                                    <flux:badge size="sm" color="zinc">
                                        Input Petugas
                                    </flux:badge>
                                @endif
                            </div>
                        </flux:table.cell>

                        {{-- Aksi --}}
                        <flux:table.cell
                            align="end"
                            style="padding-right:1.5rem;"
                        >
                            <div class="flex flex-wrap items-center justify-end gap-2">

                                @if ($loan->status === 'pending')
                                    <flux:button
                                        size="sm"
                                        variant="primary"
                                        wire:click="approve({{ $loan->id }})"
                                        wire:confirm="{{ __('messages.confirm_approve_loan') }}"
                                    >
                                        {{ __('messages.approve') }}
                                    </flux:button>

                                    <flux:button
                                        size="sm"
                                        variant="danger"
                                        wire:click="reject({{ $loan->id }})"
                                        wire:confirm="{{ __('messages.confirm_reject_loan') }}"
                                    >
                                        {{ __('messages.reject') }}
                                    </flux:button>

                                @elseif ($loan->status === 'return_requested')
                                    <flux:button
                                        size="sm"
                                        variant="filled"
                                        wire:click="returnBook({{ $loan->id }})"
                                        wire:confirm="{{ __('messages.confirm_return_book') }}"
                                    >
                                        {{ __('messages.return_book') }}
                                    </flux:button>

                                @elseif (
                                    $loan->is_staff_input
                                    && $loan->status === 'approved'
                                )
                                    <flux:button
                                        size="sm"
                                        variant="filled"
                                        wire:click="returnBook({{ $loan->id }})"
                                        wire:confirm="Apakah buku ini sudah dikembalikan?"
                                    >
                                        Kembali
                                    </flux:button>

                                @else
                                    <span class="text-sm text-zinc-500">
                                        -
                                    </span>
                                @endif

                            </div>
                        </flux:table.cell>

                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell
                            colspan="8"
                            style="text-align:center; padding:2rem;"
                        >
                            {{ __('messages.no_loan_data') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Pagination --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <flux:text size="sm">
            @if ($loans->total() > 0)
                {{ __('messages.showing') }}
                {{ $loans->firstItem() }} - {{ $loans->lastItem() }}
                {{ __('messages.of') }}
                {{ $loans->total() }}
                {{ __('messages.loan_records') }}
            @else
                {{ __('messages.no_data') }}
            @endif
        </flux:text>

        <div>
            {{ $loans->links() }}
        </div>
    </div>

</div>
