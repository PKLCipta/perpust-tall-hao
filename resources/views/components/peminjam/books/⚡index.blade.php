
<?php

use App\Models\Book;
use App\Models\BookItem;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public string $barcodeSearch = '';

    public ?string $searchedBarcode = null;

    public bool $showBorrowModal = false;

    public ?int $selectedBookId = null;

    public ?int $selectedBookItemId = null;

    public int $quantity = 1;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function findBarcode(): void
    {
        $validated = $this->validate([
            'barcodeSearch' => ['required', 'string', 'max:255'],
        ]);

        $this->searchedBarcode = trim($validated['barcodeSearch']);
    }

    public function clearBarcodeSearch(): void
    {
        $this->resetValidation('barcodeSearch');
        $this->reset(['barcodeSearch', 'searchedBarcode']);
    }

    /**
     * Memeriksa apakah eksemplar sudah memiliki pengajuan aktif.
     */
    private function hasActiveBarcodeRequest(int $bookItemId): bool
    {
        return LoanItem::query()
            ->where('book_item_id', $bookItemId)
            ->whereHas('loan', fn ($query) => $query->whereIn(
                'status',
                ['pending', 'approved', 'return_requested']
            ))
            ->exists();
    }

    public function with(): array
    {
        $barcodeItem = $this->searchedBarcode
            ? BookItem::query()
                ->with('book.category')
                ->where('barcode', $this->searchedBarcode)
                ->whereHas('book', fn ($query) => $query->where('is_catalogued', true))
                ->first()
            : null;

        return [
            'books' => Book::query()
                ->where('is_catalogued', true)
                ->with('category')
                ->withCount([
                    'items as available_stock' => fn ($query) => $query
                        ->where('status', BookItem::STATUS_AVAILABLE),
                ])
                ->when($this->search !== '', function ($query) {
                    $query->where(function ($q) {
                        $q->where('title', 'like', "%{$this->search}%")
                            ->orWhere('author', 'like', "%{$this->search}%")
                            ->orWhere('publisher', 'like', "%{$this->search}%");
                    });
                })
                ->when($this->categoryFilter !== '', function ($query) {
                    $query->where('category_id', $this->categoryFilter);
                })
                ->orderBy('title')
                ->paginate(12),

            'categories' => Category::orderBy('name')->get(),

            'selectedBook' => $this->selectedBookId
                ? Book::query()
                    ->where('is_catalogued', true)
                    ->with('category')
                    ->withCount([
                        'items as available_stock' => fn ($query) => $query
                            ->where('status', BookItem::STATUS_AVAILABLE),
                    ])
                    ->find($this->selectedBookId)
                : null,

            'selectedBookItem' => $this->selectedBookItemId
                ? BookItem::query()
                    ->with('book')
                    ->find($this->selectedBookItemId)
                : null,

            'barcodeItem' => $barcodeItem,

            'barcodeAlreadyRequested' => $barcodeItem
                ? $this->hasActiveBarcodeRequest($barcodeItem->id)
                : false,
        ];
    }

    private function ensureBorrower(): bool
    {
        if (! auth()->check()) {
            $this->redirectRoute('login');

            return false;
        }

        abort_unless(auth()->user()->isPeminjam(), 403);

        return true;
    }

    /**
     * Membuka modal peminjaman.
     * Jika bookItemId diberikan, peminjaman menggunakan eksemplar barcode tertentu.
     */
    public function openBorrowModal(int $bookId, ?int $bookItemId = null): void
    {
        if (! $this->ensureBorrower()) {
            return;
        }

        $book = Book::query()
            ->where('is_catalogued', true)
            ->withCount([
                'items as available_stock' => fn ($query) => $query
                    ->where('status', BookItem::STATUS_AVAILABLE),
            ])
            ->findOrFail($bookId);

        if ($bookItemId !== null) {
            $bookItem = BookItem::query()
                ->whereKey($bookItemId)
                ->where('book_id', $book->id)
                ->where('status', BookItem::STATUS_AVAILABLE)
                ->first();

            if (! $bookItem || $this->hasActiveBarcodeRequest($bookItem->id)) {
                session()->flash('error', 'Eksemplar barcode tersebut sudah tidak tersedia untuk diajukan.');

                return;
            }

            $this->selectedBookItemId = $bookItem->id;
            $this->quantity = 1;
        } else {
            if ($book->available_stock < 1) {
                session()->flash('error', __('messages.stock_empty_message'));

                return;
            }

            $this->selectedBookItemId = null;
            $this->quantity = 1;
        }

        $this->selectedBookId = $book->id;

        $this->resetValidation();

        $this->showBorrowModal = true;
    }

    public function closeBorrowModal(): void
    {
        $this->showBorrowModal = false;

        $this->reset([
            'selectedBookId',
            'selectedBookItemId',
            'quantity',
        ]);

        $this->quantity = 1;

        $this->resetValidation();
    }

    /**
     * Mengajukan peminjaman buku.
     */
    public function borrow(): void
    {
        if (! $this->ensureBorrower()) {
            return;
        }

        $validated = $this->validate([
            'selectedBookId' => ['required', 'integer', 'exists:books,id'],
            'selectedBookItemId' => ['nullable', 'integer', 'exists:book_items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        if (
            $validated['selectedBookItemId'] !== null
            && $validated['quantity'] !== 1
        ) {
            throw ValidationException::withMessages([
                'quantity' => 'Peminjaman menggunakan barcode hanya berlaku untuk satu eksemplar.',
            ]);
        }

        $user = auth()->user();

        DB::transaction(function () use ($user, $validated) {
            $book = Book::query()
                ->whereKey($validated['selectedBookId'])
                ->where('is_catalogued', true)
                ->lockForUpdate()
                ->firstOrFail();

            $barcode = null;

            if ($validated['selectedBookItemId'] !== null) {
                // Kunci eksemplar yang barcode-nya dipilih.
                $bookItem = BookItem::query()
                    ->whereKey($validated['selectedBookItemId'])
                    ->where('book_id', $book->id)
                    ->where('status', BookItem::STATUS_AVAILABLE)
                    ->lockForUpdate()
                    ->first();

                if (! $bookItem) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Eksemplar dengan barcode tersebut sudah tidak tersedia.',
                    ]);
                }

                // Cegah pengajuan aktif menggunakan eksemplar yang sama.
                if ($this->hasActiveBarcodeRequest($bookItem->id)) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Eksemplar barcode tersebut sudah memiliki pengajuan aktif.',
                    ]);
                }

                $quantity = 1;
                $barcode = $bookItem->barcode;
            } else {
                // Peminjaman biasa melalui katalog.
                $availableStock = $book->items()
                    ->where('status', BookItem::STATUS_AVAILABLE)
                    ->count();

                if ($availableStock < 1) {
                    throw ValidationException::withMessages([
                        'quantity' => __('messages.stock_empty_message'),
                    ]);
                }

                if ($validated['quantity'] > $availableStock) {
                    throw ValidationException::withMessages([
                        'quantity' => __('messages.insufficient_stock'),
                    ]);
                }

                $quantity = $validated['quantity'];
            }

            $loan = Loan::create([
                'user_id' => $user->id,
                'book_id' => $book->id,
                'quantity' => $quantity,
                'loan_date' => now()->toDateString(),
                'due_date' => null,
                'return_date' => null,
                'status' => 'pending',
                'fine_amount' => 0,
            ]);

            // Simpan eksemplar yang diminta melalui barcode.
            // Status BookItem tetap available sampai disetujui petugas.
            if ($validated['selectedBookItemId'] !== null) {
                LoanItem::create([
                    'loan_id' => $loan->id,
                    'book_item_id' => $validated['selectedBookItemId'],
                ]);
            }

            activity()
                ->causedBy($user)
                ->performedOn($loan)
                ->event('borrow_requested')
                ->withProperties([
                    'book_title' => $book->title,
                    'quantity' => $quantity,
                    'barcode' => $barcode,
                ])
                ->log(
                    "{$user->name} mengajukan peminjaman buku \"{$book->title}\""
                    ." sebanyak {$quantity} eksemplar"
                );
        });

        $this->closeBorrowModal();

        session()->flash('success', __('messages.borrow_request_success'));
    }
};
?>

