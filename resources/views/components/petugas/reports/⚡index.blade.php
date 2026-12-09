
<?php

use App\Models\Loan;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\Log;
use Throwable;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = '';
    public string $startDate = '';
    public string $endDate = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStartDate(): void
    {
        $this->resetPage();
    }

    public function updatedEndDate(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset([
            'search',
            'statusFilter',
            'startDate',
            'endDate',
        ]);

        $this->resetPage();
    }

    /**
     * Query utama untuk tabel, statistik, PDF, dan Excel.
     */
    private function filteredLoansQuery(bool $includeStatus = true)
    {
        return Loan::query()
            ->with(['user', 'book'])
            ->when($this->search !== '', function ($query) {
                $query->where(function ($q) {
                    $q->whereHas('user', function ($userQuery) {
                        $userQuery->where('name', 'like', '%' . $this->search . '%')
                            ->orWhere('email', 'like', '%' . $this->search . '%');
                    })->orWhereHas('book', function ($bookQuery) {
                        $bookQuery->where('title', 'like', '%' . $this->search . '%');
                    });
                });
            })
            ->when($this->startDate !== '', function ($query) {
                $query->whereDate('loan_date', '>=', $this->startDate);
            })
            ->when($this->endDate !== '', function ($query) {
                $query->whereDate('loan_date', '<=', $this->endDate);
            })
            ->when($includeStatus && $this->statusFilter !== '', function ($query) {
                $query->where('status', $this->statusFilter);
            });
    }

    /**
     * Label status sesuai bahasa aktif.
     */
    private function statusLabel(string $status): string
    {
        return match ($status) {
            'pending' => __('messages.waiting_approval'),
            'approved' => __('messages.currently_borrowed'),
            'rejected' => __('messages.rejected'),
            'return_requested' => __('messages.waiting_verification'),
            'returned' => __('messages.already_returned'),
            'cancelled' => __('messages.cancelled'),
            default => __('messages.unknown'),
        };
    }

    /**
     * Export PDF menggunakan TCPDF.
     */
    public function exportPdf()
{
    $tempFile = null;

    try {
        $loans = $this->filteredLoansQuery()
            ->latest('loan_date')
            ->get();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle(__('messages.loan_report'));

        // Judul laporan.
        $sheet->mergeCells('A1:I1');

        $sheet->setCellValue(
            'A1',
            __('messages.library_loan_report')
        );

        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
            ],
            'alignment' => [
                'horizontal' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(30);

        // Informasi laporan.
        $sheet->mergeCells('A2:I2');

        $sheet->setCellValue(
            'A2',
            __('messages.printed_at') . ': ' . now()->format('d/m/Y H:i')
        );

        $sheet->getStyle('A2:I2')->getAlignment()
            ->setHorizontal(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
            );

        // Header tabel.
        $headers = [
            __('messages.number'),
            __('messages.borrower'),
            __('messages.book_title'),
            __('messages.quantity'),
            __('messages.loan_date'),
            __('messages.due_date'),
            __('messages.return_date'),
            __('messages.status_label'),
            __('messages.fine'),
        ];

        $sheet->fromArray($headers, null, 'A4');

        $sheet->getStyle('A4:I4')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' =>
                    \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB'],
            ],
            'alignment' => [
                'horizontal' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Isi data.
        $row = 5;

        foreach ($loans as $index => $loan) {
            $sheet->fromArray([
                $index + 1,
                $loan->user?->name ?? '-',
                $loan->book?->title ?? '-',
                (int) $loan->quantity,
                $loan->loan_date?->format('d/m/Y') ?? '-',
                $loan->due_date?->format('d/m/Y') ?? '-',
                $loan->return_date?->format('d/m/Y') ?? '-',
                $this->statusLabel((string) $loan->status),
                (int) ($loan->fine_amount ?? 0),
            ], null, 'A' . $row);

            $row++;
        }

        if ($loans->isEmpty()) {
            $sheet->setCellValue('A5', __('messages.no_loan_data'));
            $sheet->mergeCells('A5:I5');
        }

        $lastRow = max(4, $row - 1);

        $sheet->getStyle('A4:I' . $lastRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' =>
                        \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);

        if ($loans->isNotEmpty()) {
            $sheet->getStyle('I5:I' . $lastRow)
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0');

            $sheet->getStyle('A5:A' . $lastRow)
                ->getAlignment()
                ->setHorizontal(
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
                );

            $sheet->getStyle('D5:D' . $lastRow)
                ->getAlignment()
                ->setHorizontal(
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
                );
        }
        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->freezePane('A5');

        if ($loans->isNotEmpty()) {
            $sheet->setAutoFilter('A4:I' . $lastRow);
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'loan-report-' . now()->format('Ymd-His') . '.xlsx';
        $tempFile = tempnam(sys_get_temp_dir(), 'loan-report-');

        if ($tempFile === false) {
            throw new \RuntimeException('Gagal membuat file sementara.');
        }

        $writer->save($tempFile);

        $spreadsheet->disconnectWorksheets();

        return response()->download(
            $tempFile,
            $filename,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        )->deleteFileAfterSend(true);

    } catch (\Throwable $e) {
        if ($tempFile && file_exists($tempFile)) {
            @unlink($tempFile);
        }

        Log::error('Gagal mengekspor laporan peminjaman ke Excel.', [
            'user_id' => auth()->id(),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        session()->flash('error', __('messages.loan_export_failed'));

        return null;
    }
}

    /**
     * Export Excel menggunakan PhpSpreadsheet.
     */
    public function exportExcel()
    {
        $loans = $this->filteredLoansQuery()
            ->latest('loan_date')
            ->get();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle(__('messages.loan_report'));

        // Judul laporan.
        $sheet->mergeCells('A1:I1');

        $sheet->setCellValue(
            'A1',
            __('messages.library_loan_report')
        );

        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
            ],
            'alignment' => [
                'horizontal' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(30);

        // Informasi laporan.
        $sheet->mergeCells('A2:I2');

        $sheet->setCellValue(
            'A2',
            __('messages.printed_at') . ': ' . now()->format('d/m/Y H:i')
        );

        $sheet->getStyle('A2:I2')->getAlignment()
            ->setHorizontal(
                \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
            );

        // Header tabel.
        $headers = [
            __('messages.number'),
            __('messages.borrower'),
            __('messages.book_title'),
            __('messages.quantity'),
            __('messages.loan_date'),
            __('messages.due_date'),
            __('messages.return_date'),
            __('messages.status_label'),
            __('messages.fine'),
        ];

        $sheet->fromArray($headers, null, 'A4');

        $sheet->getStyle('A4:I4')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' =>
                    \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB'],
            ],
            'alignment' => [
                'horizontal' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' =>
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);

        // Isi data.
        $row = 5;

        foreach ($loans as $index => $loan) {
            $sheet->fromArray([
                $index + 1,
                $loan->user?->name ?? '-',
                $loan->book?->title ?? '-',
                (int) $loan->quantity,
                $loan->loan_date?->format('d/m/Y') ?? '-',
                $loan->due_date?->format('d/m/Y') ?? '-',
                $loan->return_date?->format('d/m/Y') ?? '-',
                $this->statusLabel((string) $loan->status),
                (int) ($loan->fine_amount ?? 0),
            ], null, 'A' . $row);

            $row++;
        }

        if ($loans->isEmpty()) {
            $sheet->setCellValue('A5', __('messages.no_loan_data'));
            $sheet->mergeCells('A5:I5');
        }

        $lastRow = max(4, $row - 1);

        // Border tabel.
        $sheet->getStyle('A4:I' . $lastRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' =>
                        \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);

        // Format angka denda.
        if ($loans->isNotEmpty()) {
            $sheet->getStyle('I5:I' . $lastRow)
                ->getNumberFormat()
                ->setFormatCode('"Rp" #,##0');

            $sheet->getStyle('A5:A' . $lastRow)
                ->getAlignment()
                ->setHorizontal(
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
                );

            $sheet->getStyle('D5:D' . $lastRow)
                ->getAlignment()
                ->setHorizontal(
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
                );
        }

        // Lebar kolom otomatis.
        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        // Header tetap terlihat saat scroll.
        $sheet->freezePane('A5');

        // Filter tabel.
        if ($loans->isNotEmpty()) {
            $sheet->setAutoFilter('A4:I' . $lastRow);
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $filename = 'loan-report-' . now()->format('Ymd-His') . '.xlsx';

        return response()->streamDownload(
            function () use ($writer) {
                $writer->save('php://output');
            },
            $filename,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }

    /**
     * Data halaman dan statistik.
     */
    public function with(): array
    {
        $baseQuery = $this->filteredLoansQuery(false);

        $statistics = [
            'total' => (clone $baseQuery)->count(),

            'pending' => (clone $baseQuery)
                ->where('status', 'pending')
                ->count(),

            'approved' => (clone $baseQuery)
                ->where('status', 'approved')
                ->count(),

            'returned' => (clone $baseQuery)
                ->where('status', 'returned')
                ->count(),

            'return_requested' => (clone $baseQuery)
                ->where('status', 'return_requested')
                ->count(),
        ];

        return [
            'loans' => $this->filteredLoansQuery()
                ->latest('loan_date')
                ->paginate(10),

            'statistics' => $statistics,
        ];
    }
};
?>

<div class="flex w-full min-w-0 flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">
            {{ __('messages.loan_report') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('messages.loan_report_description') }}
        </flux:text>
    </div>

    {{-- Statistik --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:16px;">

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text>
                {{ __('messages.total_loans') }}
            </flux:text>

            <flux:heading size="xl" class="mt-2">
                {{ number_format($statistics['total']) }}
            </flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text>
                {{ __('messages.waiting_approval') }}
            </flux:text>

            <flux:heading size="xl" class="mt-2">
                {{ number_format($statistics['pending']) }}
            </flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text>
                {{ __('messages.currently_borrowed') }}
            </flux:text>

            <flux:heading size="xl" class="mt-2">
                {{ number_format($statistics['approved']) }}
            </flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text>
                {{ __('messages.already_returned') }}
            </flux:text>

            <flux:heading size="xl" class="mt-2">
                {{ number_format($statistics['returned']) }}
            </flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text>
                {{ __('messages.waiting_verification') }}
            </flux:text>

            <flux:heading size="xl" class="mt-2">
                {{ number_format($statistics['return_requested']) }}
            </flux:heading>
        </div>

    </div>

    {{-- Filter dan Export --}}
    <div class="flex items-end justify-between gap-3 flex-wrap">

        <div class="flex items-end gap-3 flex-wrap">

            <div class="w-64 max-w-full">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.search_borrower_book')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div class="w-52 max-w-full">
                <flux:select wire:model.live="statusFilter">

                    <flux:select.option value="">
                        {{ __('messages.all_statuses') }}
                    </flux:select.option>

                    <flux:select.option value="pending">
                        {{ __('messages.waiting_approval') }}
                    </flux:select.option>

                    <flux:select.option value="approved">
                        {{ __('messages.currently_borrowed') }}
                    </flux:select.option>

                    <flux:select.option value="rejected">
                        {{ __('messages.rejected') }}
                    </flux:select.option>

                    <flux:select.option value="return_requested">
                        {{ __('messages.waiting_verification') }}
                    </flux:select.option>

                    <flux:select.option value="returned">
                        {{ __('messages.already_returned') }}
                    </flux:select.option>

                    <flux:select.option value="cancelled">
                        {{ __('messages.cancelled') }}
                    </flux:select.option>

                </flux:select>
            </div>

            <div class="w-44 max-w-full">
                <flux:input
                    type="date"
                    wire:model.live="startDate"
                    :label="__('messages.start_date')"
                />
            </div>

            <div class="w-44 max-w-full">
                <flux:input
                    type="date"
                    wire:model.live="endDate"
                    :label="__('messages.end_date')"
                />
            </div>

            <flux:button
                wire:click="resetFilters"
                variant="ghost"
                icon="arrow-path"
            >
                {{ __('messages.reset') }}
            </flux:button>

        </div>

        {{-- Tombol Export --}}
        <div class="flex items-center gap-2 flex-wrap">

            <flux:button
                wire:click="exportPdf"
                variant="primary"
                icon="document-text"
            >
                {{ __('messages.export_pdf') }}
            </flux:button>

            <flux:button
                wire:click="exportExcel"
                variant="primary"
                icon="document-text"
            >
                {{ __('messages.export_excel') }}
            </flux:button>

        </div>

    </div>

    {{-- Tabel laporan --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">

        <flux:table>

            <flux:table.columns>

                <flux:table.column style="padding-left:1.5rem;">
                    {{ __('messages.number') }}
                </flux:table.column>

                <flux:table.column>
                    {{ __('messages.borrower') }}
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

                {{-- Perbaikan: gunakan status_label --}}
                <flux:table.column>
                    {{ __('messages.status_label') }}
                </flux:table.column>

                <flux:table.column style="padding-right:1.5rem;">
                    {{ __('messages.fine') }}
                </flux:table.column>

            </flux:table.columns>

            <flux:table.rows>

                @forelse ($loans as $loan)

                    @php
                        $status = [
                            'pending' => [__('messages.waiting_approval'), 'amber'],
                            'approved' => [__('messages.currently_borrowed'), 'green'],
                            'rejected' => [__('messages.rejected'), 'red'],
                            'cancelled' => [__('messages.cancelled'), 'zinc'],
                            'return_requested' => [__('messages.waiting_verification'), 'amber'],
                            'returned' => [__('messages.already_returned'), 'blue'],
                        ][$loan->status] ?? [__('messages.unknown'), 'zinc'];
                    @endphp

                    <flux:table.row :key="$loan->id">

                        <flux:table.cell style="padding-left:1.5rem;">
                            {{ $loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->user?->name ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="font-medium">
                                {{ $loan->book?->title ?? __('messages.book_not_found') }}
                            </div>

                            <div class="text-xs text-zinc-500">
                                {{ $loan->book?->author ?? '-' }}
                            </div>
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

                        <flux:table.cell>
                            {{ $loan->return_date?->format('d/m/Y') ?? '-' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge size="sm" :color="$status[1]">
                                {{ $status[0] }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell style="padding-right:1.5rem;">
                            Rp{{ number_format($loan->fine_amount ?? 0, 0, ',', '.') }}
                        </flux:table.cell>

                    </flux:table.row>

                @empty

                    <flux:table.row>
                        <flux:table.cell colspan="9" style="text-align:center; padding:2rem;">

                            <flux:heading size="lg">
                                {{ __('messages.no_report_data') }}
                            </flux:heading>

                            <flux:text class="mt-1">
                                {{ __('messages.no_matching_transactions') }}
                            </flux:text>

                        </flux:table.cell>
                    </flux:table.row>

                @endforelse

            </flux:table.rows>

        </flux:table>

    </div>

    {{-- Pagination --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">

        <flux:text size="sm">

            @if ($loans->total() > 0)

                {{ __('messages.showing') }}
                {{ $loans->firstItem() }} -
                {{ $loans->lastItem() }}
                {{ __('messages.of') }}
                {{ $loans->total() }}
                {{ __('messages.loan_transactions') }}

            @else

                {{ __('messages.no_loan_data') }}

            @endif

        </flux:text>

        <div>
            {{ $loans->links() }}
        </div>

    </div>

</div>
