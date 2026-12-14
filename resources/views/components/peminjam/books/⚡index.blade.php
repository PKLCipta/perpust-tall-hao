
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $categoryFilter = '';

    public bool $showBorrowModal = false;

    public ?int $selectedBookId = null;

    public int $quantity = 1;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        return [
            'books' => Book::query()
                ->where('is_catalogued', true)
                ->with('category')
                ->withCount([
                    'items as available_stock' => fn ($query) => $query->where('status', 'available'),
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
                        'items as available_stock' => fn ($query) => $query->where('status', 'available'),
                    ])
                    ->find($this->selectedBookId)
                : null,
        ];
    }

    /**
     * Memastikan pengguna sudah login dan berperan sebagai peminjam.
     */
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
     * Membuka modal pengajuan peminjaman.
     */
    public function openBorrowModal(int $bookId): void
    {
        if (! $this->ensureBorrower()) {
            return;
        }

        $book = Book::query()
            ->where('is_catalogued', true)
            ->withCount([
                'items as available_stock' => fn ($query) => $query->where('status', 'available'),
            ])
            ->findOrFail($bookId);

        if ($book->available_stock < 1) {
            session()->flash('error', __('messages.stock_empty_message'));

            return;
        }

        $this->selectedBookId = $book->id;
        $this->quantity = 1;

        $this->resetValidation();

        $this->showBorrowModal = true;
    }

    /**
     * Menutup modal peminjaman.
     */
    public function closeBorrowModal(): void
    {
        $this->showBorrowModal = false;
        $this->selectedBookId = null;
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

        $this->validate([
            'selectedBookId' => ['required', 'integer', 'exists:books,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $user = auth()->user();

        DB::transaction(function () use ($user) {
            $book = Book::whereKey($this->selectedBookId)
                ->where('is_catalogued', true)
                ->lockForUpdate()
                ->firstOrFail();

            $availableStock = $book->items()
                ->where('status', 'available')
                ->count();

            if ($availableStock < 1) {
                throw ValidationException::withMessages([
                    'quantity' => __('messages.stock_empty_message'),
                ]);
            }

            if ($this->quantity > $availableStock) {
                throw ValidationException::withMessages([
                    'quantity' => __('messages.insufficient_stock'),
                ]);
            }

            $loan = Loan::create([
                'user_id' => $user->id,
                'book_id' => $book->id,
                'quantity' => $this->quantity,
                'loan_date' => now()->toDateString(),
                'due_date' => null,
                'return_date' => null,
                'status' => 'pending',
                'fine_amount' => 0,
            ]);

            activity()
                ->causedBy($user)
                ->performedOn($loan)
                ->event('borrow_requested')
                ->withProperties([
                    'book_title' => $book->title,
                    'quantity' => $this->quantity,
                ])
                ->log(
                    "{$user->name} mengajukan peminjaman buku \"{$book->title}\""
                    ." sebanyak {$this->quantity} eksemplar"
                );
        });

        $this->closeBorrowModal();

        session()->flash('success', __('messages.borrow_request_success'));
    }
};
?>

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

                    {{-- Kategori dan Ketersediaan --}}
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

                    {{-- Judul dan Penulis --}}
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
                            <span>
                                {{ __('messages.publisher') }}
                            </span>

                            <span class="text-right">
                                {{ $book->publisher ?: '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between gap-2">
                            <span>
                                {{ __('messages.publication_year') }}
                            </span>

                            <span>
                                {{ $book->publication_year ?: '-' }}
                            </span>
                        </div>

                        <div class="flex justify-between gap-2">
                            <span>
                                {{ __('messages.available_stock') }}
                            </span>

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

            {{-- Data Tidak Ditemukan --}}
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

                {{-- Header Modal --}}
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
                        />

                        <flux:error name="quantity" />

                    </flux:field>

                    {{-- Informasi Persetujuan --}}
                    <flux:callout variant="info" icon="information-circle">
                        {{ __('messages.borrow_pending_info') }}
                    </flux:callout>

                    {{-- Tombol Modal --}}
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
                        >
                            {{ __('messages.submit_request') }}
                        </flux:button>

                    </div>

                </form>

            </div>

        </div>

    @endif

</div>
