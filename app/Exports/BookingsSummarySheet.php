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

/** One line per financial year: counts and amounts. */
class BookingsSummarySheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithStrictNullComparison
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
        return [
            'Financial year', 'Bookings', 'Cancelled', 'Agreement value', 'Final revenue',
            'Invoiced (ex GST)', 'Received from developer (incl GST)', 'Pending collection', 'Pending brokerage',
        ];
    }

    public function array(): array
    {
        $out = [];
        foreach ($this->byYear as $key => $rows) {
            $live = collect($rows)->filter(fn ($b) => $b->booking_confirm !== 'cancelled' && empty($b->deleted_at));
            $out[] = [
                BookingsExport::fyLabel($key === 'none' ? null : (int) $key),
                $live->count(),
                collect($rows)->where('booking_confirm', 'cancelled')->count(),
                $live->sum(fn ($b) => (float) $b->agreement_value),
                $live->sum(fn ($b) => (float) $b->final_revenue),
                $live->sum(fn ($b) => (float) $b->total_invoice_amount),
                $live->sum(fn ($b) => (float) $b->total_received_amount),
                $live->sum(fn ($b) => (float) $b->pending_collection_amount),
                $live->sum(fn ($b) => (float) $b->pending_brokerage_amount),
            ];
        }

        return $out;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->getStyle('D2:I' . max(2, $sheet->getHighestRow()))
            ->getNumberFormat()->setFormatCode('#,##,##0');

        return [1 => ['font' => ['bold' => true]]];
    }
}
