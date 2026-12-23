<?php

use App\Models\Loan;
use App\Models\User;
use App\Models\Book;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $statusFilter = '';
    public string $startDate = '';
    public string $endDate = '';

    public string $sortBy = 'created_at';
    public string $sortDirection = 'default';

    public function mount(): void
    {
        $this->startDate = now()->startOfMonth()->toDateString();
        $this->endDate = now()->toDateString();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function applyFilters(): void
    {
        $this->validate(
            [
                'startDate' => ['required', 'date'],
                'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            ],
            [
                'startDate.required' => __('messages.analytics.validation.start_date_required'),
                'startDate.date' => __('messages.analytics.validation.start_date_invalid'),
                'endDate.required' => __('messages.analytics.validation.end_date_required'),
                'endDate.date' => __('messages.analytics.validation.end_date_invalid'),
                'endDate.after_or_equal' => __('messages.analytics.validation.end_date_after_start'),
            ],
            [
                'startDate' => __('messages.analytics.start_date'),
                'endDate' => __('messages.analytics.end_date'),
            ],
        );

        $this->resetPage();
    }

    public function sort(string $column, string $direction): void
    {
        $allowedColumns = [
            'borrower',
            'book_title',
            'quantity',
            'loan_date',
            'due_date',
            'status',
        ];

        if (
            ! in_array($column, $allowedColumns, true) ||
            ! in_array($direction, ['asc', 'desc'], true)
        ) {
            return;
        }

        $this->sortBy = $column;
        $this->sortDirection = $direction;

        $this->resetPage();
    }

    public function sortDirectionFor(string $column): string
    {
        if ($this->sortBy !== $column || $this->sortDirection === 'default') {
            return 'default';
        }

        return $this->sortDirection;
    }

    /**
     * Query utama untuk tabel dan export.
     */
    private function filteredLoansQuery(): Builder
    {
        $query = Loan::query()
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
            ->when($this->startDate, function ($query) {
                $query->whereDate('loan_date', '>=', $this->startDate);
            })
            ->when($this->endDate, function ($query) {
                $query->whereDate('loan_date', '<=', $this->endDate);
            });

        if ($this->sortDirection === 'default') {
            return $query
                ->latest('loans.created_at')
                ->orderBy('loans.id', 'desc');
        }

        $direction = $this->sortDirection;

        $query = match ($this->sortBy) {
            'borrower' => $query->orderBy(
                User::query()
                    ->select('name')
                    ->whereColumn('users.id', 'loans.user_id'),
                $direction
            ),

            'book_title' => $query->orderBy(
                Book::query()
                    ->select('title')
                    ->whereColumn('books.id', 'loans.book_id'),
                $direction
            ),

            'quantity' => $query->orderBy('loans.quantity', $direction),
            'loan_date' => $query->orderBy('loans.loan_date', $direction),
            'due_date' => $query->orderBy('loans.due_date', $direction),
            'status' => $query->orderBy('loans.status', $direction),

            default => $query->latest('loans.created_at'),
        };

        return $query->orderBy('loans.id', 'desc');
    }

    private function statusLabel(string $status): string
    {
        $statuses = [
            'pending',
            'approved',
            'rejected',
            'cancellation_requested',
            'cancelled',
            'returned',
        ];

        return in_array($status, $statuses, true)
            ? __('messages.status.' . $status)
            : __('messages.status.unknown');
    }

    /**
     * Export PDF menggunakan TCPDF.
     */
    public function exportPdf()
    {
        try {
            $loans = $this->filteredLoansQuery()->get();

            if ($loans->isEmpty()) {
                session()->flash('error', __('messages.no_loan_data'));

                return null;
            }

            $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);

            $pdf->SetCreator(config('app.name'));
            $pdf->SetAuthor(config('app.name'));
            $pdf->SetTitle(__('messages.library_loan_report'));
            $pdf->SetMargins(10, 15, 10);
            $pdf->SetAutoPageBreak(true, 15);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->AddPage();

            $period = \Carbon\Carbon::parse($this->startDate)->format('d/m/Y')
                . ' - '
                . \Carbon\Carbon::parse($this->endDate)->format('d/m/Y');

            $html = '
                <h2 style="text-align:center;">' . e(config('app.name')) . '</h2>
                <h3 style="text-align:center;">' . e(__('messages.library_loan_report')) . '</h3>
                <p style="text-align:center;">' . e($period) . '</p>
                <p>' . e(__('messages.printed_at')) . ': '
                    . now()->format('d/m/Y H:i') . '</p>

                <table border="1" cellpadding="5">
                    <thead>
                        <tr style="font-weight:bold; background-color:#eeeeee;">
                            <th width="5%">No.</th>
                            <th width="17%">' . e(__('messages.loans.col_borrower')) . '</th>
                            <th width="18%">' . e(__('messages.loans.col_book_title')) . '</th>
                            <th width="7%">' . e(__('messages.loans.col_quantity')) . '</th>
                            <th width="11%">' . e(__('messages.loans.col_loan_date')) . '</th>
                            <th width="11%">' . e(__('messages.loans.col_due_date')) . '</th>
                            <th width="11%">Tanggal Kembali</th>
                            <th width="10%">' . e(__('messages.loans.col_status')) . '</th>
                            <th width="10%">Denda</th>
                        </tr>
                    </thead>
                    <tbody>';

            foreach ($loans as $index => $loan) {
                $returnDate = $loan->return_date
                    ? $loan->return_date->format('d/m/Y')
                    : '-';

                $fine = number_format((float) ($loan->fine ?? 0), 0, ',', '.');

                $html .= '
                    <tr>
                        <td>' . ($index + 1) . '</td>
                        <td>' . e($loan->user?->name ?? '-') . '</td>
                        <td>' . e($loan->book?->title ?? '-') . '</td>
                        <td align="center">' . (int) $loan->quantity . '</td>
                        <td>' . ($loan->loan_date?->format('d/m/Y') ?? '-') . '</td>
                        <td>' . ($loan->due_date?->format('d/m/Y') ?? '-') . '</td>
                        <td>' . e($returnDate) . '</td>
                        <td>' . e($this->statusLabel($loan->status)) . '</td>
                        <td align="right">' . e($fine) . '</td>
                    </tr>';
            }

            $html .= '
                    </tbody>
                </table>';

            $pdf->writeHTML($html, true, false, true, false, '');

            $filename = 'loan-report-' . now()->format('Ymd-His') . '.pdf';

            return response()->streamDownload(
                fn () => print($pdf->Output($filename, 'S')),
                $filename
            );
        } catch (\Throwable $exception) {
            report($exception);

            session()->flash('error', __('messages.loan_export_failed'));

            return null;
        }
    }

    /**
     * Export Excel menggunakan PhpSpreadsheet.
     */
    public function exportExcel()
    {
        $tempFile = null;

        try {
            $loans = $this->filteredLoansQuery()->get();

            if ($loans->isEmpty()) {
                session()->flash('error', __('messages.no_loan_data'));

                return null;
            }

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            $sheet->setTitle('Laporan Peminjaman');

            $sheet->mergeCells('A1:I1');
            $sheet->setCellValue('A1', config('app.name'));

            $sheet->mergeCells('A2:I2');
            $sheet->setCellValue('A2', __('messages.library_loan_report'));

            $sheet->mergeCells('A3:I3');
            $sheet->setCellValue(
                'A3',
                \Carbon\Carbon::parse($this->startDate)->format('d/m/Y')
                . ' - '
                . \Carbon\Carbon::parse($this->endDate)->format('d/m/Y')
            );

            $sheet->setCellValue('A4', __('messages.printed_at') . ': ' . now()->format('d/m/Y H:i'));

            $headers = [
                'No.',
                __('messages.loans.col_borrower'),
                __('messages.loans.col_book_title'),
                __('messages.loans.col_quantity'),
                __('messages.loans.col_loan_date'),
                __('messages.loans.col_due_date'),
                'Tanggal Kembali',
                __('messages.loans.col_status'),
                'Denda',
            ];

            $sheet->fromArray($headers, null, 'A6');

            $rows = [];

            foreach ($loans as $index => $loan) {
                $rows[] = [
                    $index + 1,
                    $loan->user?->name ?? '-',
                    $loan->book?->title ?? '-',
                    (int) $loan->quantity,
                    $loan->loan_date?->format('d/m/Y') ?? '-',
                    $loan->due_date?->format('d/m/Y') ?? '-',
                    $loan->return_date?->format('d/m/Y') ?? '-',
                    $this->statusLabel($loan->status),
                    (float) ($loan->fine ?? 0),
                ];
            }

            $sheet->fromArray($rows, null, 'A7');

            $sheet->getStyle('A1:I2')->getFont()->setBold(true);
            $sheet->getStyle('A6:I6')->getFont()->setBold(true);
            $sheet->getStyle('A6:I6')->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE5E7EB');

            $sheet->getStyle('A6:I' . (6 + count($rows)))
                ->getBorders()->getAllBorders()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

            $sheet->getStyle('D7:D' . (6 + count($rows)))
                ->getNumberFormat()
                ->setFormatCode('0');

            $sheet->getStyle('I7:I' . (6 + count($rows)))
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0');

            foreach (range('A', 'I') as $column) {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }

            $sheet->freezePane('A7');
            $sheet->setAutoFilter('A6:I' . (6 + count($rows)));

            $writer = new Xlsx($spreadsheet);

            $tempFile = tempnam(sys_get_temp_dir(), 'loan-report-');

            $writer->save($tempFile);

            $filename = 'loan-report-' . now()->format('Ymd-His') . '.xlsx';

            return response()
                ->download(
                    $tempFile,
                    $filename,
                    [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ]
                )
                ->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            report($exception);

            if ($tempFile && file_exists($tempFile)) {
                unlink($tempFile);
            }

            session()->flash('error', __('messages.loan_export_failed'));

            return null;
        }
    }

    public function with(): array
    {
        return [
            'loans' => $this->filteredLoansQuery()->paginate(10),
        ];
    }
};
?>

