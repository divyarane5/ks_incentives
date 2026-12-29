<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One line per financial year of invoices. */
class BrokeragePaymentsSummarySheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithStrictNullComparison
{
    protected Collection $byYear;

    public function __construct($byYear)
    {
        $this->byYear = collect($byYear);
    }

    public function title(): string
    {
        return 'Summary';
    }

    public function headings(): array
    {
        return ['Financial year', 'Invoices', 'Bookings', 'Invoice amount', 'Received', 'TDS', 'Outstanding'];
    }

    public function array(): array
    {
        $out = [];
        $all = collect();
        foreach ($this->byYear as $key => $rows) {
            $rows = collect($rows);
            $all = $all->merge($rows);
            $out[] = $this->line($key === 'none' ? 'No invoice date' : BookingsExport::fyLabel((int) $key), $rows);
        }
        if (count($out) > 1) {
            $out[] = [];
            $out[] = $this->line('Total', $all);
        }

        return $out;
    }

    protected function line(string $label, Collection $rows): array
    {
        return [
            $label,
            $rows->count(),
            $rows->pluck('booking_id')->unique()->count(),
            $rows->sum(fn ($p) => (float) $p->invoice_amount),
            $rows->sum(fn ($p) => (float) $p->bank_received_amount),
            $rows->sum(fn ($p) => (float) $p->tds_amount),
            $rows->sum(fn ($p) => BrokeragePaymentsExport::outstanding($p)),
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $last = max(2, $sheet->getHighestRow());
        $sheet->getStyle('D2:G' . $last)->getNumberFormat()->setFormatCode('#,##,##0');

        return [1 => ['font' => ['bold' => true]], $last => ['font' => ['bold' => true]]];
    }
}
