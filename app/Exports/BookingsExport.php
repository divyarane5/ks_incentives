<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Bookings Excel, separated by financial year (April to March).
 * One "Summary" sheet with a line per financial year, then one sheet
 * per financial year, newest first.
 */
class BookingsExport implements Export, WithMultipleSheets
{
    protected Collection $bookings;

    public function __construct($bookings)
    {
        $this->bookings = collect($bookings);
    }

    /** Start year of the financial year a date falls in, e.g. 2025 for FY 2025-26. */
    public static function fyStart($date): ?int
    {
        if (empty($date)) {
            return null;
        }
        $d = Carbon::parse($date);

        return $d->month >= 4 ? $d->year : $d->year - 1;
    }

    public static function fyLabel(?int $start): string
    {
        return $start === null
            ? 'No booking date'
            : 'FY ' . $start . '-' . substr((string) ($start + 1), -2);
    }

    public function sheets(): array
    {
        $byYear = $this->bookings
            ->groupBy(fn ($b) => (string) (self::fyStart($b->booking_date) ?? 'none'))
            // Newest year first; bookings without a date go last
            ->sortKeysUsing(fn ($a, $b) => $a === 'none' ? 1 : ($b === 'none' ? -1 : strcmp($b, $a)));

        $sheets = [new BookingsSummarySheet($byYear)];

        foreach ($byYear as $key => $rows) {
            $label = self::fyLabel($key === 'none' ? null : (int) $key);
            $sheets[] = new BookingsYearSheet($label, $rows);
        }

        return $sheets;
    }
}
