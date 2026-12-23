
<?php

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $statusFilter = '';
    public string $startDate = '';
    public string $endDate = '';

    public string $sortBy = 'loan_date';
    public string $sortDirection = 'desc';

    /**
     * Reset halaman setiap kali filter berubah.
     */
    public function updated(string $property): void
    {
        if (in_array($property, [
            'search',
            'statusFilter',
            'startDate',
            'endDate',
        ], true)) {
            $this->resetPage();
        }
    }

    /**
     * Sorting kolom secara langsung.
     */
    public function sort(string $column, string $direction): void
    {
        $allowedColumns = [
            'borrower',
            'book',
            'quantity',
            'loan_date',
            'due_date',
            'return_date',
            'status',
            'fine_amount',
        ];

        if (
            ! in_array($column, $allowedColumns, true)
            || ! in_array($direction, ['asc', 'desc'], true)
        ) {
            return;
        }

        $this->sortBy = $column;
        $this->sortDirection = $direction;

        $this->resetPage();
    }

    /**
     * Reset seluruh filter.
     */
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
     * Daftar status beserta label dan warna badge.
     *
     * @return array<string, array{label: string, color: string}>
     */
    private function statusMap(): array
    {
        return [
            'pending' => [
                'label' => __('messages.waiting_approval'),
                'color' => 'amber',
            ],
            'approved' => [
                'label' => __('messages.currently_borrowed'),
                'color' => 'green',
            ],
            'rejected' => [
                'label' => __('messages.rejected'),
                'color' => 'red',
            ],
            'return_requested' => [
                'label' => __('messages.waiting_verification'),
                'color' => 'amber',
            ],
            'returned' => [
                'label' => __('messages.already_returned'),
                'color' => 'blue',
            ],
            'cancelled' => [
                'label' => __('messages.cancelled'),
                'color' => 'zinc',
            ],
        ];
    }

    private function statusLabel(?string $status): string
    {
        return $this->statusMap()[$status]['label']
            ?? __('messages.unknown');
    }

    /**
     * Query dasar untuk tabel, statistik, PDF, dan Excel.
     *
     * @return Builder<Loan>
     */
    private function filteredLoansQuery(bool $includeStatus = true): Builder
    {
        $search = trim($this->search);

        [$start, $end] = [$this->startDate, $this->endDate];

        // Tukar tanggal jika rentang terbalik.
        if ($start !== '' && $end !== '' && $start > $end) {
            [$start, $end] = [$end, $start];
        }

        return Loan::query()
            ->when($search !== '', function (Builder $query) use ($search) {
                $keyword = '%' . mb_strtolower($search, 'UTF-8') . '%';

                $query->where(function (Builder $q) use ($keyword) {
                    $q->whereHas('user', function (Builder $user) use ($keyword) {
                        $user
                            ->whereRaw('LOWER(name) LIKE ?', [$keyword])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$keyword]);
                    })->orWhereHas('book', function (Builder $book) use ($keyword) {
                        $book->whereRaw('LOWER(title) LIKE ?', [$keyword]);
                    });
                });
            })
            ->when(
                $start !== '',
                fn (Builder $query) => $query->whereDate('loan_date', '>=', $start)
            )
            ->when(
                $end !== '',
                fn (Builder $query) => $query->whereDate('loan_date', '<=', $end)
            )
            ->when(
                $includeStatus
                    && array_key_exists($this->statusFilter, $this->statusMap()),
                fn (Builder $query) => $query->where('status', $this->statusFilter)
            );
    }

    /**
     * Terapkan sorting berdasarkan kolom dan arah yang dipilih.
     *
     * @param Builder<Loan> $query
     * @return Builder<Loan>
     */
    private function applySorting(Builder $query): Builder
    {
        $direction = $this->sortDirection === 'asc' ? 'asc' : 'desc';

        match ($this->sortBy) {
            'borrower' => $query->orderBy(
                User::query()
                    ->select('name')
                    ->whereColumn('users.id', 'loans.user_id')
                    ->limit(1),
                $direction
            ),

            'book' => $query->orderBy(
                Book::query()
                    ->select('title')
                    ->whereColumn('books.id', 'loans.book_id')
                    ->limit(1),
                $direction
            ),

            'quantity' => $query->orderBy('quantity', $direction),
            'loan_date' => $query->orderBy('loan_date', $direction),
            'due_date' => $query->orderBy('due_date', $direction),
            'return_date' => $query->orderBy('return_date', $direction),
            'status' => $query->orderBy('status', $direction),
            'fine_amount' => $query->orderBy('fine_amount', $direction),

            default => $query->orderBy('loan_date', 'desc'),
        };

        // Urutan tambahan agar hasil pagination stabil.
        return $query->orderBy('loans.id', 'desc');
    }

    /**
     * Data lengkap untuk export PDF dan Excel.
     *
     * @return Collection<int, Loan>
     */
    private function loansForExport(): Collection
    {
        return $this->filteredLoansQuery()
            ->with(['user', 'book'])
            ->latest('loan_date')
            ->get();
    }

    /**
     * Menjalankan proses export dengan penanganan error.
     */
    private function safeExport(string $type, callable $callback)
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            Log::error("Gagal mengekspor laporan peminjaman ke {$type}.", [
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
     * Export PDF menggunakan TCPDF.
     */
    public function exportPdf()
    {
        return $this->safeExport('PDF', function () {
            $filename = 'loan-report-' . now()->format('Ymd-His') . '.pdf';

            $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);

            $pdf->SetCreator(config('app.name'));
            $pdf->SetTitle(__('messages.library_loan_report'));
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(10, 10, 10);
            $pdf->SetAutoPageBreak(true, 10);
            $pdf->AddPage();
            $pdf->SetFont('dejavusans', '', 8);

            $pdf->writeHTML(
                $this->buildPdfHtml($this->loansForExport()),
                true,
                false,
                true,
                false,
                ''
            );

            $content = $pdf->Output($filename, 'S');

            return response()->streamDownload(
                fn () => print($content),
                $filename,
                ['Content-Type' => 'application/pdf']
            );
        });
    }

    /**
     * Export Excel menggunakan PhpSpreadsheet.
     */
    public function exportExcel()
    {
        return $this->safeExport('Excel', function () {
            $spreadsheet = $this->buildSpreadsheet($this->loansForExport());

            $filename = 'loan-report-' . now()->format('Ymd-His') . '.xlsx';

            return response()->streamDownload(
                function () use ($spreadsheet) {
                    (new Xlsx($spreadsheet))->save('php://output');
                    $spreadsheet->disconnectWorksheets();
                },
                $filename,
                [
                    'Content-Type' =>
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            );
        });
    }

    /**
     * Judul kolom tabel export.
     *
     * @return array<int, string>
     */
    private function exportHeaders(): array
    {
        return [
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
    }

    /**
     * Baris data export.
     *
     * @param Collection<int, Loan> $loans
     * @return array<int, array<int, string|int>>
     */
    private function exportRows(Collection $loans): array
    {
        return $loans->values()->map(fn (Loan $loan, int $i) => [
            $i + 1,
            $loan->user?->name ?? '-',
            $loan->book?->title ?? '-',
            (int) $loan->quantity,
            $loan->loan_date?->format('d/m/Y') ?? '-',
            $loan->due_date?->format('d/m/Y') ?? '-',
            $loan->return_date?->format('d/m/Y') ?? '-',
            $this->statusLabel($loan->status),
            (int) ($loan->fine_amount ?? 0),
        ])->all();
    }

    /**
     * Membuat HTML untuk PDF.
     *
     * @param Collection<int, Loan> $loans
     */
    private function buildPdfHtml(Collection $loans): string
    {
        $html = '<h2 style="text-align:center;">'
            . e(__('messages.library_loan_report'))
            . '</h2>'
            . '<p style="text-align:center;">'
            . e(__('messages.printed_at') . ': ' . now()->format('d/m/Y H:i'))
            . '</p>'
            . '<table border="1" cellpadding="4" cellspacing="0"><thead>'
            . '<tr style="background-color:#2563EB;color:#FFFFFF;font-weight:bold;text-align:center;">';

        foreach ($this->exportHeaders() as $header) {
            $html .= '<th>' . e($header) . '</th>';
        }

        $html .= '</tr></thead><tbody>';

        if ($loans->isEmpty()) {
            $html .= '<tr><td colspan="9" style="text-align:center;">'
                . e(__('messages.no_loan_data'))
                . '</td></tr>';
        }

        $align = [
            0 => 'center',
            3 => 'center',
            8 => 'right',
        ];

        foreach ($this->exportRows($loans) as $row) {
            $html .= '<tr nobr="true">';

            foreach ($row as $i => $value) {
                $text = $i === 8
                    ? 'Rp' . number_format($value, 0, ',', '.')
                    : $value;

                $html .= '<td style="text-align:' . ($align[$i] ?? 'left') . ';">'
                    . e((string) $text)
                    . '</td>';
            }

            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * Membuat spreadsheet Excel.
     *
     * @param Collection<int, Loan> $loans
     */
    private function buildSpreadsheet(Collection $loans): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle(__('messages.loan_report'));

        $center = [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
        ];

        // Judul dan informasi laporan.
        $sheet->mergeCells('A1:I1');
        $sheet->mergeCells('A2:I2');

        $sheet->setCellValue('A1', __('messages.library_loan_report'));
        $sheet->setCellValue(
            'A2',
            __('messages.printed_at') . ': ' . now()->format('d/m/Y H:i')
        );

        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
            ],
            'alignment' => $center,
        ]);

        $sheet->getStyle('A2:I2')
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->getRowDimension(1)->setRowHeight(30);

        // Header tabel.
        $sheet->fromArray($this->exportHeaders(), null, 'A4');

        $sheet->getStyle('A4:I4')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB'],
            ],
            'alignment' => $center,
        ]);

        // Isi data.
        $rows = $this->exportRows($loans);

        $sheet->fromArray($rows, null, 'A5');

        if ($loans->isEmpty()) {
            $sheet->mergeCells('A5:I5');
            $sheet->setCellValue('A5', __('messages.no_loan_data'));

            $sheet->getStyle('A5')
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $lastRow = max(5, 4 + count($rows));

        // Border tabel.
        $sheet->getStyle('A4:I' . $lastRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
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
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle('D5:D' . $lastRow)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->setAutoFilter('A4:I' . $lastRow);
        }

        // Lebar kolom otomatis.
        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->freezePane('A5');

        return $spreadsheet;
    }

    /**
     * Data halaman dan statistik.
     */
    public function with(): array
    {
        // Statistik berdasarkan filter pencarian dan tanggal.
        // Status tidak diterapkan agar semua status tetap dihitung.
        $counts = $this->filteredLoansQuery(false)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statistics = [
            'total' => (int) $counts->sum(),
        ];

        foreach ([
            'pending',
            'approved',
            'returned',
            'return_requested',
        ] as $status) {
            $statistics[$status] = (int) ($counts[$status] ?? 0);
        }

        return [
            'loans' => $this->applySorting(
                $this->filteredLoansQuery()
                    ->with(['user', 'book'])
            )->paginate(10),

            'statistics' => $statistics,
            'statuses' => $this->statusMap(),
        ];
    }
};
?>