@php
    $barcodeStatus = [
        'available' => ['Tersedia', 'green'],
        'borrowed' => ['Dipinjam', 'amber'],
        'damaged' => ['Rusak', 'red'],
        'lost' => ['Hilang', 'zinc'],
    ];

    $barcodeCondition = [
        'new' => 'Baru',
        'good' => 'Baik',
        'lightly_damaged' => 'Rusak Ringan',
        'heavily_damaged' => 'Rusak Berat',
    ];
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.book_catalog') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.book_catalog_description') }}
        </flux:text>
    </div>

    {{-- Notifikasi sukses --}}
    @if (session('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    {{-- Notifikasi error --}}
    @if (session('error'))
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ session('error') }}
        </flux:callout>
    @endif

    {{-- Error peminjaman --}}
    @error('quantity')
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ $message }}
        </flux:callout>
    @enderror

    {{-- Search dan Filter --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-3 flex-wrap">

            <div class="w-80 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.search_book')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div class="w-56 max-w-full">
                <flux:select wire:model.live="categoryFilter">
                    <flux:select.option value="">
                        {{ __('messages.all_categories') }}
                    </flux:select.option>

                    @foreach ($categories as $category)
                        <flux:select.option value="{{ $category->id }}">
                            {{ $category->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

        </div>
    </div>

    {{-- Pencarian Barcode --}}
    <div
        class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"
        style="display:flex; flex-direction:column; gap:1rem;"
    >
        <div>
            <flux:heading size="lg">Cari Buku dengan Barcode</flux:heading>

            <flux:text class="mt-1">
                Masukkan kode barcode eksemplar untuk melihat informasi buku.
            </flux:text>
        </div>

        <form wire:submit="findBarcode" class="flex flex-wrap items-start gap-2">
            <div class="w-full max-w-md">
                <flux:input
                    wire:model="barcodeSearch"
                    placeholder="Masukkan kode barcode"
                    icon="magnifying-glass"
                    clearable
                />

                <flux:error name="barcodeSearch" />
            </div>

            <flux:button type="submit" variant="primary">
                Cari Barcode
            </flux:button>

            @if ($searchedBarcode)
                <flux:button
                    type="button"
                    variant="ghost"
                    wire:click="clearBarcodeSearch"
                >
                    Hapus
                </flux:button>
            @endif
        </form>

        {{-- Hasil Pencarian Barcode --}}
        @if ($searchedBarcode)

            @if ($barcodeItem)

                @php
                    $itemBook = $barcodeItem->book;
                    $itemStatus = $barcodeStatus[$barcodeItem->status]
                        ?? [$barcodeItem->status, 'zinc'];

                    $details = [
                        'Kategori' => $itemBook->category?->name ?? __('messages.no_category'),
                        'Penerbit' => $itemBook->publisher ?: '-',
                        'Tahun terbit' => $itemBook->publication_year ?: '-',
                        'Barcode' => $barcodeItem->barcode,
                        'Kondisi' => $barcodeCondition[$barcodeItem->condition]
                            ?? $barcodeItem->condition,
                    ];
                @endphp

                <div
                    class="rounded-lg bg-zinc-100 p-4 dark:bg-zinc-800"
                    style="display:flex; flex-wrap:wrap; gap:1.25rem;"
                >
                    {{-- Sampul --}}
                    <img
                        src="https://picsum.photos/seed/book-{{ $itemBook->id }}/300/400"
                        alt="Sampul {{ $itemBook->title }}"
                        class="rounded-lg object-cover"
                        style="width:96px; height:128px;"
                    >

                    <div style="flex:1; min-width:240px;">

                        {{-- Judul, penulis, dan status --}}
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <flux:heading size="lg">
                                    {{ $itemBook->title }}
                                </flux:heading>

                                <flux:text class="mt-1">
                                    {{ $itemBook->author }}
                                </flux:text>
                            </div>

                            <flux:badge color="{{ $itemStatus[1] }}">
                                {{ $itemStatus[0] }}
                            </flux:badge>
                        </div>

                        {{-- Detail --}}
                        <dl style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:.75rem 1.5rem; margin-top:1rem;">
                            @foreach ($details as $label => $value)
                                <div>
                                    <dt class="text-xs text-zinc-500">
                                        {{ $label }}
                                    </dt>

                                    <dd class="mt-1 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $value }}
                                    </dd>
                                </div>
                            @endforeach
                        </dl>

                        {{-- Ajukan peminjaman --}}
                        <div style="margin-top:1.25rem;">
                            @if (
                                $barcodeItem->status === 'available'
                                && ! $barcodeAlreadyRequested
                            )
                                <flux:button
                                    wire:click="openBorrowModal({{ $itemBook->id }}, {{ $barcodeItem->id }})"
                                    variant="primary"
                                    icon="plus"
                                >
                                    {{ __('messages.request_borrowing') }}
                                </flux:button>
                            @elseif ($barcodeAlreadyRequested)
                                <flux:button variant="filled" disabled>
                                    Sudah memiliki pengajuan aktif
                                </flux:button>
                            @else
                                <flux:button variant="filled" disabled>
                                    Eksemplar ini tidak tersedia
                                </flux:button>
                            @endif
                        </div>

                    </div>
                </div>

            @else

                <flux:callout variant="warning" icon="exclamation-triangle">
                    Barcode "{{ $searchedBarcode }}" tidak ditemukan.
                </flux:callout>

            @endif

        @endif
    </div>

    {{-- Katalog Buku --}}
    <div
        class="grid gap-5"
        style="grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:1.25rem;"
    >

        @forelse ($books as $book)

            <div
                wire:key="book-{{ $book->id }}"
                class="group flex flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-900"
            >

                {{-- Sampul Buku --}}
                <div
                    class="overflow-hidden bg-zinc-100 dark:bg-zinc-800"
                    style="height:192px;"
                >
                    <img
                        src="https://picsum.photos/seed/book-{{ $book->id }}/300/400"
                        alt="Sampul {{ $book->title }}"
                        class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
                        loading="lazy"
                    >
                </div>

                {{-- Informasi Buku --}}
                <div class="flex flex-1 flex-col gap-3 p-4">

                    <div class="flex items-center justify-between gap-2">
                        <flux:badge size="sm" color="zinc">
                            {{ $book->category?->name ?? __('messages.no_category') }}
                        </flux:badge>

                        @if ($book->available_stock > 0)
                            <flux:badge size="sm" color="green">
                                {{ __('messages.available') }}
                            </flux:badge>
                        @else
                            <flux:badge size="sm" color="red">
                                {{ __('messages.out_of_stock') }}
                            </flux:badge>
                        @endif
                    </div>

                    <div>
                        <h3 class="line-clamp-2 font-semibold text-zinc-900 dark:text-white">
                            {{ $book->title }}
                        </h3>

                        <p class="mt-1 text-sm text-zinc-500">
                            {{ $book->author }}
                        </p>
                    </div>

                    {{-- Detail Buku --}}
                    <div class="space-y-1 text-sm text-zinc-600 dark:text-zinc-400">

                        <div class="flex justify-between gap-2">
                            <span>{{ __('messages.publisher') }}</span>

                            <span class="text-right">
                                {{ $book->publisher ?: '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between gap-2">
                            <span>{{ __('messages.publication_year') }}</span>

                            <span>
                                {{ $book->publication_year ?: '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between gap-2">
                            <span>{{ __('messages.available_stock') }}</span>

                            <span class="font-semibold">
                                {{ $book->available_stock }}
                            </span>
                        </div>

                    </div>

                    {{-- Tombol Peminjaman --}}
                    <div class="mt-auto border-t border-zinc-200 pt-3 dark:border-zinc-700">

                        @if ($book->available_stock > 0)
                            <flux:button
                                wire:click="openBorrowModal({{ $book->id }})"
                                variant="primary"
                                icon="plus"
                                class="w-full"
                            >
                                {{ __('messages.request_borrowing') }}
                            </flux:button>
                        @else
                            <flux:button
                                variant="filled"
                                class="w-full"
                                disabled
                            >
                                {{ __('messages.out_of_stock') }}
                            </flux:button>
                        @endif

                    </div>

                </div>
            </div>

        @empty

            <div
                class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
                style="grid-column:1 / -1;"
            >
                <flux:icon.magnifying-glass class="mx-auto size-10 text-zinc-400" />

                <flux:heading size="lg" class="mt-3">
                    {{ __('messages.book_not_found') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.book_not_found_description') }}
                </flux:text>
            </div>

        @endforelse

    </div>

    {{-- Pagination --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">

        <flux:text size="sm">
            @if ($books->total() > 0)
                {{ __('messages.showing') }}
                {{ $books->firstItem() }} -
                {{ $books->lastItem() }}
                {{ __('messages.from') }}
                {{ $books->total() }}
                {{ __('messages.book_count') }}
            @else
                {{ __('messages.no_data') }}
            @endif
        </flux:text>

        <div>
            {{ $books->links() }}
        </div>

    </div>

    {{-- Modal Pengajuan Peminjaman --}}
    @if ($showBorrowModal && $selectedBookId)

        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/50 p-4">

            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl dark:bg-zinc-900">

                <div class="mb-4 flex items-center justify-between">

                    <flux:heading size="lg">
                        {{ __('messages.borrow_request') }}
                    </flux:heading>

                    <flux:button
                        variant="ghost"
                        size="sm"
                        icon="x-mark"
                        wire:click="closeBorrowModal"
                    />

                </div>

                {{-- Informasi Buku --}}
                @if ($selectedBook)

                    <div class="mb-4 rounded-lg bg-zinc-100 p-3 dark:bg-zinc-800">

                        <p class="font-semibold text-zinc-900 dark:text-white">
                            {{ $selectedBook->title }}
                        </p>

                        <p class="text-sm text-zinc-500">
                            {{ $selectedBook->author }}
                        </p>

                        <p class="mt-2 text-sm">
                            {{ __('messages.stock_available') }}:
                            {{ $selectedBook->available_stock }}
                        </p>

                    </div>

                @else

                    <flux:callout variant="danger" icon="exclamation-circle">
                        {{ __('messages.book_not_found') }}
                    </flux:callout>

                @endif

                {{-- Informasi Barcode --}}
                @if ($selectedBookItem)

                    <div class="mb-4 rounded-lg border border-green-200 bg-green-50 p-3 dark:border-green-900 dark:bg-green-950">

                        <p class="text-sm font-medium text-green-700 dark:text-green-300">
                            Peminjaman menggunakan barcode
                        </p>

                        <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">
                            Barcode: {{ $selectedBookItem->barcode }}
                        </p>

                        <p class="text-sm text-zinc-700 dark:text-zinc-300">
                            Jumlah peminjaman: 1 eksemplar
                        </p>

                    </div>

                @endif

                {{-- Form Pengajuan --}}
                <form wire:submit="borrow" class="space-y-4">

                    <flux:field>

                        <flux:label>
                            {{ __('messages.book_quantity') }}
                        </flux:label>

                        <flux:input
                            type="number"
                            wire:model="quantity"
                            min="1"
                            :max="$selectedBookItem ? 1 : $selectedBook?->available_stock"
                            :disabled="$selectedBookItemId !== null"
                        />

                        <flux:error name="quantity" />

                    </flux:field>

                    <flux:callout variant="info" icon="information-circle">
                        {{ __('messages.borrow_pending_info') }}
                    </flux:callout>

                    <div class="flex justify-end gap-2">

                        <flux:button
                            type="button"
                            variant="ghost"
                            wire:click="closeBorrowModal"
                        >
                            {{ __('messages.cancel') }}
                        </flux:button>

                        <flux:button
                            type="submit"
                            variant="primary"
                            wire:loading.attr="disabled"
                            wire:target="borrow"
                        >
                            <span wire:loading.remove wire:target="borrow">
                                {{ __('messages.submit_request') }}
                            </span>

                            <span wire:loading wire:target="borrow">
                                Mengirim...
                            </span>
                        </flux:button>

                    </div>

                </form>

            </div>

        </div>

    @endif

</div>
