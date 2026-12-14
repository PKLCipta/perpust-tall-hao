
<?php

use App\Models\Loan;
use App\Models\Book;
use App\Models\BookItem;
use App\Models\LoanItem;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;


new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $statusFilter = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        return [
            'loans' => Loan::query()
                ->with(['user', 'book.category'])
                ->when($this->search, function ($query) {
                    $query->where(function ($q) {
                        $q->whereHas('user', function ($userQuery) {
                            $userQuery->where('name', 'like', '%' . $this->search . '%')
                                ->orWhere('email', 'like', '%' . $this->search . '%');
                        })
                        ->orWhereHas('book', function ($bookQuery) {
                            $bookQuery->where('title', 'like', '%' . $this->search . '%');
                        });
                    });
                })
                ->when($this->statusFilter, function ($query) {
                    $query->where('status', $this->statusFilter);
                })
                ->latest()
                ->paginate(10),
        ];
    }

    /**
     * Menyetujui peminjaman.
     */

public function approve(int $id): void
{
    DB::beginTransaction();

    try {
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

        $bookItems = BookItem::query()
            ->where('book_id', $book->id)
            ->where('status', BookItem::STATUS_AVAILABLE)
            ->orderBy('id')
            ->lockForUpdate()
            ->limit($loan->quantity)
            ->get();

        if ($bookItems->count() < $loan->quantity) {
            throw ValidationException::withMessages([
                'approval' => __('messages.insufficient_book_stock'),
            ]);
        }

        foreach ($bookItems as $bookItem) {
            $bookItem->update([
                'status' => BookItem::STATUS_BORROWED,
            ]);

            LoanItem::create([
                'loan_id' => $loan->id,
                'book_item_id' => $bookItem->id,
            ]);
        }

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
                auth()->user()->name . ' menyetujui peminjaman buku "' .
                $book->title . '" oleh ' . $loan->user->name
            );

        DB::commit();

        session()->flash('success', __('messages.loan_approved_success'));

    } catch (ValidationException $e) {
        DB::rollBack();

        throw $e;

    } catch (\Throwable $e) {
        DB::rollBack();

        Log::error('Gagal menyetujui peminjaman.', [
            'loan_id' => $id,
            'user_id' => auth()->id(),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        session()->flash('error', __('messages.loan_operation_failed'));
    }
}


    /**
     * Menolak peminjaman.
     */
    public function reject(int $id): void
    {
        DB::beginTransaction();

        try {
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
                    auth()->user()->name . ' menolak peminjaman buku "' .
                    $loan->book->title . '" oleh ' . $loan->user->name
                );

            DB::commit();

            session()->flash('success', __('messages.loan_rejected_success'));

        } catch (ValidationException $e) {
            DB::rollBack();

            throw $e;

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Gagal menolak peminjaman.', [
                'loan_id' => $id,
                'user_id' => auth()->id(),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            session()->flash('error', __('messages.loan_operation_failed'));
        }
    }

    /**
     * Mengonfirmasi pengembalian buku.
     */

public function returnBook(int $id): void
{
    DB::beginTransaction();

    try {
        $loan = Loan::with(['user', 'book'])
            ->whereKey($id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($loan->status !== 'return_requested') {
            throw ValidationException::withMessages([
                'return' => __('messages.invalid_return_request'),
            ]);
        }

        $today = now()->startOfDay();

        if (! $loan->due_date) {
            throw ValidationException::withMessages([
                'return' => __('messages.invalid_return_request'),
            ]);
        }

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

        if (
            $loanItems->count() !== $loan->quantity ||
            $loanItems->contains(
                fn ($item) => $item->bookItem->status !== BookItem::STATUS_BORROWED
            )
        ) {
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
            ])
            ->log(
                auth()->user()->name . ' mengonfirmasi pengembalian buku "' .
                $loan->book->title . '" dari ' . $loan->user->name .
                '. Denda: Rp' . number_format($fineAmount, 0, ',', '.')
            );

        DB::commit();

        session()->flash('success', __('messages.return_confirmed_success'));

    } catch (ValidationException $e) {
        DB::rollBack();

        throw $e;

    } catch (\Throwable $e) {
        DB::rollBack();

        Log::error('Gagal mengonfirmasi pengembalian buku.', [
            'loan_id' => $id,
            'user_id' => auth()->id(),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        session()->flash('error', __('messages.loan_operation_failed'));
    }
}

};
?>

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.loan_data') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.manage_loans_description') }}
        </flux:text>
    </div>

    {{-- Notifikasi sukses --}}
    @if (session('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    {{-- Notifikasi error --}}
    @error('approval')
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ $message }}
        </flux:callout>
    @enderror

    @error('rejection')
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ $message }}
        </flux:callout>
    @enderror

    @error('return')
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ $message }}
        </flux:callout>
    @enderror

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

                    <flux:select.option value="pending">
                        {{ __('messages.status_pending') }}
                    </flux:select.option>

                    <flux:select.option value="approved">
                        {{ __('messages.status_approved') }}
                    </flux:select.option>

                    <flux:select.option value="rejected">
                        {{ __('messages.status_rejected') }}
                    </flux:select.option>

                    <flux:select.option value="returned">
                        {{ __('messages.status_returned') }}
                    </flux:select.option>

                    <flux:select.option value="return_requested">
                        {{ __('messages.status_return_requested') }}
                    </flux:select.option>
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

                {{-- Perbaikan: gunakan status_label, bukan status --}}
                <flux:table.column>
                    {{ __('messages.status_label') }}
                </flux:table.column>

                <flux:table.column align="end" style="padding-right:1.5rem;">
                    {{ __('messages.actions') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($loans as $loan)
                    <flux:table.row :key="$loan->id">

                        {{-- Nomor --}}
                        <flux:table.cell style="padding-left:1.5rem;">
                            {{ $loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        {{-- Peminjam --}}
                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $loan->user->name }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $loan->user->email }}
                            </div>
                        </flux:table.cell>

                        {{-- Buku --}}
                        <flux:table.cell>
                            {{ $loan->book->title }}
                        </flux:table.cell>

                        {{-- Jumlah --}}
                        <flux:table.cell>
                            {{ $loan->quantity }}
                        </flux:table.cell>

                        {{-- Tanggal pinjam --}}
                        <flux:table.cell>
                            {{ $loan->loan_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        {{-- Batas pengembalian --}}
                        <flux:table.cell>
                            {{ $loan->due_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        {{-- Status --}}
                        <flux:table.cell>
                            @php
                                $status = [
                                    'pending' => [__('messages.status_waiting'), 'amber'],
                                    'approved' => [__('messages.status_approved'), 'green'],
                                    'rejected' => [__('messages.status_rejected'), 'red'],
                                    'returned' => [__('messages.status_returned'), 'blue'],
                                    'return_requested' => [__('messages.status_return_verification'), 'yellow'],
                                ][$loan->status] ?? [__('messages.status_unknown'), 'zinc'];
                            @endphp

                            <flux:badge size="sm" :color="$status[1]">
                                {{ $status[0] }}
                            </flux:badge>
                        </flux:table.cell>

                        {{-- Aksi --}}
                        <flux:table.cell align="end" style="padding-right:1.5rem;">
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

                                @else
                                    <span class="text-sm text-zinc-500">-</span>
                                @endif

                            </div>
                        </flux:table.cell>

                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="8" style="text-align:center; padding:2rem;">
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
                {{ $loans->firstItem() }} -
                {{ $loans->lastItem() }}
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
