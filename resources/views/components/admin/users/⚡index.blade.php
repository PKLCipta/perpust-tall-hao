<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $roleFilter = '';

    public string $sortBy = 'created_at';
    public string $sortDirection = 'default';

    public bool $showCreateModal = false;
    public bool $showEditModal = false;
    public bool $showDeleteModal = false;

    public ?int $selectedUserId = null;

    public string $name = '';
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $role = 'peminjam';

    public string $editName = '';
    public string $editUsername = '';
    public string $editEmail = '';
    public string $editPassword = '';
    public string $editRole = 'peminjam';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    // SORTING
    public function sort(string $column, string $direction): void
    {
        $allowedColumns = [
            'name',
            'username',
            'email',
            'role',
            'created_at',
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
            'users' => User::query()
                ->when($this->search, function ($query) {
                    $query->where(function ($q) {
                        $q->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('username', 'like', '%' . $this->search . '%')
                            ->orWhere('email', 'like', '%' . $this->search . '%');
                    });
                })
                ->when($this->roleFilter, function ($query) {
                    $query->where('role', $this->roleFilter);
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

    // CREATE USER
    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'alpha_dash',
                'unique:users,username',
            ],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'in:admin,petugas,peminjam'],
        ], [], [
            'name' => __('messages.users.full_name'),
            'username' => __('Username'),
            'email' => __('messages.users.email'),
            'password' => __('messages.users.password'),
            'role' => __('messages.roles.label'),
        ]);

        DB::beginTransaction();

        try {
            User::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => $validated['role'],
            ]);

            DB::commit();

            $this->reset([
                'name',
                'username',
                'email',
                'password',
                'password_confirmation',
            ]);

            $this->role = 'peminjam';
            $this->showCreateModal = false;

            session()->flash('success', __('messages.users.created_success'));

        } catch (QueryException $e) {
            DB::rollBack();

            Log::error('Database error while creating user.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.operation_failed'));

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Unexpected error while creating user.', [
                'message' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.operation_failed'));
        }
    }

    // SHOW EDIT MODAL
    public function edit(int $id): void
    {
        try {
            $user = User::findOrFail($id);

            $this->selectedUserId = $user->id;
            $this->editName = $user->name;
            $this->editUsername = $user->username;
            $this->editEmail = $user->email;
            $this->editRole = $user->role;
            $this->editPassword = '';

            $this->resetValidation();

            $this->showEditModal = true;

        } catch (\Throwable $e) {
            Log::error('Error while opening user edit form.', [
                'message' => $e->getMessage(),
                'target_user_id' => $id,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.not_found'));
        }
    }

    // UPDATE USER
    public function update(): void
    {
        $user = User::findOrFail($this->selectedUserId);

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editUsername' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($user->id),
            ],
            'editEmail' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'editRole' => ['required', 'in:admin,petugas,peminjam'],
            'editPassword' => ['nullable', 'string', 'min:8'],
        ], [], [
            'editName' => __('messages.users.full_name'),
            'editUsername' => __('Username'),
            'editEmail' => __('messages.users.email'),
            'editRole' => __('messages.roles.label'),
            'editPassword' => __('messages.users.password'),
        ]);

        DB::beginTransaction();

        try {
            $user = User::lockForUpdate()->findOrFail($this->selectedUserId);

            $user->name = $validated['editName'];
            $user->username = $validated['editUsername'];
            $user->email = $validated['editEmail'];
            $user->role = $validated['editRole'];

            if (! empty($validated['editPassword'])) {
                $user->password = $validated['editPassword'];
            }

            $user->save();

            DB::commit();

            $this->showEditModal = false;
            $this->selectedUserId = null;

            $this->reset([
                'editName',
                'editUsername',
                'editEmail',
                'editPassword',
            ]);

            $this->editRole = 'peminjam';

            session()->flash('success', __('messages.users.updated_success'));

        } catch (QueryException $e) {
            DB::rollBack();

            Log::error('Database error while updating user.', [
                'message' => $e->getMessage(),
                'target_user_id' => $this->selectedUserId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.operation_failed'));

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Unexpected error while updating user.', [
                'message' => $e->getMessage(),
                'target_user_id' => $this->selectedUserId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.operation_failed'));
        }
    }

    // CONFIRM DELETE
    public function confirmDelete(int $id): void
    {
        $this->selectedUserId = $id;
        $this->showDeleteModal = true;
    }

    // DELETE USER
    public function delete(): void
    {
        if (! $this->selectedUserId) {
            session()->flash('error', __('messages.users.not_found'));
            return;
        }

        DB::beginTransaction();

        try {
            $user = User::lockForUpdate()->findOrFail($this->selectedUserId);

            if ($user->id === auth()->id()) {
                DB::rollBack();

                session()->flash('error', __('messages.users.cannot_delete_self'));

                $this->showDeleteModal = false;
                $this->selectedUserId = null;

                return;
            }

            $user->delete();

            DB::commit();

            $this->showDeleteModal = false;
            $this->selectedUserId = null;

            session()->flash('success', __('messages.users.deleted_success'));

            $this->resetPage();

        } catch (QueryException $e) {
            DB::rollBack();

            Log::error('Database error while deleting user.', [
                'message' => $e->getMessage(),
                'target_user_id' => $this->selectedUserId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.operation_failed'));

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Unexpected error while deleting user.', [
                'message' => $e->getMessage(),
                'target_user_id' => $this->selectedUserId,
                'user_id' => auth()->id(),
            ]);

            session()->flash('error', __('messages.users.operation_failed'));
        }
    }
};
?>