@php
    $col = 'display:flex; flex-direction:column; gap:.5rem;';

    $cards = [
        [
            'label' => __('messages.total_loans'),
            'value' => $statistics['total'],
        ],
        [
            'label' => __('messages.waiting_approval'),
            'value' => $statistics['pending'],
        ],
        [
            'label' => __('messages.currently_borrowed'),
            'value' => $statistics['approved'],
        ],
        [
            'label' => __('messages.already_returned'),
            'value' => $statistics['returned'],
        ],
        [
            'label' => __('messages.waiting_verification'),
            'value' => $statistics['return_requested'],
        ],
    ];

    $sortableColumns = [
        'borrower' => __('messages.borrower'),
        'book' => __('messages.book_title'),
        'quantity' => __('messages.quantity'),
        'loan_date' => __('messages.loan_date'),
        'due_date' => __('messages.due_date'),
        'return_date' => __('messages.return_date'),
        'status' => __('messages.status_label'),
        'fine_amount' => __('messages.fine'),
    ];
@endphp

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

    {{-- Pesan error export --}}
    @if (session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    {{-- Statistik --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
        @foreach ($cards as $card)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>
                    {{ $card['label'] }}
                </flux:text>

                <flux:heading size="xl" class="mt-2">
                    {{ number_format($card['value']) }}
                </flux:heading>
            </div>
        @endforeach
    </div>

    {{-- Filter --}}
    <div style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:.75rem;">

        <div style="display:flex; flex-wrap:wrap; align-items:flex-end; gap:.75rem;">

            <div style="{{ $col }} width:16rem; max-width:100%;">
                <flux:label>Pencarian</flux:label>

                <flux:input
                    wire:model.live.debounce.300ms="search"
                    :placeholder="__('messages.search_borrower_book')"
                    icon="magnifying-glass"
                    clearable
                />
            </div>

            <div style="{{ $col }} width:13rem; max-width:100%;">
                <flux:label>
                    {{ __('messages.status_label') }}
                </flux:label>

                <flux:select wire:model.live="statusFilter">
                    <flux:select.option value="">
                        {{ __('messages.all_statuses') }}
                    </flux:select.option>

                    @foreach ($statuses as $value => $status)
                        <flux:select.option :value="$value">
                            {{ $status['label'] }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div style="{{ $col }} width:11rem; max-width:100%;">
                <flux:label>
                    {{ __('messages.start_date') }}
                </flux:label>

                <flux:input
                    type="date"
                    wire:model.live="startDate"
                    :max="$endDate ?: null"
                />
            </div>

            <div style="{{ $col }} width:11rem; max-width:100%;">
                <flux:label>
                    {{ __('messages.end_date') }}
                </flux:label>

                <flux:input
                    type="date"
                    wire:model.live="endDate"
                    :min="$startDate ?: null"
                />
            </div>

            <div style="{{ $col }}">
                <flux:label style="visibility:hidden;" aria-hidden="true">
                    &nbsp;
                </flux:label>

                <flux:button
                    wire:click="resetFilters"
                    variant="ghost"
                    icon="arrow-path"
                >
                    {{ __('messages.reset') }}
                </flux:button>
            </div>

        </div>

        {{-- Export --}}
        <div class="flex flex-wrap items-center gap-2">

            <flux:button
                wire:click="exportPdf"
                wire:loading.attr="disabled"
                wire:target="exportPdf"
                variant="primary"
                icon="document-text"
            >
                <span wire:loading.remove wire:target="exportPdf">
                    {{ __('messages.export_pdf') }}
                </span>

                <span wire:loading wire:target="exportPdf">
                    Mengekspor...
                </span>
            </flux:button>

            <flux:button
                wire:click="exportExcel"
                wire:loading.attr="disabled"
                wire:target="exportExcel"
                variant="primary"
                icon="table-cells"
            >
                <span wire:loading.remove wire:target="exportExcel">
                    {{ __('messages.export_excel') }}
                </span>

                <span wire:loading wire:target="exportExcel">
                    Mengekspor...
                </span>
            </flux:button>

        </div>

    </div>

    {{-- Tabel laporan --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <flux:table>

            <flux:table.columns>
                <flux:table.column class="ps-6">
                    {{ __('messages.number') }}
                </flux:table.column>

                @foreach ($sortableColumns as $column => $label)
                    <flux:table.column>
                        <div class="flex items-center gap-2 whitespace-nowrap">

                            <span>
                                {{ $label }}
                            </span>

                            <div class="flex flex-col -space-y-1">

                                {{-- Ascending --}}
                                <button
                                    type="button"
                                    wire:click="sort('{{ $column }}', 'asc')"
                                    title="Urutkan ascending"
                                    aria-label="Urutkan {{ $label }} ascending"
                                    @class([
                                        'text-blue-600 dark:text-blue-400' =>
                                            $sortBy === $column && $sortDirection === 'asc',
                                        'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' =>
                                            ! ($sortBy === $column && $sortDirection === 'asc'),
                                    ])
                                >
                                    <flux:icon.chevron-up variant="micro" />
                                </button>

                                {{-- Descending --}}
                                <button
                                    type="button"
                                    wire:click="sort('{{ $column }}', 'desc')"
                                    title="Urutkan descending"
                                    aria-label="Urutkan {{ $label }} descending"
                                    @class([
                                        'text-blue-600 dark:text-blue-400' =>
                                            $sortBy === $column && $sortDirection === 'desc',
                                        'text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200' =>
                                            ! ($sortBy === $column && $sortDirection === 'desc'),
                                    ])
                                >
                                    <flux:icon.chevron-down variant="micro" />
                                </button>

                            </div>
                        </div>
                    </flux:table.column>
                @endforeach

            </flux:table.columns>

            <flux:table.rows>
                @forelse ($loans as $loan)
                    @php
                        $status = $statuses[$loan->status] ?? [
                            'label' => __('messages.unknown'),
                            'color' => 'zinc',
                        ];
                    @endphp

                    <flux:table.row :key="$loan->id">

                        <flux:table.cell class="ps-6">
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
                            <flux:badge size="sm" :color="$status['color']">
                                {{ $status['label'] }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            Rp{{ number_format($loan->fine_amount ?? 0, 0, ',', '.') }}
                        </flux:table.cell>

                    </flux:table.row>

                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="9" class="p-8 text-center">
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
    <div class="flex flex-wrap items-center justify-between gap-3">

        <flux:text size="sm">
            @if ($loans->total() > 0)
                {{ __('messages.showing') }}
                {{ $loans->firstItem() }} - {{ $loans->lastItem() }}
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
