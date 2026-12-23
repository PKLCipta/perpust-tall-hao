
<?php

use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';

    public string $sortBy = 'created_at';
    public string $sortDirection = 'default';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;
    public bool $showDeleteModal = false;

    public ?int $selectedCategoryId = null;

    public string $name = '';
    public string $description = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    // SORTING
    public function sort(string $column, string $direction): void
    {
        $allowedColumns = [
            'name',
            'description',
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
        return [
            'categories' => Category::query()
                ->when($this->search, function ($query) {
                    $query->where(function ($q) {
                        $q->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('description', 'like', '%' . $this->search . '%');
                    });
                })
                ->when(
                    $this->sortDirection !== 'default',
                    fn ($query) => $query->orderBy(
                        $this->sortBy,
                        $this->sortDirection
                    ),
                    fn ($query) => $query->latest()
                )
                ->paginate(10),
        ];
    }

    // OPEN CREATE MODAL
    public function openCreate(): void
    {
        $this->reset([
            'name',
            'description',
            'selectedCategoryId',
        ]);

        $this->resetValidation();

        $this->showCreateModal = true;
    }

    // CREATE CATEGORY
    public function save(): void
    {
        $validated = $this->validate([
            'name' => 'required|string|max:100|unique:categories,name',
            'description' => 'nullable|string',
        ], [
            'name.required' => __('messages.categories.name_required'),
            'name.unique' => __('messages.categories.name_unique'),
        ]);

        DB::beginTransaction();

        try {
            Category::create($validated);

            DB::commit();

            $this->reset([
                'name',
                'description',
                'showCreateModal',
            ]);

            session()->flash(
                'success',
                __('messages.categories.created_success')
            );

        } catch (QueryException $e) {
            DB::rollBack();

            Log::error('Database error while creating category.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.operation_failed')
            );

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Unexpected error while creating category.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.operation_failed')
            );
        }
    }

    // OPEN EDIT MODAL
    public function edit(int $id): void
    {
        try {
            $category = Category::findOrFail($id);

            $this->selectedCategoryId = $category->id;
            $this->name = $category->name;
            $this->description = $category->description ?? '';

            $this->resetValidation();

            $this->showEditModal = true;

        } catch (\Throwable $e) {
            Log::error('Error while opening category edit form.', [
                'message' => $e->getMessage(),
                'category_id' => $id,
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.not_found')
            );
        }
    }

    // UPDATE CATEGORY
    public function update(): void
    {
        $category = Category::findOrFail($this->selectedCategoryId);

        $validated = $this->validate([
            'name' => 'required|string|max:100|unique:categories,name,' . $category->id,
            'description' => 'nullable|string',
        ], [
            'name.required' => __('messages.categories.name_required'),
            'name.unique' => __('messages.categories.name_unique'),
        ]);

        DB::beginTransaction();

        try {
            $category = Category::lockForUpdate()
                ->findOrFail($this->selectedCategoryId);

            $category->update($validated);

            DB::commit();

            $this->reset([
                'name',
                'description',
                'selectedCategoryId',
                'showEditModal',
            ]);

            session()->flash(
                'success',
                __('messages.categories.updated_success')
            );

        } catch (QueryException $e) {
            DB::rollBack();

            Log::error('Database error while updating category.', [
                'message' => $e->getMessage(),
                'category_id' => $this->selectedCategoryId,
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.operation_failed')
            );

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Unexpected error while updating category.', [
                'message' => $e->getMessage(),
                'category_id' => $this->selectedCategoryId,
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.operation_failed')
            );
        }
    }

    // CONFIRM DELETE
    public function confirmDelete(int $id): void
    {
        $this->selectedCategoryId = $id;

        $this->resetValidation();

        $this->showDeleteModal = true;
    }

    // DELETE CATEGORY
    public function delete(): void
    {
        if (! $this->selectedCategoryId) {
            session()->flash(
                'error',
                __('messages.categories.not_found')
            );

            return;
        }

        DB::beginTransaction();

        try {
            $category = Category::lockForUpdate()
                ->findOrFail($this->selectedCategoryId);

            if ($category->books()->exists()) {
                DB::rollBack();

                $this->addError(
                    'delete',
                    __('messages.categories.cannot_delete_in_use')
                );

                return;
            }

            $category->delete();

            DB::commit();

            $this->reset([
                'selectedCategoryId',
                'showDeleteModal',
            ]);

            session()->flash(
                'success',
                __('messages.categories.deleted_success')
            );

            $this->resetPage();

        } catch (QueryException $e) {
            DB::rollBack();

            Log::error('Database error while deleting category.', [
                'message' => $e->getMessage(),
                'category_id' => $this->selectedCategoryId,
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.operation_failed')
            );

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Unexpected error while deleting category.', [
                'message' => $e->getMessage(),
                'category_id' => $this->selectedCategoryId,
                'user_id' => auth()->id(),
            ]);

            session()->flash(
                'error',
                __('messages.categories.operation_failed')
            );
        }
    }
};
?>

