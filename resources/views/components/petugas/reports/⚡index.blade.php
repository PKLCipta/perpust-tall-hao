<?php

use App\Models\Loan;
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

    /**
     * Reset halaman setiap kali filter berubah.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'startDate', 'endDate'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'startDate', 'endDate']);
        $this->resetPage();
    }

    /**
     * Daftar status beserta label dan warna badge (satu sumber untuk semua tampilan).
     *
     * @return array<string, array{label: string, color: string}>
     */
    private function statusMap(): array
    {
        return [
            'pending' => ['label' => __('messages.waiting_approval'), 'color' => 'amber'],
            'approved' => ['label' => __('messages.currently_borrowed'), 'color' => 'green'],
            'rejected' => ['label' => __('messages.rejected'), 'color' => 'red'],
            'return_requested' => ['label' => __('messages.waiting_verification'), 'color' => 'amber'],
            'returned' => ['label' => __('messages.already_returned'), 'color' => 'blue'],
            'cancelled' => ['label' => __('messages.cancelled'), 'color' => 'zinc'],
        ];
    }

    private function statusLabel(?string $status): string
    {
        return $this->statusMap()[$status]['label'] ?? __('messages.unknown');
    }

    /**
     * Query dasar (tanpa eager loading) untuk tabel, statistik, PDF, dan Excel.
     *
     * @return Builder<Loan>
     */
    private function filteredLoansQuery(bool $includeStatus = true): Builder
    {
        $search = trim($this->search);

        // Jika rentang tanggal terbalik, tukar agar hasil tetap masuk akal.
        $start = $this->startDate;
        $end = $this->endDate;

        if ($start !== '' && $end !== '' && $start > $end) {
            [$start, $end] = [$end, $start];
        }

        return Loan::query()
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $q) use ($search) {
                    $q->whereHas('user', function (Builder $userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })->orWhereHas('book', function (Builder $bookQuery) use ($search) {
                        $bookQuery->where('title', 'like', "%{$search}%");
                    });
                });
            })
            ->when($start !== '', fn (Builder $query) => $query->whereDate('loan_date', '>=', $start))
            ->when($end !== '', fn (Builder $query) => $query->whereDate('loan_date', '<=', $end))
            ->when(
                $includeStatus && array_key_exists($this->statusFilter, $this->statusMap()),
                fn (Builder $query) => $query->where('status', $this->statusFilter)
            );
    }

    /**
     * Data lengkap untuk export (PDF & Excel).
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
     * Export PDF menggunakan TCPDF.
     * Pastikan paket terpasang: composer require tecnickcom/tcpdf
     */
    public function exportPdf()
    {
        try {
            $loans = $this->loansForExport();
            $filename = 'loan-report-'.now()->format('Ymd-His').'.pdf';

            $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetCreator(config('app.name'));
            $pdf->SetTitle(__('messages.library_loan_report'));
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(10, 10, 10);
            $pdf->SetAutoPageBreak(true, 10);
            $pdf->AddPage();
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->writeHTML($this->buildPdfHtml($loans), true, false, true, false, '');

            $content = $pdf->Output($filename, 'S');

            return response()->streamDownload(
                function () use ($content) {
                    echo $content;
                },
                $filename,
                ['Content-Type' => 'application/pdf']
            );
        } catch (\Throwable $e) {
            $this->logExportError('PDF', $e);

            session()->flash('error', __('messages.loan_export_failed'));

            return null;
        }
    }

    /**
     * Export Excel menggunakan PhpSpreadsheet.
     */
    public function exportExcel()
    {
        try {
            $spreadsheet = $this->buildSpreadsheet($this->loansForExport());
            $writer = new Xlsx($spreadsheet);
            $filename = 'loan-report-'.now()->format('Ymd-His').'.xlsx';

            return response()->streamDownload(
                function () use ($writer, $spreadsheet) {
                    $writer->save('php://output');
                    $spreadsheet->disconnectWorksheets();
                },
                $filename,
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            );
        } catch (\Throwable $e) {
            $this->logExportError('Excel', $e);

            session()->flash('error', __('messages.loan_export_failed'));

            return null;
        }
    }

    private function logExportError(string $type, \Throwable $e): void
    {
        Log::error("Gagal mengekspor laporan peminjaman ke {$type}.", [
            'user_id' => auth()->id(),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);
    }

    /**
     * @param  Collection<int, Loan>  $loans
     */
    private function buildPdfHtml(Collection $loans): string
    {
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

        $html = '<h2 style="text-align:center;">'.e(__('messages.library_loan_report')).'</h2>';
        $html .= '<p style="text-align:center;">'.e(__('messages.printed_at').': '.now()->format('d/m/Y H:i')).'</p>';
        $html .= '<table border="1" cellpadding="4" cellspacing="0"><thead><tr style="background-color:#2563EB;color:#FFFFFF;font-weight:bold;text-align:center;">';

        foreach ($headers as $header) {
            $html .= '<th>'.e($header).'</th>';
        }

        $html .= '</tr></thead><tbody>';

        if ($loans->isEmpty()) {
            $html .= '<tr><td colspan="9" style="text-align:center;">'.e(__('messages.no_loan_data')).'</td></tr>';
        }

        foreach ($loans as $index => $loan) {
            $html .= '<tr nobr="true">'
                .'<td style="text-align:center;">'.($index + 1).'</td>'
                .'<td>'.e($loan->user?->name ?? '-').'</td>'
                .'<td>'.e($loan->book?->title ?? '-').'</td>'
                .'<td style="text-align:center;">'.(int) $loan->quantity.'</td>'
                .'<td>'.e($loan->loan_date?->format('d/m/Y') ?? '-').'</td>'
                .'<td>'.e($loan->due_date?->format('d/m/Y') ?? '-').'</td>'
                .'<td>'.e($loan->return_date?->format('d/m/Y') ?? '-').'</td>'
                .'<td>'.e($this->statusLabel($loan->status)).'</td>'
                .'<td style="text-align:right;">Rp'.number_format((int) ($loan->fine_amount ?? 0), 0, ',', '.').'</td>'
                .'</tr>';
        }

        return $html.'</tbody></table>';
    }

    /**
     * @param  Collection<int, Loan>  $loans
     */
    private function buildSpreadsheet(Collection $loans): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(__('messages.loan_report'));

        // Judul laporan.
        $sheet->mergeCells('A1:I1');
        $sheet->setCellValue('A1', __('messages.library_loan_report'));
        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Informasi laporan.
        $sheet->mergeCells('A2:I2');
        $sheet->setCellValue('A2', __('messages.printed_at').': '.now()->format('d/m/Y H:i'));
        $sheet->getStyle('A2:I2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Header tabel.
        $sheet->fromArray([
            __('messages.number'),
            __('messages.borrower'),
            __('messages.book_title'),
            __('messages.quantity'),
            __('messages.loan_date'),
            __('messages.due_date'),
            __('messages.return_date'),
            __('messages.status_label'),
            __('messages.fine'),
        ], null, 'A4');

        $sheet->getStyle('A4:I4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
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
                $this->statusLabel($loan->status),
                (int) ($loan->fine_amount ?? 0),
            ], null, 'A'.$row);

            $row++;
        }

        if ($loans->isEmpty()) {
            $sheet->setCellValue('A5', __('messages.no_loan_data'));
            $sheet->mergeCells('A5:I5');
            $sheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $lastRow = max(5, $row - 1);

        // Border tabel.
        $sheet->getStyle('A4:I'.$lastRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);

        if ($loans->isNotEmpty()) {
            // Format denda dan perataan kolom angka.
            $sheet->getStyle('I5:I'.$lastRow)->getNumberFormat()->setFormatCode('"Rp" #,##0');
            $sheet->getStyle('A5:A'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('D5:D'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Filter tabel.
            $sheet->setAutoFilter('A4:I'.$lastRow);
        }

        // Lebar kolom otomatis.
        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        // Header tetap terlihat saat scroll.
        $sheet->freezePane('A5');

        return $spreadsheet;
    }

    /**
     * Data halaman dan statistik.
     */
    public function with(): array
    {
        // Satu query GROUP BY menggantikan lima query count terpisah.
        $counts = $this->filteredLoansQuery(false)
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statistics = [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts['pending'] ?? 0),
            'approved' => (int) ($counts['approved'] ?? 0),
            'returned' => (int) ($counts['returned'] ?? 0),
            'return_requested' => (int) ($counts['return_requested'] ?? 0),
        ];

        return [
            'loans' => $this->filteredLoansQuery()
                ->with(['user', 'book'])
                ->latest('loan_date')
                ->paginate(10),
            'statistics' => $statistics,
            'statuses' => $this->statusMap(),
        ];
    }
};
?>

