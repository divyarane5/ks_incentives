<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One financial year of invoices, with a totals line at the bottom. */
class BrokeragePaymentsYearSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithStrictNullComparison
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
            'ID', 'Booking ID', 'Invoice number', 'Client', 'Project', 'Developer',
            'Invoice date', 'Invoice %', 'Invoice amount', 'Received', 'Received date',
            'TDS', 'Outstanding', 'Status', 'Remarks',
        ];
    }

    public function array(): array
    {
        $out = [];
        $sum = ['invoice' => 0, 'received' => 0, 'tds' => 0, 'outstanding' => 0];

        foreach ($this->rows as $p) {
            $b = optional($p->booking);
            $outstanding = BrokeragePaymentsExport::outstanding($p);
            $out[] = [
                $p->id,
                $p->booking_id,
                $p->invoice_number,
                $b->client_name,
                optional($b->project)->name,
                optional($b->developer)->name,
                $p->invoice_date ? Carbon::parse($p->invoice_date)->format('d-m-Y') : '',
                (float) $p->invoice_percent,
                $p->sign() * (float) $p->invoice_amount, // credit notes shown as minus
                (float) $p->bank_received_amount,
                $p->bank_received_date ? Carbon::parse($p->bank_received_date)->format('d-m-Y') : '',
                (float) $p->tds_amount,
                $outstanding,
                $p->isCreditNote() ? 'Credit Note' : ucwords(str_replace('_', ' ', (string) $p->status)),
                $p->remarks,
            ];
            $sum['invoice'] += $p->sign() * (float) $p->invoice_amount;
            $sum['received'] += (float) $p->bank_received_amount;
            $sum['tds'] += (float) $p->tds_amount;
            $sum['outstanding'] += $outstanding;
        }

        $out[] = [];
        $out[] = [
            'Total', '', '', '', '', '', '', '',
            $sum['invoice'], $sum['received'], '', $sum['tds'], $sum['outstanding'], '', '',
        ];

        return $out;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $last = $sheet->getHighestRow();
        $sheet->getStyle('I2:J' . $last)->getNumberFormat()->setFormatCode('#,##,##0');
        $sheet->getStyle('L2:M' . $last)->getNumberFormat()->setFormatCode('#,##,##0');
        $sheet->getStyle('H2:H' . $last)->getNumberFormat()->setFormatCode('0.00');
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]], $last => ['font' => ['bold' => true]]];
    }
}