<div class="flex flex-col gap-6">
    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.categories.title') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.categories.subtitle') }}
        </flux:text>
    </div>

    {{-- Notifikasi --}}
    @if (session()->has('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    @if (session()->has('error'))
        <flux:callout variant="danger" icon="exclamation-circle">
            {{ session('error') }}
        </flux:callout>
    @endif

    {{-- Toolbar --}}
    <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <div style="width:288px; max-width:100%;">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :placeholder="__('messages.categories.search_placeholder')"
                icon="magnifying-glass"
                clearable
            />
        </div>

        <div>
            <flux:button
                variant="primary"
                icon="plus"
                wire:click="openCreate"
            >
                {{ __('messages.categories.add_button') }}
            </flux:button>
        </div>
    </div>

    {{-- Modal Tambah Kategori --}}
    <flux:modal wire:model="showCreateModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ __('messages.categories.add_title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.categories.add_subtitle') }}
                </flux:text>
            </div>

            <flux:input
                :label="__('messages.categories.name_label')"
                wire:model="name"
                :placeholder="__('messages.categories.name_placeholder')"
            />

            <flux:textarea
                :label="__('messages.categories.description_optional')"
                wire:model="description"
                rows="3"
                :placeholder="__('messages.categories.description_placeholder')"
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
                    {{ __('messages.categories.save_button') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal Edit Kategori --}}
    <flux:modal wire:model="showEditModal" class="md:w-2xl">
        <form wire:submit="update" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ __('messages.categories.edit_title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.categories.edit_subtitle') }}
                </flux:text>
            </div>

            <flux:input
                :label="__('messages.categories.name_label')"
                wire:model="name"
                :placeholder="__('messages.categories.name_placeholder')"
            />

            <flux:textarea
                :label="__('messages.categories.description_optional')"
                wire:model="description"
                rows="3"
                :placeholder="__('messages.categories.description_placeholder')"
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
                    {{ __('messages.categories.delete_title') }}
                </flux:heading>

                <flux:text class="mt-2">
                    {{ __('messages.categories.delete_confirm') }}
                </flux:text>

                @error('delete')
                    <flux:callout
                        variant="danger"
                        icon="exclamation-circle"
                        class="mt-4"
                    >
                        {{ $message }}
                    </flux:callout>
                @enderror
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

    {{-- Tabel --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>
            <flux:table.columns>
                <flux:table.column style="padding-left:1.5rem;">
                    {{ __('messages.common.number') }}
                </flux:table.column>

                @foreach ([
                    'name' => __('messages.categories.col_name'),
                    'description' => __('messages.categories.col_description'),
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
                @forelse ($categories as $index => $category)
                    <flux:table.row :key="$category->id">
                        <flux:table.cell style="padding-left:1.5rem;">
                            {{ $categories->firstItem() + $index }}
                        </flux:table.cell>

                        <flux:table.cell class="font-medium">
                            {{ $category->name }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $category->description ?: '-' }}
                        </flux:table.cell>

                        <flux:table.cell align="end" style="padding-right:1.5rem;">
                            <div class="flex items-center justify-end gap-2">
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="pencil"
                                    wire:click="edit({{ $category->id }})"
                                    :tooltip="__('messages.categories.edit_tooltip')"
                                />

                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    wire:click="confirmDelete({{ $category->id }})"
                                    :tooltip="__('messages.categories.delete_tooltip')"
                                />
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell
                            colspan="4"
                            style="text-align:center; padding:2rem;"
                        >
                            {{ __('messages.categories.empty') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Pagination --}}
    <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <flux:text size="sm">
            @if ($categories->total() > 0)
                {{ __('messages.common.showing', [
                    'from' => $categories->firstItem(),
                    'to' => $categories->lastItem(),
                    'total' => $categories->total(),
                ]) }}
            @else
                {{ __('messages.common.no_data') }}
            @endif
        </flux:text>

        <div>
            {{ $categories->links() }}
        </div>
    </div>
</div>
