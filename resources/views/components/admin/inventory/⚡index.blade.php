
<?php

use App\Models\Book;
use App\Models\BookBatch;
use App\Models\BookItem;
use App\Models\Category;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $activeTab = 'items';

    #[Url(as: 'book')]
    public ?int $book = null;

    // Filter
    public string $search = '';
    public string $conditionFilter = '';
    public string $statusFilter = '';
    public string $batchSearch = '';

    // Form tambah batch
    public string $bookTitle = '';
    public ?int $matchedBookId = null;
    public string $categoryId = '';
    public string $author = '';
    public string $publisher = '';
    public string $publicationYear = '';
    public string $procurementDate = '';
    public int $quantity = 1;
    public string $supplier = '';
    public string $notes = '';

    // Form edit item
    public ?int $editingItemId = null;
    public string $editCondition = '';
    public string $editStatus = '';

    public function mount(): void
    {
        $this->procurementDate = now()->toDateString();
    }

    public function updatedActiveTab(): void
    {
        $this->resetPage('itemPage');
        $this->resetPage('batchPage');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('itemPage');
    }

    public function updatedConditionFilter(): void
    {
        $this->resetPage('itemPage');
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage('itemPage');
    }

    public function updatedBatchSearch(): void
    {
        $this->resetPage('batchPage');
    }

    public function updatedBookTitle(): void
    {
        $title = trim($this->bookTitle);

        $this->matchedBookId = $title === '' ? null : Book::query()
            ->whereRaw('LOWER(title) = ?', [mb_strtolower($title)])
            ->value('id');
    }

    public function editItem(int $itemId): void
    {
        $item = BookItem::findOrFail($itemId);

        if ($item->status === BookItem::STATUS_BORROWED) {
            session()->flash('error', __('messages.inventory.borrowed_item_cannot_edit'));

            return;
        }

        $this->resetValidation();
        $this->editingItemId = $item->id;
        $this->editCondition = $item->condition;
        $this->editStatus = $item->status;

        Flux::modal('edit-item')->show();
    }

    public function saveItemChanges(): void
    {
        $validated = $this->validate([
            'editingItemId' => ['required', 'integer', 'exists:book_items,id'],
            'editCondition' => ['required', Rule::in(array_keys($this->conditionLabels()))],
            'editStatus' => ['required', Rule::in([
                BookItem::STATUS_AVAILABLE,
                BookItem::STATUS_DAMAGED,
                BookItem::STATUS_LOST,
            ])],
        ], [], [
            'editCondition' => __('messages.inventory.book_condition'),
            'editStatus' => __('messages.inventory.book_status'),
        ]);

        DB::transaction(function () use ($validated) {
            $item = BookItem::query()->lockForUpdate()->findOrFail($validated['editingItemId']);

            if ($item->status === BookItem::STATUS_BORROWED) {
                throw ValidationException::withMessages([
                    'editStatus' => __('messages.inventory.borrowed_item_status_cannot_edit'),
                ]);
            }

            $item->update([
                'condition' => $validated['editCondition'],
                'status' => $validated['editStatus'],
            ]);
        });

        $this->resetEditForm();
        Flux::modal('edit-item')->close();

        session()->flash('success', __('messages.inventory.item_updated'));
    }

    public function resetEditForm(): void
    {
        $this->reset(['editingItemId', 'editCondition', 'editStatus']);
        $this->resetValidation();
    }

    public function resetBatchForm(): void
    {
        $this->reset([
            'bookTitle',
            'matchedBookId',
            'categoryId',
            'author',
            'publisher',
            'publicationYear',
            'supplier',
            'notes',
        ]);

        $this->quantity = 1;
        $this->procurementDate = now()->toDateString();
        $this->resetValidation();
    }

    public function saveBatch(): void
    {
        $title = trim($this->bookTitle);

        $rules = [
            'bookTitle' => ['required', 'string', 'max:255'],
            'procurementDate' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1'],
            'supplier' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];

        $exists = Book::query()
            ->whereRaw('LOWER(title) = ?', [mb_strtolower($title)])
            ->exists();

        if (! $exists) {
            $rules += [
                'categoryId' => ['required', 'exists:categories,id'],
                'author' => ['required', 'string', 'max:150'],
                'publisher' => ['required', 'string', 'max:150'],
                'publicationYear' => [
                    'required',
                    'integer',
                    'digits:4',
                    'min:1000',
                    'max:' . now()->year,
                ],
            ];
        }

        $data = $this->validate($rules, [], [
            'bookTitle' => __('messages.inventory.book_title'),
            'procurementDate' => __('messages.inventory.procurement_date'),
            'quantity' => __('messages.inventory.quantity'),
            'supplier' => __('messages.inventory.supplier'),
            'notes' => __('messages.inventory.notes'),
            'categoryId' => __('messages.inventory.category'),
            'author' => __('messages.inventory.author'),
            'publisher' => __('messages.inventory.publisher'),
            'publicationYear' => __('messages.inventory.publication_year'),
        ]);

        DB::transaction(function () use ($data, $title) {
            $book = Book::query()
                ->whereRaw('LOWER(title) = ?', [mb_strtolower($title)])
                ->first()
                ?? Book::create([
                    'category_id' => $data['categoryId'],
                    'title' => $title,
                    'author' => $data['author'],
                    'publisher' => $data['publisher'],
                    'publication_year' => $data['publicationYear'],
                    'stock' => 0,
                    'is_catalogued' => false,
                ]);

            $dateCode = date('Ymd', strtotime($data['procurementDate']));
            $prefix = "BATCH-{$dateCode}-";

            $last = BookBatch::query()
                ->where('batch_code', 'like', "{$prefix}%")
                ->orderByDesc('batch_code')
                ->lockForUpdate()
                ->value('batch_code');

            $sequence = $last
                ? (int) substr($last, strrpos($last, '-') + 1) + 1
                : 1;

            $batch = BookBatch::create([
                'book_id' => $book->id,
                'batch_code' => $prefix . str_pad($sequence, 3, '0', STR_PAD_LEFT),
                'procurement_date' => $data['procurementDate'],
                'quantity' => $data['quantity'],
                'supplier' => $data['supplier'] ?: null,
                'notes' => $data['notes'] ?: null,
            ]);

            for ($i = 1; $i <= $data['quantity']; $i++) {
                BookItem::create([
                    'book_id' => $book->id,
                    'book_batch_id' => $batch->id,
                    'barcode' => sprintf('BK-%s-%03d-%04d', $dateCode, $sequence, $i),
                    'condition' => BookItem::CONDITION_GOOD,
                    'status' => BookItem::STATUS_AVAILABLE,
                ]);
            }
        });

        $this->resetBatchForm();
        $this->resetPage('batchPage');
        Flux::modal('add-batch')->close();

        session()->flash('success', __('messages.inventory.batch_saved'));
    }

    protected function conditionLabels(): array
    {
        return [
            BookItem::CONDITION_NEW => __('messages.inventory.new'),
            BookItem::CONDITION_GOOD => __('messages.inventory.good'),
            BookItem::CONDITION_LIGHTLY_DAMAGED => __('messages.inventory.lightly_damaged'),
            BookItem::CONDITION_HEAVILY_DAMAGED => __('messages.inventory.heavily_damaged'),
        ];
    }

    protected function statusLabels(): array
    {
        return [
            BookItem::STATUS_AVAILABLE => __('messages.inventory.available'),
            BookItem::STATUS_BORROWED => __('messages.inventory.borrowed'),
            BookItem::STATUS_DAMAGED => __('messages.inventory.damaged'),
            BookItem::STATUS_LOST => __('messages.inventory.lost'),
        ];
    }

    public function with(): array
    {
        $like = fn (string $v) => '%' . $v . '%';

        $items = BookItem::query()
            ->with(['book', 'batch'])
            ->when($this->book !== null, fn ($q) => $q->where('book_id', $this->book))
            ->when($this->search, fn ($q) => $q->where(
                fn ($q) => $q->where('barcode', 'like', $like($this->search))
                    ->orWhereHas('book', fn ($b) => $b->where('title', 'like', $like($this->search)))
            ))
            ->when($this->conditionFilter, fn ($q) => $q->where('condition', $this->conditionFilter))
            ->when($this->statusFilter, fn ($q) => $q->where('status', $this->statusFilter))
            ->latest()
            ->paginate(10, pageName: 'itemPage');

        $batches = BookBatch::query()
            ->when($this->batchSearch, fn ($q) => $q->where(
                fn ($q) => $q->where('batch_code', 'like', $like($this->batchSearch))
                    ->orWhereIn('book_id', Book::where('title', 'like', $like($this->batchSearch))->select('id'))
            ))
            ->latest()
            ->paginate(10, pageName: 'batchPage');

        $conditionStats = [];
        $statusStats = [];

        if ($batches->isNotEmpty()) {
            BookItem::query()
                ->whereIn('book_batch_id', $batches->pluck('id'))
                ->selectRaw('book_batch_id, condition, status, COUNT(*) as total')
                ->groupBy('book_batch_id', 'condition', 'status')
                ->get()
                ->each(function ($row) use (&$conditionStats, &$statusStats) {
                    $conditionStats[$row->book_batch_id][$row->condition] =
                        ($conditionStats[$row->book_batch_id][$row->condition] ?? 0) + (int) $row->total;

                    $statusStats[$row->book_batch_id][$row->status] =
                        ($statusStats[$row->book_batch_id][$row->status] ?? 0) + (int) $row->total;
                });
        }

        return [
            'items' => $items,
            'batches' => $batches,
            'bookTitles' => Book::whereIn('id', $batches->pluck('book_id')->unique())->pluck('title', 'id'),
            'conditionStats' => $conditionStats,
            'statusStats' => $statusStats,
            'conditionLabels' => $this->conditionLabels(),
            'statusLabels' => $this->statusLabels(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('messages.inventory.title') }}</flux:heading>
        <flux:text class="mt-1">{{ __('messages.inventory.description') }}</flux:text>
    </div>

    {{-- TAB --}}
    <div class="flex gap-2 border-b border-zinc-200 pb-3 dark:border-zinc-700">
        <flux:button
            size="sm"
            wire:click="$set('activeTab', 'items')"
            :variant="$activeTab === 'items' ? 'primary' : 'ghost'"
        >
            {{ __('messages.inventory.items_tab') }}
        </flux:button>

        <flux:button
            size="sm"
            wire:click="$set('activeTab', 'batches')"
            :variant="$activeTab === 'batches' ? 'primary' : 'ghost'"
        >
            {{ __('messages.inventory.batches_tab') }}
        </flux:button>
    </div>

    @if (session('success'))
        <flux:callout variant="success">{{ session('success') }}</flux:callout>
    @endif

    @if (session('error'))
        <flux:callout variant="danger">{{ session('error') }}</flux:callout>
    @endif

    @if ($activeTab === 'items')
        {{-- FILTER --}}
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-72 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    icon="magnifying-glass"
                    clearable
                    :placeholder="__('messages.inventory.search_items')"
                />
            </div>

            <div class="w-48">
                <flux:select wire:model.live="conditionFilter">
                    <flux:select.option value="">
                        {{ __('messages.inventory.all_conditions') }}
                    </flux:select.option>

                    @foreach ($conditionLabels as $key => $label)
                        <flux:select.option value="{{ $key }}">
                            {{ $label }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-48">
                <flux:select wire:model.live="statusFilter">
                    <flux:select.option value="">
                        {{ __('messages.inventory.all_statuses') }}
                    </flux:select.option>

                    @foreach ($statusLabels as $key => $label)
                        <flux:select.option value="{{ $key }}">
                            {{ $label }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        {{-- TABEL ITEM --}}
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <flux:table class="min-w-[950px]">
                <flux:table.columns>
                    <flux:table.column class="w-16 ps-4">
                        {{ __('messages.inventory.number') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.barcode') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.book_title') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.batch') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.condition') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.status') }}
                    </flux:table.column>
                    <flux:table.column align="end" class="pe-4">
                        {{ __('messages.inventory.actions') }}
                    </flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($items as $index => $item)
                        <flux:table.row :key="$item->id">
                            <flux:table.cell class="ps-4">
                                {{ $items->firstItem() + $index }}
                            </flux:table.cell>

                            <flux:table.cell class="font-medium whitespace-nowrap">
                                {{ $item->barcode }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $item->book->title ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell class="whitespace-nowrap">
                                {{ $item->batch->batch_code ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell class="whitespace-nowrap">
                                {{ $conditionLabels[$item->condition] ?? $item->condition }}
                            </flux:table.cell>

                            <flux:table.cell class="whitespace-nowrap">
                                {{ $statusLabels[$item->status] ?? $item->status }}
                            </flux:table.cell>

                            <flux:table.cell align="end" class="pe-4">
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="pencil"
                                    wire:click="editItem({{ $item->id }})"
                                    :disabled="$item->status === \App\Models\BookItem::STATUS_BORROWED"
                                >
                                    {{ __('messages.inventory.edit') }}
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="7" class="py-8 text-center">
                                {{ __('messages.inventory.no_items') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        {{-- PAGINATION --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:text size="sm">
                @if ($items->total() > 0)
                    {{ __('messages.inventory.showing_items', [
                        'first' => $items->firstItem(),
                        'last' => $items->lastItem(),
                        'total' => $items->total(),
                    ]) }}
                @else
                    {{ __('messages.inventory.no_data') }}
                @endif
            </flux:text>

            {{ $items->links() }}
        </div>

        {{-- MODAL EDIT ITEM --}}
        <flux:modal
            name="edit-item"
            class="w-full max-w-lg"
            x-on:close="$wire.resetEditForm()"
        >
            <form wire:submit="saveItemChanges" class="flex flex-col gap-4">
                <div>
                    <flux:heading size="lg">
                        {{ __('messages.inventory.edit_item_title') }}
                    </flux:heading>

                    <flux:text class="mt-1">
                        {{ __('messages.inventory.edit_item_description') }}
                    </flux:text>
                </div>

                <flux:field>
                    <flux:label>
                        {{ __('messages.inventory.book_condition') }}
                    </flux:label>

                    <flux:select wire:model="editCondition">
                        @foreach ($conditionLabels as $key => $label)
                            <flux:select.option value="{{ $key }}">
                                {{ $label }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:error name="editCondition" />
                </flux:field>

                <flux:field>
                    <flux:label>
                        {{ __('messages.inventory.book_status') }}
                    </flux:label>

                    <flux:select wire:model="editStatus">
                        @foreach ($statusLabels as $key => $label)
                            @continue($key === \App\Models\BookItem::STATUS_BORROWED)

                            <flux:select.option value="{{ $key }}">
                                {{ $label }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:error name="editStatus" />

                    <flux:description>
                        {{ __('messages.inventory.borrowed_status_description') }}
                    </flux:description>
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">
                            {{ __('messages.inventory.cancel') }}
                        </flux:button>
                    </flux:modal.close>

                    <flux:button type="submit" variant="primary">
                        {{ __('messages.inventory.save_changes') }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @else
        {{-- PEMBELIAN BATCH --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="w-72 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="batchSearch"
                    icon="magnifying-glass"
                    clearable
                    :placeholder="__('messages.inventory.search_batches')"
                />
            </div>

            <flux:modal.trigger name="add-batch">
                <flux:button variant="primary" icon="plus">
                    {{ __('messages.inventory.add_batch') }}
                </flux:button>
            </flux:modal.trigger>
        </div>

        {{-- TABEL BATCH --}}
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <flux:table class="min-w-[950px]">
                <flux:table.columns>
                    <flux:table.column class="w-16 ps-4">
                        {{ __('messages.inventory.number') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.batch') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.book_title') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.quantity') }}
                    </flux:table.column>
                    <flux:table.column>
                        {{ __('messages.inventory.condition') }}
                    </flux:table.column>
                    <flux:table.column class="pe-4">
                        {{ __('messages.inventory.status') }}
                    </flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($batches as $index => $batch)
                        <flux:table.row :key="$batch->id">
                            <flux:table.cell class="ps-4">
                                {{ $batches->firstItem() + $index }}
                            </flux:table.cell>

                            <flux:table.cell class="font-medium whitespace-nowrap">
                                {{ $batch->batch_code }}
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ $bookTitles[$batch->book_id] ?? '-' }}
                            </flux:table.cell>

                            <flux:table.cell class="whitespace-nowrap">
                                {{ $batch->quantity }} {{ __('messages.inventory.copies') }}
                            </flux:table.cell>

                            @foreach ([[$conditionStats, $conditionLabels], [$statusStats, $statusLabels]] as [$stats, $labels])
                                <flux:table.cell class="{{ $loop->last ? 'pe-4' : '' }}">
                                    <div class="flex flex-wrap gap-x-3 gap-y-1">
                                        @forelse ($stats[$batch->id] ?? [] as $key => $total)
                                            <span class="whitespace-nowrap">
                                                {{ $labels[$key] ?? $key }}: {{ $total }}
                                            </span>
                                        @empty
                                            -
                                        @endforelse
                                    </div>
                                </flux:table.cell>
                            @endforeach
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-8 text-center">
                                {{ __('messages.inventory.no_batches') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        {{-- PAGINATION --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:text size="sm">
                @if ($batches->total() > 0)
                    {{ __('messages.inventory.showing_batches', [
                        'first' => $batches->firstItem(),
                        'last' => $batches->lastItem(),
                        'total' => $batches->total(),
                    ]) }}
                @else
                    {{ __('messages.inventory.no_data') }}
                @endif
            </flux:text>

            {{ $batches->links() }}
        </div>

        {{-- MODAL TAMBAH BATCH --}}
        <flux:modal
            name="add-batch"
            class="w-full max-w-xl"
            x-on:close="$wire.resetBatchForm()"
        >
            <form wire:submit="saveBatch" class="flex flex-col gap-4">
                <div>
                    <flux:heading size="lg">
                        {{ __('messages.inventory.add_batch_title') }}
                    </flux:heading>

                    <flux:text class="mt-1">
                        {{ __('messages.inventory.add_batch_description') }}
                    </flux:text>
                </div>

                <flux:field>
                    <flux:label>
                        {{ __('messages.inventory.book_title') }}
                    </flux:label>

                    <flux:input
                        wire:model.live.debounce.500ms="bookTitle"
                        :placeholder="__('messages.inventory.enter_book_title')"
                    />

                    <flux:error name="bookTitle" />
                </flux:field>

                @if ($bookTitle !== '')
                    @if ($matchedBookId)
                        <flux:callout variant="success">
                            {{ __('messages.inventory.book_already_registered') }}
                        </flux:callout>
                    @else
                        <flux:callout variant="info">
                            {{ __('messages.inventory.book_not_registered') }}
                        </flux:callout>

                        <flux:field>
                            <flux:label>
                                {{ __('messages.inventory.category') }}
                            </flux:label>

                            <flux:select
                                wire:model="categoryId"
                                :placeholder="__('messages.inventory.select_category')"
                            >
                                @foreach ($categories as $category)
                                    <flux:select.option value="{{ $category->id }}">
                                        {{ $category->name }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:error name="categoryId" />
                        </flux:field>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:field>
                                <flux:label>
                                    {{ __('messages.inventory.author') }}
                                </flux:label>

                                <flux:input wire:model="author" />
                                <flux:error name="author" />
                            </flux:field>

                            <flux:field>
                                <flux:label>
                                    {{ __('messages.inventory.publisher') }}
                                </flux:label>

                                <flux:input wire:model="publisher" />
                                <flux:error name="publisher" />
                            </flux:field>
                        </div>

                        <flux:field>
                            <flux:label>
                                {{ __('messages.inventory.publication_year') }}
                            </flux:label>

                            <flux:input
                                type="number"
                                min="1000"
                                max="{{ now()->year }}"
                                wire:model="publicationYear"
                            />

                            <flux:error name="publicationYear" />
                        </flux:field>
                    @endif
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>
                            {{ __('messages.inventory.procurement_date') }}
                        </flux:label>

                        <flux:input type="date" wire:model="procurementDate" />
                        <flux:error name="procurementDate" />
                    </flux:field>

                    <flux:field>
                        <flux:label>
                            {{ __('messages.inventory.quantity') }}
                        </flux:label>

                        <flux:input type="number" min="1" wire:model="quantity" />
                        <flux:error name="quantity" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label>
                        {{ __('messages.inventory.supplier') }}
                    </flux:label>

                    <flux:input
                        wire:model="supplier"
                        :placeholder="__('messages.inventory.supplier_placeholder')"
                    />

                    <flux:error name="supplier" />
                </flux:field>

                <flux:field>
                    <flux:label>
                        {{ __('messages.inventory.notes') }}
                    </flux:label>

                    <flux:textarea
                        wire:model="notes"
                        :placeholder="__('messages.inventory.notes_placeholder')"
                    />

                    <flux:error name="notes" />
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">
                            {{ __('messages.inventory.cancel') }}
                        </flux:button>
                    </flux:modal.close>

                    <flux:button type="submit" variant="primary">
                        {{ __('messages.inventory.save_purchase') }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
