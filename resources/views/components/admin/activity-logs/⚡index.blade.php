
<?php

use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Database\Eloquent\Builder;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $logName = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedLogName(): void
    {
        $this->resetPage();
    }

    public function getActivitiesProperty()
    {
        return Activity::query()
            ->with('causer')
            ->when($this->search, function (Builder $query) {
                $query->where(function (Builder $query) {
                    $query->where('description', 'like', '%' . $this->search . '%')
                        ->orWhereHasMorph(
                            'causer',
                            ['App\Models\User'],
                            function (Builder $query) {
                                $query->where('name', 'like', '%' . $this->search . '%')
                                    ->orWhere('email', 'like', '%' . $this->search . '%');
                            }
                        );
                });
            })
            ->when($this->logName, fn (Builder $query) =>
                $query->where('log_name', $this->logName)
            )
            ->latest()
            ->paginate(10);
    }

    public function getLogNamesProperty()
    {
        return Activity::query()
            ->select('log_name')
            ->whereNotNull('log_name')
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name');
    }

    public function getEventLabel(string $event): string
    {
        return match ($event) {
            'created' => __('messages.event_created'),
            'updated' => __('messages.event_updated'),
            'deleted' => __('messages.event_deleted'),
            'login' => __('messages.event_login'),
            'logout' => __('messages.event_logout'),
            'approved' => __('messages.event_approved'),
            'rejected' => __('messages.event_rejected'),
            'returned' => __('messages.event_returned'),
            'cancelled' => __('messages.event_cancelled'),
            'return_requested' => __('messages.event_return_requested'),
            'borrow_requested' => __('messages.event_borrow_requested'),
            default => $event ? ucfirst($event) : __('messages.activity'),
        };
    }
};
?>

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.activity_logs') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.activity_logs_description') }}
        </flux:text>
    </div>

    {{-- Toolbar --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-3 flex-wrap">

            <div class="w-80 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.search_activity_user')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div class="w-52 max-w-full">
                <flux:select wire:model.live="logName">
                    <flux:select.option value="">
                        {{ __('messages.all_categories') }}
                    </flux:select.option>

                    @foreach ($this->logNames as $name)
                        <flux:select.option value="{{ $name }}">
                            {{ $name === 'authentication'
                                ? __('messages.authentication')
                                : ucfirst($name) }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

        </div>
    </div>

    {{-- Tabel --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>
            <flux:table.columns>
                <flux:table.column style="padding-left:1.5rem;">
                    {{ __('messages.time') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.user') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.activity') }}
                </flux:table.column>

                <flux:table.column align="end" style="padding-right:1.5rem;">
                    {{ __('messages.detail') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->activities as $activity)
                    <flux:table.row :key="$activity->id">

                        <flux:table.cell style="padding-left:1.5rem; white-space:nowrap;">
                            <div>
                                {{ $activity->created_at->format('d/m/Y') }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $activity->created_at->format('H:i:s') }}
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            @if ($activity->causer)
                                <div class="font-medium">
                                    {{ $activity->causer->name }}
                                </div>

                                <div class="text-xs text-zinc-500">
                                    {{ $activity->causer->email }}
                                </div>
                            @else
                                <span class="text-zinc-500">
                                    {{ __('messages.system') }}
                                </span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $activity->description }}
                        </flux:table.cell>

                        <flux:table.cell align="end" style="padding-right:1.5rem;">
                            <flux:modal.trigger name="activity-detail-{{ $activity->id }}">
                                <flux:button size="sm" variant="ghost" icon="eye">
                                    {{ __('messages.detail') }}
                                </flux:button>
                            </flux:modal.trigger>
                        </flux:table.cell>

                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4" style="text-align:center; padding:2rem;">
                            {{ __('messages.no_activity_found') }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Modal Detail --}}
    @foreach ($this->activities as $activity)
        <flux:modal
            wire:key="modal-{{ $activity->id }}"
            name="activity-detail-{{ $activity->id }}"
            class="md:w-[600px]"
        >
            <div class="space-y-4">

                <div>
                    <flux:heading size="lg">
                        {{ __('messages.activity_detail') }}
                    </flux:heading>

                    <flux:text class="mt-1">
                        {{ $activity->created_at->format('d/m/Y H:i:s') }}
                    </flux:text>
                </div>

                <flux:separator />

                <div class="space-y-2 text-sm">

                    <div>
                        <span class="font-medium">
                            {{ __('messages.activity') }}:
                        </span>

                        {{ $activity->description }}
                    </div>

                    <div>
                        <span class="font-medium">
                            {{ __('messages.performed_by') }}:
                        </span>

                        {{ $activity->causer?->name ?? __('messages.system') }}
                    </div>

                    <div>
                        <span class="font-medium">
                            {{ __('messages.category') }}:
                        </span>

                        {{ $activity->log_name === 'authentication'
                            ? __('messages.authentication')
                            : ($activity->log_name ?? '-') }}
                    </div>

                    <div>
                        <span class="font-medium">
                            {{ __('messages.event') }}:
                        </span>

                        {{ $this->getEventLabel($activity->event ?? '') }}
                    </div>

                    <div>
                        <span class="font-medium">
                            {{ __('messages.ip_address') }}:
                        </span>

                        {{ $activity->properties['ip_address'] ?? '-' }}
                    </div>

                </div>

                @if ($activity->properties->isNotEmpty())
                    <div>
                        <flux:heading size="sm" class="mb-2">
                            {{ __('messages.data_changes') }}
                        </flux:heading>

                        <pre class="max-h-64 overflow-auto rounded-lg bg-zinc-100 p-3 text-xs dark:bg-zinc-800">{{ json_encode($activity->properties->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                @endif

                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button variant="primary">
                            {{ __('messages.close') }}
                        </flux:button>
                    </flux:modal.close>
                </div>

            </div>
        </flux:modal>
    @endforeach

    {{-- Pagination --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">

        <flux:text size="sm">
            @if ($this->activities->total() > 0)
                {{ __('messages.showing') }}
                {{ $this->activities->firstItem() }} -
                {{ $this->activities->lastItem() }}
                {{ __('messages.of') }}
                {{ $this->activities->total() }}
                {{ __('messages.activities') }}
            @else
                {{ __('messages.no_activity_data') }}
            @endif
        </flux:text>

        <div>
            {{ $this->activities->links() }}
        </div>

    </div>

</div>