<div class="flex w-full min-w-0 flex-col gap-6">

    {{-- Header --}}
    <div>
        <flux:heading size="xl">{{ __('messages.loan_report') }}</flux:heading>
        <flux:text class="mt-1">{{ __('messages.loan_report_description') }}</flux:text>
    </div>

    {{-- Pesan error export --}}
    @if (session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    {{-- Statistik --}}
    @php
        $cards = [
            ['label' => __('messages.total_loans'), 'value' => $statistics['total']],
            ['label' => __('messages.waiting_approval'), 'value' => $statistics['pending']],
            ['label' => __('messages.currently_borrowed'), 'value' => $statistics['approved']],
            ['label' => __('messages.already_returned'), 'value' => $statistics['returned']],
            ['label' => __('messages.waiting_verification'), 'value' => $statistics['return_requested']],
        ];
    @endphp

    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
        @foreach ($cards as $card)
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ $card['label'] }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ number_format($card['value']) }}</flux:heading>
            </div>
        @endforeach
    </div>

    {{-- Filter dan Export --}}
    <div class="flex flex-wrap items-end justify-between gap-3">

        <div class="flex flex-wrap items-end gap-3">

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
                    <flux:select.option value="">{{ __('messages.all_statuses') }}</flux:select.option>

                    @foreach ($statuses as $value => $status)
                        <flux:select.option :value="$value">{{ $status['label'] }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="w-44 max-w-full">
                <flux:input
                    type="date"
                    wire:model.live="startDate"
                    :label="__('messages.start_date')"
                    :max="$endDate ?: null"
                />
            </div>

            <div class="w-44 max-w-full">
                <flux:input
                    type="date"
                    wire:model.live="endDate"
                    :label="__('messages.end_date')"
                    :min="$startDate ?: null"
                />
            </div>

            <flux:button wire:click="resetFilters" variant="ghost" icon="arrow-path">
                {{ __('messages.reset') }}
            </flux:button>

        </div>

        {{-- Tombol Export --}}
        <div class="flex flex-wrap items-center gap-2">

            <flux:button
                wire:click="exportPdf"
                wire:loading.attr="disabled"
                wire:target="exportPdf"
                variant="primary"
                icon="document-text"
            >
                {{ __('messages.export_pdf') }}
            </flux:button>

            <flux:button
                wire:click="exportExcel"
                wire:loading.attr="disabled"
                wire:target="exportExcel"
                variant="primary"
                icon="table-cells"
            >
                {{ __('messages.export_excel') }}
            </flux:button>

        </div>

    </div>

    {{-- Tabel laporan --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">

        <flux:table>

            <flux:table.columns>
                <flux:table.column class="ps-6">{{ __('messages.number') }}</flux:table.column>
                <flux:table.column>{{ __('messages.borrower') }}</flux:table.column>
                <flux:table.column>{{ __('messages.book_title') }}</flux:table.column>
                <flux:table.column>{{ __('messages.quantity') }}</flux:table.column>
                <flux:table.column>{{ __('messages.loan_date') }}</flux:table.column>
                <flux:table.column>{{ __('messages.due_date') }}</flux:table.column>
                <flux:table.column>{{ __('messages.return_date') }}</flux:table.column>
                <flux:table.column>{{ __('messages.status_label') }}</flux:table.column>
                <flux:table.column class="pe-6">{{ __('messages.fine') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>

                @forelse ($loans as $loan)
                    @php
                        $status = $statuses[$loan->status]
                            ?? ['label' => __('messages.unknown'), 'color' => 'zinc'];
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

                        <flux:table.cell>{{ $loan->quantity }}</flux:table.cell>

                        <flux:table.cell>{{ $loan->loan_date?->format('d/m/Y') ?? '-' }}</flux:table.cell>

                        <flux:table.cell>{{ $loan->due_date?->format('d/m/Y') ?? '-' }}</flux:table.cell>

                        <flux:table.cell>{{ $loan->return_date?->format('d/m/Y') ?? '-' }}</flux:table.cell>

                        <flux:table.cell>
                            <flux:badge size="sm" :color="$status['color']">
                                {{ $status['label'] }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell class="pe-6">
                            Rp{{ number_format($loan->fine_amount ?? 0, 0, ',', '.') }}
                        </flux:table.cell>

                    </flux:table.row>

                @empty

                    <flux:table.row>
                        <flux:table.cell colspan="9" class="p-8 text-center">
                            <flux:heading size="lg">{{ __('messages.no_report_data') }}</flux:heading>
                            <flux:text class="mt-1">{{ __('messages.no_matching_transactions') }}</flux:text>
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

        <div>{{ $loans->links() }}</div>

    </div>

</div>