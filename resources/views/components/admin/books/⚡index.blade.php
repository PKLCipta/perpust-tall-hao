
<?php

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $categoryFilter = '';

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
                    'items as available_stock' => fn ($query) => $query
                        ->where('status', 'available'),
                ])
                ->when($this->search, function ($query) {
                    $query->where(function ($q) {
                        $q->where('title', 'like', '%' . $this->search . '%')
                            ->orWhere('author', 'like', '%' . $this->search . '%')
                            ->orWhere('publisher', 'like', '%' . $this->search . '%');
                    });
                })
                ->when($this->categoryFilter, function ($query) {
                    $query->where('category_id', $this->categoryFilter);
                })
                ->latest()
                ->paginate(10),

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
        ];
    }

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
        ]);

        $this->resetValidation();

        $this->showCreateModal = true;
    }

    public function save(): void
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
                Book::create([
                    ...$validated,
                    'is_catalogued' => true,
                ]);
            });

            $this->reset([
                'category_id',
                'title',
                'author',
                'publisher',
                'publication_year',
                'description',
                'showCreateModal',
            ]);

            session()->flash(
                'success',
                __('messages.books.created_success')
            );

        } catch (QueryException $e) {
            Log::error('Database error while creating book.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));

        } catch (\Throwable $e) {
            Log::error('Unexpected error while creating book.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.books.operation_failed'));
        }
    }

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

    public function confirmDelete(int $id): void
    {
        $this->selectedBookId = $id;

        $this->resetValidation();

        $this->showDeleteModal = true;
    }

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
        <flux:heading size="xl">{{ __('messages.books.title') }}</flux:heading>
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
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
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

                <flux:table.column>
                    {{ __('messages.books.col_title') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.books.col_category') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.books.col_author') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.books.col_publisher') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.books.col_year') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.books.col_stock') }}
                </flux:table.column>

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
                        <flux:table.cell colspan="8" style="text-align:center; padding:2rem;">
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
