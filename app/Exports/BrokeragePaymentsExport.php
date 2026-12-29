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
            ->groupBy(fn ($p) => (string) (BookingsExport::fyStart($p->invoice_date) ?? 'none'))
            ->sortKeysUsing(fn ($a, $b) => $a === 'none' ? 1 : ($b === 'none' ? -1 : strcmp($b, $a)));

        $sheets = [new BrokeragePaymentsSummarySheet($byYear)];

        foreach ($byYear as $key => $rows) {
            $label = $key === 'none' ? 'No invoice date' : BookingsExport::fyLabel((int) $key);
            $sheets[] = new BrokeragePaymentsYearSheet($label, $rows);
        }

        return $sheets;
    }

    public static function outstanding($p): float
    {
        return max(0, (float) $p->invoice_amount - (float) $p->bank_received_amount - (float) $p->tds_amount);
    }
}
