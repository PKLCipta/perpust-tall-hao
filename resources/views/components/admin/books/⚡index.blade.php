
<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $categoryFilter = '';

    public string $sortBy = 'created_at';
    public string $sortDirection = 'default';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;
    public bool $showDeleteModal = false;

    public ?int $selectedBookId = null;

    public string $category_id = '';
    public string $title = '';
    public string $author = '';
    public string $publisher = '';
    public string $publication_year = '';
    public string $description = '';

    // Data pengadaan
    public string $procurement_date = '';
    public int $quantity = 1;
    public string $supplier = '';
    public string $notes = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    // SORTING
    public function sort(string $column, string $direction): void
    {
        $allowedColumns = [
            'title',
            'category',
            'author',
            'publisher',
            'publication_year',
            'available_stock',
        ];

        if (! in_array($column, $allowedColumns, true)) {
            return;
        }

        if (! in_array($direction, ['asc', 'desc'], true)) {
            return;
        }

        $this->sortBy = $column;
        $this->sortDirection = $direction;

        $this->resetPage();
    }

    public function sortDirectionFor(string $column, string $direction): bool
    {
        return $this->sortBy === $column
            && $this->sortDirection === $direction;
    }

    public function with(): array
    {
        // Normalisasi keyword pencarian
        $keyword = mb_strtolower(trim($this->search), 'UTF-8');

        $booksQuery = Book::query()
            ->where('is_catalogued', true)
            ->with('category')
            ->withCount([
                'items as available_stock' => fn ($query) => $query
                    ->where('status', BookItem::STATUS_AVAILABLE),
            ])
            ->when($keyword !== '', function ($query) use ($keyword) {
                $searchKeyword = '%' . $keyword . '%';

                $query->where(function ($q) use ($searchKeyword) {
                    $q->whereRaw('LOWER(title) LIKE ?', [$searchKeyword])
                        ->orWhereRaw('LOWER(author) LIKE ?', [$searchKeyword])
                        ->orWhereRaw('LOWER(publisher) LIKE ?', [$searchKeyword]);
                });
            })
            ->when($this->categoryFilter !== '', function ($query) {
                $query->where('category_id', $this->categoryFilter);
            });

        if ($this->sortDirection !== 'default') {
            $direction = $this->sortDirection;

            match ($this->sortBy) {
                'title' => $booksQuery->orderBy('title', $direction),

                'category' => $booksQuery->orderBy(
                    Category::query()
                        ->select('name')
                        ->whereColumn('categories.id', 'books.category_id'),
                    $direction
                ),

                'author' => $booksQuery->orderBy('author', $direction),

                'publisher' => $booksQuery->orderBy('publisher', $direction),

                'publication_year' => $booksQuery->orderBy(
                    'publication_year',
                    $direction
                ),

                'available_stock' => $booksQuery->orderBy(
                    'available_stock',
                    $direction
                ),

                default => $booksQuery->latest(),
            };
        } else {
            $booksQuery->latest();
        }

        return [
            'books' => $booksQuery->paginate(10),
            'categories' => Category::orderBy('name')->get(),
        ];
    }

    protected function attributeNames(): array
    {
        return [
            'category_id' => __('messages.books.category'),
            'title' => __('messages.books.book_title'),
            'author' => __('messages.books.author'),
            'publisher' => __('messages.books.publisher'),
            'publication_year' => __('messages.books.year'),
            'description' => __('messages.books.description_optional'),
            'procurement_date' => __('messages.inventory.procurement_date'),
            'quantity' => __('messages.inventory.quantity'),
            'supplier' => __('messages.inventory.supplier'),
            'notes' => __('messages.inventory.notes'),
        ];
    }

    // OPEN CREATE MODAL
    public function openCreate(): void
    {
        $this->reset([
            'category_id',
            'title',
            'author',
            'publisher',
            'publication_year',
            'description',
            'selectedBookId',
            'supplier',
            'notes',
        ]);

        $this->procurement_date = now()->toDateString();
        $this->quantity = 1;

        $this->resetValidation();

        $this->showCreateModal = true;
    }

    // CREATE BOOK AND INVENTORY
    public function save(): void
    {
        $validated = $this->validate([
            'category_id' => 'required|exists:categories,id',
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:150',
            'publisher' => 'required|string|max:150',
            'publication_year' => 'required|integer|min:1000|max:' . date('Y'),
            'description' => 'nullable|string',

            'procurement_date' => 'required|date',
            'quantity' => 'required|integer|min:1',
            'supplier' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ], [], $this->attributeNames());

        try {
            DB::transaction(function () use ($validated) {
                // Membuat data buku
                $book = Book::create([
                    'category_id' => $validated['category_id'],
                    'title' => $validated['title'],
                    'author' => $validated['author'],
                    'publisher' => $validated['publisher'],
                    'publication_year' => $validated['publication_year'],
                    'description' => $validated['description'] ?? null,
                    'is_catalogued' => true,
                ]);

                // Membuat kode batch berdasarkan tanggal pengadaan
                $dateCode = date(
                    'Ymd',
                    strtotime($validated['procurement_date'])
                );

                $batchPrefix = 'BATCH-' . $dateCode . '-';

                $lastBatch = BookBatch::query()
                    ->where('batch_code', 'like', $batchPrefix . '%')
                    ->lockForUpdate()
                    ->orderByDesc('batch_code')
                    ->first();

                $batchNumber = $lastBatch
                    ? ((int) substr($lastBatch->batch_code, -3)) + 1
                    : 1;

                $batchCode = $batchPrefix . str_pad(
                    $batchNumber,
                    3,
                    '0',
                    STR_PAD_LEFT
                );

                // Membuat batch pengadaan
                $batch = BookBatch::create([
                    'book_id' => $book->id,
                    'batch_code' => $batchCode,
                    'procurement_date' => $validated['procurement_date'],
                    'quantity' => $validated['quantity'],
                    'supplier' => $validated['supplier'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                // Membuat eksemplar dan barcode otomatis
                for ($i = 1; $i <= $validated['quantity']; $i++) {
                    $barcode = 'BK'
                        . $dateCode
                        . str_pad($batchNumber, 3, '0', STR_PAD_LEFT)
                        . str_pad($i, 4, '0', STR_PAD_LEFT);

                    BookItem::create([
                        'book_id' => $book->id,
                        'book_batch_id' => $batch->id,
                        'barcode' => $barcode,
                        'condition' => BookItem::CONDITION_GOOD,
                        'status' => BookItem::STATUS_AVAILABLE,
                    ]);
                }
            });

            $this->reset([
                'category_id',
                'title',
                'author',
                'publisher',
                'publication_year',
                'description',
                'supplier',
                'notes',
                'showCreateModal',
            ]);

            $this->procurement_date = now()->toDateString();
            $this->quantity = 1;

            session()->flash(
                'success',
                __('messages.books.created_success')
            );

        } catch (QueryException $e) {
            Log::error('Database error while creating book and inventory.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));

        } catch (\Throwable $e) {
            Log::error('Unexpected error while creating book and inventory.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));
        }
    }

    // EDIT BOOK
    public function edit(int $id): void
    {
        try {
            $book = Book::query()
                ->where('is_catalogued', true)
                ->findOrFail($id);

            $this->selectedBookId = $book->id;
            $this->category_id = (string) $book->category_id;
            $this->title = $book->title;
            $this->author = $book->author;
            $this->publisher = $book->publisher;
            $this->publication_year = (string) $book->publication_year;
            $this->description = $book->description ?? '';

            $this->resetValidation();

            $this->showEditModal = true;

        } catch (\Throwable $e) {
            Log::error('Error while opening book edit form.', [
                'message' => $e->getMessage(),
                'book_id' => $id,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.not_found'));
        }
    }

    // UPDATE BOOK
    public function update(): void
    {
        $validated = $this->validate([
            'category_id' => 'required|exists:categories,id',
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:150',
            'publisher' => 'required|string|max:150',
            'publication_year' => 'required|integer|min:1000|max:' . date('Y'),
            'description' => 'nullable|string',
        ], [], $this->attributeNames());

        try {
            DB::transaction(function () use ($validated) {
                $book = Book::query()
                    ->where('is_catalogued', true)
                    ->lockForUpdate()
                    ->findOrFail($this->selectedBookId);

                $book->update($validated);
            });

            $this->reset([
                'category_id',
                'title',
                'author',
                'publisher',
                'publication_year',
                'description',
                'selectedBookId',
                'showEditModal',
            ]);

            session()->flash(
                'success',
                __('messages.books.updated_success')
            );

        } catch (QueryException $e) {
            Log::error('Database error while updating book.', [
                'message' => $e->getMessage(),
                'book_id' => $this->selectedBookId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));

        } catch (\Throwable $e) {
            Log::error('Unexpected error while updating book.', [
                'message' => $e->getMessage(),
                'book_id' => $this->selectedBookId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));
        }
    }

    // CONFIRM DELETE
    public function confirmDelete(int $id): void
    {
        $this->selectedBookId = $id;

        $this->resetValidation();

        $this->showDeleteModal = true;
    }

    // DELETE BOOK
    public function delete(): void
    {
        if (! $this->selectedBookId) {
            session()->flash('error', __('messages.books.not_found'));

            return;
        }

        try {
            DB::transaction(function () {
                $book = Book::query()
                    ->where('is_catalogued', true)
                    ->lockForUpdate()
                    ->findOrFail($this->selectedBookId);

                if ($book->items()->exists()) {
                    throw new \RuntimeException('Book has physical items.');
                }

                $book->delete();
            });

            $this->reset([
                'selectedBookId',
                'showDeleteModal',
            ]);

            session()->flash(
                'success',
                __('messages.books.deleted_success')
            );

            $this->resetPage();

        } catch (QueryException $e) {
            Log::error('Database error while deleting book.', [
                'message' => $e->getMessage(),
                'book_id' => $this->selectedBookId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));

        } catch (\Throwable $e) {
            Log::error('Unexpected error while deleting book.', [
                'message' => $e->getMessage(),
                'book_id' => $this->selectedBookId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));
        }
    }
};
?>

<div class="flex flex-col gap-6">
    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.books.title') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.books.subtitle') }}
        </flux:text>
    </div>

    {{-- Notifikasi --}}
    @if (session()->has('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    @if (session()->has('error'))
        <flux:callout variant="danger" icon="x-circle">
            {{ session('error') }}
        </flux:callout>
    @endif

    {{-- Toolbar --}}
    <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <div style="width:288px; max-width:100%;">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.books.search_placeholder')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div style="width:208px; max-width:100%;">
                <flux:select wire:model.live="categoryFilter">
                    <flux:select.option value="">
                        {{ __('messages.books.all_categories') }}
                    </flux:select.option>

                    @foreach ($categories as $category)
                        <flux:select.option value="{{ $category->id }}">
                            {{ $category->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div>
            <flux:button
                variant="primary"
                icon="plus"
                wire:click="openCreate"
            >
                {{ __('messages.books.add_button') }}
            </flux:button>
        </div>
    </div>

    {{-- Modal Tambah Buku --}}
    <flux:modal wire:model="showCreateModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ __('messages.books.add_title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.books.add_subtitle') }}
                </flux:text>
            </div>

            {{-- Informasi Buku --}}
            <flux:heading size="sm">
                Informasi Buku
            </flux:heading>

            <flux:input
                :label="__('messages.books.book_title')"
                wire:model="title"
                :placeholder="__('messages.books.book_title_placeholder')"
            />

            <flux:select
                :label="__('messages.books.category')"
                wire:model="category_id"
                :placeholder="__('messages.books.category_placeholder')"
            >
                @foreach ($categories as $category)
                    <flux:select.option value="{{ $category->id }}">
                        {{ $category->name }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px;">
                <flux:input
                    :label="__('messages.books.author')"
                    wire:model="author"
                    :placeholder="__('messages.books.author_placeholder')"
                />

                <flux:input
                    :label="__('messages.books.publisher')"
                    wire:model="publisher"
                    :placeholder="__('messages.books.publisher_placeholder')"
                />
            </div>

            <flux:input
                :label="__('messages.books.year')"
                type="number"
                wire:model="publication_year"
                placeholder="2024"
            />

            <flux:textarea
                :label="__('messages.books.description_optional')"
                wire:model="description"
                rows="3"
                :placeholder="__('messages.books.description_placeholder')"
            />

            <flux:separator />

            {{-- Informasi Pengadaan --}}
            <flux:heading size="sm">
                Informasi Pengadaan
            </flux:heading>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px;">
                <flux:input
                    label="Tanggal Pengadaan"
                    type="date"
                    wire:model="procurement_date"
                />

                <flux:input
                    label="Jumlah Eksemplar"
                    type="number"
                    min="1"
                    wire:model="quantity"
                />
            </div>

            <flux:input
                label="Supplier"
                wire:model="supplier"
                placeholder="Nama supplier (opsional)"
            />

            <flux:textarea
                label="Catatan Pengadaan"
                wire:model="notes"
                rows="3"
                placeholder="Catatan tambahan (opsional)"
            />

            <div class="flex justify-end gap-2">
                <flux:button
                    type="button"
                    variant="ghost"
                    wire:click="$set('showCreateModal', false)"
                >
                    {{ __('messages.common.cancel') }}
                </flux:button>

                <flux:button type="submit" variant="primary">
                    {{ __('messages.books.save_button') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal Edit Buku --}}
    <flux:modal wire:model="showEditModal" class="md:w-2xl">
        <form wire:submit="update" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ __('messages.books.edit_title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.books.edit_subtitle') }}
                </flux:text>
            </div>

            <flux:input
                :label="__('messages.books.book_title')"
                wire:model="title"
                :placeholder="__('messages.books.book_title_placeholder')"
            />

            <flux:select
                :label="__('messages.books.category')"
                wire:model="category_id"
                :placeholder="__('messages.books.category_placeholder')"
            >
                @foreach ($categories as $category)
                    <flux:select.option value="{{ $category->id }}">
                        {{ $category->name }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px;">
                <flux:input
                    :label="__('messages.books.author')"
                    wire:model="author"
                    :placeholder="__('messages.books.author_placeholder')"
                />

                <flux:input
                    :label="__('messages.books.publisher')"
                    wire:model="publisher"
                    :placeholder="__('messages.books.publisher_placeholder')"
                />
            </div>

            <flux:input
                :label="__('messages.books.year')"
                type="number"
                wire:model="publication_year"
                placeholder="2024"
            />

            <flux:textarea
                :label="__('messages.books.description_optional')"
                wire:model="description"
                rows="3"
                :placeholder="__('messages.books.description_placeholder')"
            />

            <div class="flex justify-end gap-2">
                <flux:button
                    type="button"
                    variant="ghost"
                    wire:click="$set('showEditModal', false)"
                >
                    {{ __('messages.common.cancel') }}
                </flux:button>

                <flux:button type="submit" variant="primary">
                    {{ __('messages.common.save_changes') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal Konfirmasi Hapus --}}
    <flux:modal wire:model="showDeleteModal" class="md:w-[400px]">
        <div class="space-y-6">
            <div>
                <div class="mb-3 flex size-10 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/30">
                    <flux:icon.trash class="size-5 text-red-600 dark:text-red-400" />
                </div>

                <flux:heading size="lg">
                    {{ __('messages.books.delete_title') }}
                </flux:heading>

                <flux:text class="mt-2">
                    {{ __('messages.books.delete_confirm') }}
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button
                    variant="ghost"
                    wire:click="$set('showDeleteModal', false)"
                >
                    {{ __('messages.common.cancel') }}
                </flux:button>

                <flux:button variant="danger" wire:click="delete">
                    {{ __('messages.common.yes_delete') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Tabel Buku --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>
            <flux:table.columns>
                <flux:table.column style="padding-left:1.5rem;">
                    {{ __('messages.common.number') }}
                </flux:table.column>

                @foreach ([
                    'title' => __('messages.books.col_title'),
                    'category' => __('messages.books.col_category'),
                    'author' => __('messages.books.col_author'),
                    'publisher' => __('messages.books.col_publisher'),
                    'publication_year' => __('messages.books.col_year'),
                    'available_stock' => __('messages.books.col_stock'),
                ] as $column => $label)
                    <flux:table.column>
                        <div class="flex items-center gap-2">
                            <span>{{ $label }}</span>

                            <div class="flex flex-col items-center">
                                {{-- Ascending --}}
                                <button
                                    type="button"
                                    wire:click="sort('{{ $column }}', 'asc')"
                                    title="Urutkan {{ $label }} ascending"
                                    aria-label="Urutkan {{ $label }} ascending"
                                    class="flex size-4 items-center justify-center rounded
                                        {{ $this->sortDirectionFor($column, 'asc')
                                            ? 'text-blue-600 dark:text-blue-400'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:text-zinc-500 dark:hover:text-zinc-300' }}"
                                >
                                    <flux:icon
                                        name="chevron-up"
                                        class="size-3.5"
                                    />
                                </button>

                                {{-- Descending --}}
                                <button
                                    type="button"
                                    wire:click="sort('{{ $column }}', 'desc')"
                                    title="Urutkan {{ $label }} descending"
                                    aria-label="Urutkan {{ $label }} descending"
                                    class="flex size-4 items-center justify-center rounded
                                        {{ $this->sortDirectionFor($column, 'desc')
                                            ? 'text-blue-600 dark:text-blue-400'
                                            : 'text-zinc-400 hover:text-zinc-700 dark:text-zinc-500 dark:hover:text-zinc-300' }}"
                                >
                                    <flux:icon
                                        name="chevron-down"
                                        class="size-3.5"
                                    />
                                </button>
                            </div>
                        </div>
                    </flux:table.column>
                @endforeach

                <flux:table.column align="end" style="padding-right:1.5rem;">
                    {{ __('messages.common.actions') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($books as $index => $book)
                    <flux:table.row :key="$book->id">
                        <flux:table.cell style="padding-left:1.5rem;">
                            {{ $books->firstItem() + $index }}
                        </flux:table.cell>

                        <flux:table.cell class="font-medium">
                            {{ $book->title }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $book->category->name ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $book->author }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $book->publisher }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $book->publication_year }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge
                                size="sm"
                                :color="$book->available_stock > 0 ? 'green' : 'red'"
                            >
                                {{ $book->available_stock }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell align="end" style="padding-right:1.5rem;">
                            <div class="flex items-center justify-end gap-2">
                                {{-- Kelola Inventaris --}}
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="archive-box"
                                    :href="route('admin.inventory.index', ['book' => $book->id])"
                                    wire:navigate
                                >
                                    Kelola Inventaris
                                </flux:button>

                                {{-- Edit Buku --}}
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="pencil"
                                    wire:click="edit({{ $book->id }})"
                                    :tooltip="__('messages.books.edit_tooltip')"
                                />

                                {{-- Hapus Buku --}}
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    wire:click="confirmDelete({{ $book->id }})"
                                    :tooltip="__('messages.books.delete_tooltip')"
                                />
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell
                            colspan="8"
                            style="text-align:center; padding:2rem;"
                        >
                            {{ __('messages.books.empty') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Pagination --}}
    <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <flux:text size="sm">
            @if ($books->total() > 0)
                {{ __('messages.common.showing', [
                    'from' => $books->firstItem(),
                    'to' => $books->lastItem(),
                    'total' => $books->total(),
                ]) }}
            @else
                {{ __('messages.common.no_data') }}
            @endif
        </flux:text>

        <div>
            {{ $books->links() }}
        </div>
    </div>
</div>