<div class="flex flex-col gap-6">
    {{-- Header --}}
    <div>
        <flux:heading size="xl">{{ __('messages.users.title') }}</flux:heading>
        <flux:text class="mt-1">
            {{ __('messages.users.subtitle') }}
        </flux:text>
    </div>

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
        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <div style="width:288px; max-width:100%;">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.users.search_placeholder')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div style="width:176px; max-width:100%;">
                <flux:select wire:model.live="roleFilter">
                    <flux:select.option value="">
                        {{ __('messages.roles.all') }}
                    </flux:select.option>
                    <flux:select.option value="admin">
                        {{ __('messages.roles.admin') }}
                    </flux:select.option>
                    <flux:select.option value="petugas">
                        {{ __('messages.roles.petugas') }}
                    </flux:select.option>
                    <flux:select.option value="peminjam">
                        {{ __('messages.roles.peminjam') }}
                    </flux:select.option>
                </flux:select>
            </div>
        </div>

        <div>
            <flux:button
                variant="primary"
                icon="plus"
                wire:click="$set('showCreateModal', true)"
            >
                {{ __('messages.users.add_button') }}
            </flux:button>
        </div>
    </div>

    {{-- Modal tambah pengguna --}}
    <flux:modal wire:model="showCreateModal" class="md:w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ __('messages.users.add_title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.users.add_subtitle') }}
                </flux:text>
            </div>

            <flux:input
                :label="__('messages.users.full_name')"
                wire:model="name"
                :placeholder="__('messages.users.full_name_placeholder')"
            />

            <flux:input
                :label="__('Username')"
                wire:model="username"
                placeholder="username"
            />

            <flux:input
                :label="__('messages.users.email')"
                type="email"
                wire:model="email"
                :placeholder="__('messages.users.email_placeholder')"
            />

            <flux:input
                :label="__('messages.users.password')"
                type="password"
                wire:model="password"
            />

            <flux:input
                :label="__('messages.users.password_confirmation')"
                type="password"
                wire:model="password_confirmation"
            />

            <flux:select
                :label="__('messages.roles.label')"
                wire:model="role"
            >
                <flux:select.option value="admin">
                    {{ __('messages.roles.admin') }}
                </flux:select.option>
                <flux:select.option value="petugas">
                    {{ __('messages.roles.petugas') }}
                </flux:select.option>
                <flux:select.option value="peminjam">
                    {{ __('messages.roles.peminjam') }}
                </flux:select.option>
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:button
                    type="button"
                    variant="ghost"
                    wire:click="$set('showCreateModal', false)"
                >
                    {{ __('messages.common.cancel') }}
                </flux:button>

                <flux:button type="submit" variant="primary">
                    {{ __('messages.users.save_button') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal edit pengguna --}}
    <flux:modal wire:model="showEditModal" class="md:w-2xl">
        <form wire:submit="update" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    {{ __('messages.users.edit_title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('messages.users.edit_subtitle') }}
                </flux:text>
            </div>

            <flux:input
                :label="__('messages.users.full_name')"
                wire:model="editName"
                :placeholder="__('messages.users.full_name_placeholder')"
            />

            <flux:input
                :label="__('Username')"
                wire:model="editUsername"
            />

            <flux:input
                :label="__('messages.users.email')"
                type="email"
                wire:model="editEmail"
                :placeholder="__('messages.users.email_placeholder')"
            />

            <flux:input
                :label="__('messages.users.new_password_optional')"
                type="password"
                wire:model="editPassword"
                :placeholder="__('messages.users.new_password_placeholder')"
            />

            <flux:select
                :label="__('messages.roles.label')"
                wire:model="editRole"
            >
                <flux:select.option value="admin">
                    {{ __('messages.roles.admin') }}
                </flux:select.option>
                <flux:select.option value="petugas">
                    {{ __('messages.roles.petugas') }}
                </flux:select.option>
                <flux:select.option value="peminjam">
                    {{ __('messages.roles.peminjam') }}
                </flux:select.option>
            </flux:select>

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

    {{-- Modal konfirmasi hapus --}}
    <flux:modal wire:model="showDeleteModal" class="md:w-[400px]">
        <div class="space-y-6">
            <div>
                <div class="mb-3 flex size-10 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/30">
                    <flux:icon.trash class="size-5 text-red-600 dark:text-red-400" />
                </div>

                <flux:heading size="lg">
                    {{ __('messages.users.delete_title') }}
                </flux:heading>

                <flux:text class="mt-2">
                    {{ __('messages.users.delete_confirm') }}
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

    {{-- Tabel --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>
            <flux:table.columns>
                @foreach ([
                    'name' => __('messages.users.col_name'),
                    'username' => __('Username'),
                    'email' => __('messages.users.col_email'),
                    'role' => __('messages.users.col_role'),
                    'created_at' => __('messages.users.col_created'),
                ] as $column => $label)
                    <flux:table.column
                        style="{{ $column === 'name' ? 'padding-left:1.5rem;' : '' }}"
                    >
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
                                    <flux:icon name="chevron-up" class="size-3.5" />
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
                                    <flux:icon name="chevron-down" class="size-3.5" />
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
                @forelse ($users as $user)
                    <flux:table.row :key="$user->id">
                        <flux:table.cell
                            class="font-medium"
                            style="padding-left:1.5rem;"
                        >
                            {{ $user->name }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $user->username }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $user->email }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge
                                size="sm"
                                :color="match ($user->role) {
                                    'admin' => 'blue',
                                    'petugas' => 'amber',
                                    default => 'green',
                                }"
                            >
                                {{ __('messages.roles.' . $user->role) }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $user->created_at->format('d/m/Y') }}
                        </flux:table.cell>

                        <flux:table.cell
                            align="end"
                            style="padding-right:1.5rem;"
                        >
                            <div class="flex items-center justify-end gap-2">
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="pencil"
                                    wire:click="edit({{ $user->id }})"
                                    :tooltip="__('messages.users.edit_tooltip')"
                                />

                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    wire:click="confirmDelete({{ $user->id }})"
                                    :tooltip="__('messages.users.delete_tooltip')"
                                />
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell
                            colspan="6"
                            style="text-align:center; padding:2rem;"
                        >
                            {{ __('messages.users.empty') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Pagination --}}
    <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
        <flux:text size="sm">
            @if ($users->total() > 0)
                {{ __('messages.common.showing', [
                    'from' => $users->firstItem(),
                    'to' => $users->lastItem(),
                    'total' => $users->total(),
                ]) }}
            @else
                {{ __('messages.common.no_data') }}
            @endif
        </flux:text>

        <div>
            {{ $users->links() }}
        </div>
    </div>
</div>