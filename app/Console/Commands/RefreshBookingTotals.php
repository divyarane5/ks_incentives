<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\BookingPaymentSummary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off after credit notes started counting as minus (2 Jan 2027): work out again the
 * invoiced totals and payment status of bookings that have a credit note.
 * --all does every booking. --dry-run shows what would change and saves nothing.
 */
class RefreshBookingTotals extends Command
{
    protected $signature = 'bookings:refresh-totals
        {--all : Every booking, not only those with a credit note}
        {--dry-run : Only list what would change}';

    protected $description = 'Recalculate booking invoice totals and payment status (credit notes count as minus)';

    public function handle(BookingPaymentSummary $summary): int
    {
        $ids = $this->option('all')
            ? Booking::withTrashed()->orderBy('id')->pluck('id')
            : DB::table('booking_brokerage_payments')->whereNull('deleted_at')
                ->where('invoice_type', 'credit_note')->distinct()->orderBy('booking_id')->pluck('booking_id');

        if ($ids->isEmpty()) {
            $this->info('No bookings to check.');

            return self::SUCCESS;
        }

        $cols = ['total_invoice_percent', 'total_invoice_amount', 'total_grand_invoice_amount', 'pending_collection_amount', 'pending_brokerage_percent', 'payment_status'];
        $changed = [];

        DB::beginTransaction();
        foreach ($ids as $id) {
            $before = (array) DB::table('bookings')->where('id', $id)->first($cols);
            $summary->refresh($id);
            $after = (array) DB::table('bookings')->where('id', $id)->first($cols);
            if ($before != $after) {
                $changed[] = [$id, $before['total_invoice_percent'] . ' → ' . $after['total_invoice_percent'],
                    number_format((float) $before['total_invoice_amount']) . ' → ' . number_format((float) $after['total_invoice_amount']),
                    $before['payment_status'] . ' → ' . $after['payment_status']];
            }
        }

        if ($changed) {
            $this->table(['Booking', 'Invoiced %', 'Invoiced ₹', 'Status'], $changed);
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->info(count($changed) . ' of ' . $ids->count() . ' booking(s) would change. Nothing saved (dry run).');
        } else {
            DB::commit();
            $this->info(count($changed) . ' of ' . $ids->count() . ' booking(s) changed.');
        }

        return self::SUCCESS;
    }
}
