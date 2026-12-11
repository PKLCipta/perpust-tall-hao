<?php

use App\Models\Loan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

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
                ->with('book.category')
                ->where('user_id', auth()->id())
                ->when($this->search !== '', function ($query) {
                    $query->whereHas('book', function ($bookQuery) {
                        $bookQuery->where(
                            'title',
                            'like',
                            '%' . $this->search . '%'
                        );
                    });
                })
                ->when($this->statusFilter !== '', function ($query) {
                    $query->where('status', $this->statusFilter);
                })
                ->latest()
                ->orderBy('id')
                ->paginate(10),
        ];
    }

    /**
     * Membatalkan pengajuan peminjaman yang belum disetujui.
     */
    public function cancelLoan(int $id): void
    {
        DB::transaction(function () use ($id) {
            $user = auth()->user();

            $loan = Loan::query()
                ->whereKey($id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($loan->status !== 'pending') {
                throw ValidationException::withMessages([
                    'loan' => __('messages.cancel_loan_invalid'),
                ]);
            }

            $loan->update([
                'status' => 'cancelled',
            ]);

            activity()
                ->causedBy($user)
                ->performedOn($loan)
                ->event('cancelled')
                ->log(
                    $user->name . ' membatalkan peminjaman buku "' .
                    ($loan->book?->title ?? __('messages.book_not_found')) .
                    '"'
                );
        });

        session()->flash(
            'success',
            __('messages.cancel_loan_success')
        );
    }

    /**
     * Mengajukan pengembalian buku kepada petugas.
     */
    public function requestReturn(int $id): void
    {
        DB::transaction(function () use ($id) {
            $user = auth()->user();

            $loan = Loan::query()
                ->whereKey($id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($loan->status !== 'approved') {
                throw ValidationException::withMessages([
                    'loan' => __('messages.return_request_invalid'),
                ]);
            }

            $loan->update([
                'status' => 'return_requested',
            ]);

            activity()
                ->causedBy($user)
                ->performedOn($loan)
                ->event('return_requested')
                ->log(
                    $user->name . ' mengajukan pengembalian buku "' .
                    ($loan->book?->title ?? __('messages.book_not_found')) .
                    '"'
                );
        });

        session()->flash(
            'success',
            __('messages.request_return_success')
        );
    }
};
?>

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.my_loans') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.my_loans_description') }}
        </flux:text>
    </div>

    {{-- Notifikasi sukses --}}
    @if (session('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    {{-- Notifikasi error --}}
    @error('loan')
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ $message }}
        </flux:callout>
    @enderror

    {{-- Search dan Filter --}}
    <div class="flex flex-wrap items-center justify-between gap-3">

        <div class="flex flex-wrap items-center gap-3">

            {{-- Pencarian --}}
            <div class="w-72 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.search_book_title')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            {{-- Filter Status --}}
            <div class="w-56 max-w-full">
                <flux:select wire:model.live="statusFilter">

                    <flux:select.option value="">
                        {{ __('messages.all_statuses') }}
                    </flux:select.option>

                    <flux:select.option value="pending">
                        {{ __('messages.pending_approval') }}
                    </flux:select.option>

                    <flux:select.option value="approved">
                        {{ __('messages.currently_borrowed') }}
                    </flux:select.option>

                    <flux:select.option value="rejected">
                        {{ __('messages.rejected') }}
                    </flux:select.option>

                    <flux:select.option value="cancelled">
                        {{ __('messages.cancelled') }}
                    </flux:select.option>

                    <flux:select.option value="return_requested">
                        {{ __('messages.waiting_verification') }}
                    </flux:select.option>

                    <flux:select.option value="returned">
                        {{ __('messages.returned') }}
                    </flux:select.option>

                </flux:select>
            </div>

        </div>
    </div>

    {{-- Tabel Peminjaman --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">

        <flux:table>

            <flux:table.columns>

                <flux:table.column style="padding-left: 1.5rem;">
                    {{ __('messages.number') }}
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
                    {{ __('messages.return_date') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.fine') }}
                </flux:table.column>

                {{-- Gunakan status_label karena messages.status adalah array --}}
                <flux:table.column>
                    {{ __('messages.status_label') }}
                </flux:table.column>

                <flux:table.column
                    align="end"
                    style="padding-right: 1.5rem;"
                >
                    {{ __('messages.loan_action') }}
                </flux:table.column>

            </flux:table.columns>

            <flux:table.rows>

                @forelse ($loans as $loan)

                    @php
                        $status = [
                            'pending' => [
                                __('messages.pending_approval'),
                                'amber',
                            ],
                            'approved' => [
                                __('messages.currently_borrowed'),
                                'green',
                            ],
                            'rejected' => [
                                __('messages.rejected'),
                                'red',
                            ],
                            'cancelled' => [
                                __('messages.cancelled'),
                                'zinc',
                            ],
                            'return_requested' => [
                                __('messages.waiting_verification'),
                                'amber',
                            ],
                            'returned' => [
                                __('messages.returned'),
                                'blue',
                            ],
                        ][$loan->status] ?? [
                            __('messages.unknown'),
                            'zinc',
                        ];
                    @endphp

                    <flux:table.row :key="$loan->id">

                        {{-- Nomor --}}
                        <flux:table.cell style="padding-left: 1.5rem;">
                            {{ $loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        {{-- Judul Buku --}}
                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $loan->book?->title ?? __('messages.book_not_found') }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $loan->book?->author ?? '-' }}
                            </div>
                        </flux:table.cell>

                        {{-- Jumlah --}}
                        <flux:table.cell>
                            {{ $loan->quantity }}
                        </flux:table.cell>

                        {{-- Tanggal Pinjam --}}
                        <flux:table.cell>
                            {{ $loan->loan_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        {{-- Batas Kembali --}}
                        <flux:table.cell>
                            {{ $loan->due_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        {{-- Tanggal Kembali --}}
                        <flux:table.cell>
                            {{ $loan->return_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        {{-- Denda --}}
                        <flux:table.cell>
                            Rp{{ number_format($loan->fine_amount ?? 0, 0, ',', '.') }}
                        </flux:table.cell>

                        {{-- Status --}}
                        <flux:table.cell>
                            <flux:badge
                                size="sm"
                                :color="$status[1]"
                            >
                                {{ $status[0] }}
                            </flux:badge>
                        </flux:table.cell>

                        {{-- Aksi --}}
                        <flux:table.cell
                            align="end"
                            style="padding-right: 1.5rem;"
                        >
                            <div class="flex flex-wrap items-center justify-end gap-2">

                                @if ($loan->status === 'pending')

                                    {{-- Batalkan Peminjaman --}}
                                    <flux:button
                                        size="sm"
                                        variant="danger"
                                        wire:click="cancelLoan({{ $loan->id }})"
                                        wire:confirm="{{ __('messages.cancel_loan_confirmation') }}"
                                    >
                                        {{ __('messages.cancel_loan') }}
                                    </flux:button>

                                @elseif ($loan->status === 'approved')

                                    {{-- Ajukan Pengembalian --}}
                                    <flux:button
                                        size="sm"
                                        variant="primary"
                                        wire:click="requestReturn({{ $loan->id }})"
                                        wire:confirm="{{ __('messages.request_return_confirmation') }}"
                                    >
                                        {{ __('messages.request_return') }}
                                    </flux:button>

                                @elseif ($loan->status === 'return_requested')

                                    <span class="text-sm text-amber-600">
                                        {{ __('messages.waiting_for_staff') }}
                                    </span>

                                @else

                                    <span class="text-sm text-zinc-500">
                                        -
                                    </span>

                                @endif

                            </div>
                        </flux:table.cell>

                    </flux:table.row>

                @empty

                    {{-- Data Kosong --}}
                    <flux:table.row>
                        <flux:table.cell
                            colspan="9"
                            class="py-8 text-center"
                        >
                            <flux:icon.book-open class="mx-auto size-10 text-zinc-400" />

                            <flux:heading size="lg" class="mt-3">
                                {{ __('messages.no_loans_yet') }}
                            </flux:heading>

                            <flux:text class="mt-1">
                                {{ __('messages.no_loans_description') }}
                            </flux:text>
                        </flux:table.cell>
                    </flux:table.row>

                @endforelse

            </flux:table.rows>

        </flux:table>

    </div>

    {{-- Pagination --}}
    <div class="flex flex-wrap items-center justify-between gap-3">

        <flux:text size="sm">

            @if ($loans->total() > 0)

                {{ __('messages.showing') }}
                {{ $loans->firstItem() }} - {{ $loans->lastItem() }}
                {{ __('messages.from') }}
                {{ $loans->total() }}
                {{ __('messages.loan_count') }}

            @else

                {{ __('messages.no_loan_records') }}

            @endif

        </flux:text>

        <div>
            {{ $loans->links() }}
        </div>

    </div>

</div>