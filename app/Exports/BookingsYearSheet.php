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

/** One financial year of bookings, with a totals line at the bottom. */
class BookingsYearSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithStrictNullComparison
{
    protected string $title;
    protected Collection $rows;

    public function __construct(string $title, $rows)
    {
        $this->title = $title;
        $this->rows = collect($rows);
    }

    public function title(): string
    {
        return $this->title;
    }

    public function headings(): array
    {
        return [
            'ID', 'Booking date', 'Client', 'Client contact', 'Lead source',
            'Project', 'Developer', 'FOS', 'TL', 'Sr TL', 'CH',
            'Booking status', 'Agreement value', 'Brokerage %', 'Kicker', 'Passback',
            'Final revenue', 'Invoiced %', 'Invoiced (ex GST)', 'Received from developer (incl GST)',
            'Pending collection', 'Pending brokerage', 'Payment status', 'Deleted',
        ];
    }

    public function array(): array
    {
        $out = [];
        $sum = ['agreement' => 0, 'revenue' => 0, 'invoiced' => 0, 'received' => 0, 'pending' => 0, 'pendingBrokerage' => 0];

        foreach ($this->rows as $b) {
            $fos = optional($b->user);
            $tl = optional($fos->reportingManager);
            $srTl = optional($tl->reportingManager);
            $ch = optional($srTl->reportingManager);
            $counts = $b->booking_confirm !== 'cancelled' && empty($b->deleted_at);

            $out[] = [
                $b->id,
                $b->booking_date ? \Carbon\Carbon::parse($b->booking_date)->format('d-m-Y') : '',
                $b->client_name,
                $b->client_contact,
                $b->lead_source,
                optional($b->project)->name,
                optional($b->developer)->name,
                $fos->name,
                $tl->name,
                $srTl->name,
                $ch->name,
                ucfirst((string) $b->booking_confirm),
                (float) $b->agreement_value,
                (float) $b->total_brokerage_percent,
                (float) $b->additional_kicker,
                (float) $b->passback,
                (float) $b->final_revenue,
                (float) $b->total_invoice_percent,
                (float) $b->total_invoice_amount,
                (float) $b->total_received_amount,
                (float) $b->pending_collection_amount,
                (float) $b->pending_brokerage_amount,
                ucfirst((string) ($b->payment_status ?: 'pending')),
                $b->deleted_at ? 'Yes' : '',
            ];

            if ($counts) {
                $sum['agreement'] += (float) $b->agreement_value;
                $sum['revenue'] += (float) $b->final_revenue;
                $sum['invoiced'] += (float) $b->total_invoice_amount;
                $sum['received'] += (float) $b->total_received_amount;
                $sum['pending'] += (float) $b->pending_collection_amount;
                $sum['pendingBrokerage'] += (float) $b->pending_brokerage_amount;
            }
        }

        $out[] = [];
        $out[] = [
            'Total (excl. cancelled and deleted)', '', '', '', '', '', '', '', '', '', '', '',
            $sum['agreement'], '', '', '', $sum['revenue'], '', $sum['invoiced'], $sum['received'],
            $sum['pending'], $sum['pendingBrokerage'], '', '',
        ];

        return $out;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $last = $sheet->getHighestRow();
        $sheet->getStyle('M2:V' . $last)->getNumberFormat()->setFormatCode('#,##,##0');
        $sheet->getStyle('N2:N' . $last)->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('R2:R' . $last)->getNumberFormat()->setFormatCode('0.00');
        $sheet->freezePane('A2');

        return [
            1 => ['font' => ['bold' => true]],
            $last => ['font' => ['bold' => true]],
        ];
    }
}
