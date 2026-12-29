<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Brokerage invoices Excel, separated by financial year (April to March)
 * of each invoice's own date. A "Summary" sheet with a line per year,
 * then one sheet per year, newest first.
 */
class BrokeragePaymentsExport implements Export, WithMultipleSheets
{
    protected Collection $payments;

    public function __construct($payments)
    {
        $this->payments = collect($payments);
    }

    public function sheets(): array
    {
        $byYear = $this->payments
            ->groupBy(function ($p) {
                $fy = BookingsExport::fyStart($p->invoice_date);
                return $fy === null ? 'none' : ($fy < 2000 ? 'bad' : (string) $fy);
            })
            // Newest year first; wrong and missing dates go last
            ->sortKeysUsing(function ($a, $b) {
                $rank = fn ($k) => $k === 'none' ? 2 : ($k === 'bad' ? 1 : 0);
                return $rank($a) <=> $rank($b) ?: strcmp($b, $a);
            });

        $sheets = [new BrokeragePaymentsSummarySheet($byYear)];

        foreach ($byYear as $key => $rows) {
            $label = self::yearLabel($key);
            $sheets[] = new BrokeragePaymentsYearSheet($label, $rows);
        }

        return $sheets;
    }

    public static function yearLabel($key): string
    {
        return $key === 'none' ? 'No invoice date'
            : ($key === 'bad' ? 'Wrong invoice date' : BookingsExport::fyLabel((int) $key));
    }

    public static function outstanding($p): float
    {
        return max(0, (float) $p->invoice_amount - (float) $p->bank_received_amount - (float) $p->tds_amount);
    }
}