@php
    $statusColors = [
        'pending' => 'amber',
        'approved' => 'green',
        'rejected' => 'red',
        'cancellation_requested' => 'amber',
        'cancelled' => 'red',
        'returned' => 'blue',
    ];

    $statusOptions = [
        'pending' => 'pending_filter',
        'approved' => 'approved',
        'rejected' => 'rejected',
        'cancellation_requested' => 'cancellation_requested',
        'cancelled' => 'cancelled',
        'returned' => 'returned',
    ];

    $sortableColumns = [
        'borrower' => 'col_borrower',
        'book_title' => 'col_book_title',
        'quantity' => 'col_quantity',
        'loan_date' => 'col_loan_date',
        'due_date' => 'col_due_date',
        'status' => 'col_status',
    ];
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">{{ __('messages.loans.title') }}</flux:heading>
        <flux:text class="mt-1">{{ __('messages.loans.subtitle') }}</flux:text>
    </div>

    @if (session('success'))
        <flux:callout variant="success" icon="check-circle">
            {{ session('success') }}
        </flux:callout>
    @endif

    @if (session('error'))
        <flux:callout variant="danger" icon="x-circle">
            {{ session('error') }}
        </flux:callout>
    @endif

    {{-- Toolbar --}}
    <div class="flex flex-wrap items-end justify-between gap-4">

        <div style="display:flex; flex-wrap:wrap; align-items:flex-end; gap:.75rem;">

            <div class="w-80 max-w-full" style="display:flex; flex-direction:column; gap:.5rem;">
                <flux:label>Pencarian</flux:label>

                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.loans.search_placeholder')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div class="w-56 max-w-full" style="display:flex; flex-direction:column; gap:.5rem;">
                <flux:label>{{ __('messages.loans.col_status') }}</flux:label>

                <flux:select wire:model.live="statusFilter">
                    <flux:select.option value="">
                        {{ __('messages.status.all') }}
                    </flux:select.option>

                    @foreach ($statusOptions as $value => $labelKey)
                        <flux:select.option value="{{ $value }}">
                            {{ __("messages.status.{$labelKey}") }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-44" style="display:flex; flex-direction:column; gap:.5rem;">
                <flux:label>{{ __('messages.analytics.start_date') }}</flux:label>
                <flux:input type="date" wire:model="startDate" />
            </div>

            <div class="w-44" style="display:flex; flex-direction:column; gap:.5rem;">
                <flux:label>{{ __('messages.analytics.end_date') }}</flux:label>
                <flux:input type="date" wire:model="endDate" />
            </div>

            <div style="display:flex; flex-direction:column; gap:.5rem;">
                <flux:label style="visibility:hidden;" aria-hidden="true">&nbsp;</flux:label>

                <flux:button wire:click="applyFilters" variant="primary">
                    {{ __('messages.analytics.apply_filter') }}
                </flux:button>
            </div>

        </div>

        {{-- Export --}}
        <div class="flex flex-wrap gap-2">
            <flux:button wire:click="exportPdf" variant="outline" icon="document-text">
                Export PDF
            </flux:button>

            <flux:button wire:click="exportExcel" variant="outline" icon="document-arrow-down">
                Export Excel
            </flux:button>
        </div>

    </div>

    {{-- Error tanggal --}}
    @if ($errors->hasAny(['startDate', 'endDate']))
        <div class="-mt-3">
            <flux:error name="startDate" />
            <flux:error name="endDate" />
        </div>
    @endif

    {{-- Tabel --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>
            <flux:table.columns>
                <flux:table.column style="padding-left:1.5rem;">
                    {{ __('messages.common.number') }}
                </flux:table.column>

                @foreach ($sortableColumns as $column => $labelKey)
                    <flux:table.column :style="$loop->last ? 'padding-right:1.5rem;' : null">
                        <div class="flex items-center gap-2">
                            <span>{{ __("messages.loans.{$labelKey}") }}</span>

                            <span class="inline-flex flex-col leading-none">
                                <button
                                    type="button"
                                    wire:click="sort('{{ $column }}', 'asc')"
                                    title="Ascending"
                                    aria-label="Ascending"
                                    class="{{ $this->sortDirectionFor($column) === 'asc'
                                        ? 'text-blue-600'
                                        : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' }}"
                                >
                                    <flux:icon name="chevron-up" class="size-3" />
                                </button>

                                <button
                                    type="button"
                                    wire:click="sort('{{ $column }}', 'desc')"
                                    title="Descending"
                                    aria-label="Descending"
                                    class="{{ $this->sortDirectionFor($column) === 'desc'
                                        ? 'text-blue-600'
                                        : 'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' }}"
                                >
                                    <flux:icon name="chevron-down" class="size-3" />
                                </button>
                            </span>
                        </div>
                    </flux:table.column>
                @endforeach
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($loans as $loan)
                    @php
                        $statusColor = $statusColors[$loan->status] ?? 'zinc';

                        $statusLabel = array_key_exists($loan->status, $statusColors)
                            ? __('messages.status.' . $loan->status)
                            : __('messages.status.unknown');
                    @endphp

                    <flux:table.row :key="$loan->id">

                        <flux:table.cell style="padding-left:1.5rem;">
                            {{ $loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $loan->user?->name ?? '-' }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $loan->user?->email ?? '-' }}
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->book?->title ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->quantity }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->loan_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->due_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell style="padding-right:1.5rem;">
                            <flux:badge size="sm" :color="$statusColor">
                                {{ $statusLabel }}
                            </flux:badge>
                        </flux:table.cell>

                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7" style="text-align:center; padding:2rem;">
                            {{ __('messages.loans.empty') }}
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
                {{ __('messages.common.showing', [
                    'from' => $loans->firstItem(),
                    'to' => $loans->lastItem(),
                    'total' => $loans->total(),
                ]) }}
            @else
                {{ __('messages.common.no_data') }}
            @endif
        </flux:text>

        <div>{{ $loans->links() }}</div>
    </div>

</div>