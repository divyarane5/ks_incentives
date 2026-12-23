<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off: a booking is "completed" only when its full brokerage is invoiced
 * and every invoice is paid. Bookings marked completed while part of the
 * brokerage is not yet invoiced become "partial". Only payment_status changes.
 *
 * Fully invoiced = invoiced % is within 0.05% of the brokerage %, OR the
 * invoiced amount is at least 99% of the brokerage amount (same rule as
 * BookingBrokeragePaymentController).
 */
class RefreshBookingPaymentStatus extends Command
{
    protected $signature = 'bookings:refresh-payment-status
        {--dry-run : Only list what would change}
        {--only= : Comma-separated booking IDs to change (others are left alone)}';

    protected $description = 'Mark bookings "partial" when they show completed but not all brokerage is invoiced';

    public function handle(): int
    {
        $query = DB::table('bookings')
            ->where('payment_status', 'completed')
            ->whereRaw('total_invoice_percent + 0.05 < total_brokerage_percent')
            ->whereRaw('total_invoice_amount < 0.99 * current_effective_amount')
            ->orderBy('id');

        if ($this->option('only')) {
            $ids = array_filter(array_map('intval', explode(',', (string) $this->option('only'))));
            $query->whereIn('id', $ids);
        }

        $rows = $query->get([
            'id', 'client_name', 'total_invoice_percent', 'total_brokerage_percent',
            'total_invoice_amount', 'current_effective_amount', 'total_grand_invoice_amount',
            'total_actual_receipt_amount', 'total_received_amount',
        ]);

        if ($rows->isEmpty()) {
            $this->info('Nothing to change.');

            return self::SUCCESS;
        }

        $n = fn ($v) => number_format((float) $v, 0);
        $this->table(
            ['Booking', 'Client', 'Inv %', 'Brok %', 'Invoiced ₹', 'Brokerage ₹', 'Grand inv ₹', 'Received ₹', 'In bank ₹', 'Invoices'],
            $rows->map(fn ($r) => [
                $r->id, mb_strimwidth((string) $r->client_name, 0, 24, '…'),
                $r->total_invoice_percent, $r->total_brokerage_percent,
                $n($r->total_invoice_amount), $n($r->current_effective_amount),
                $n($r->total_grand_invoice_amount), $n($r->total_actual_receipt_amount), $n($r->total_received_amount),
                DB::table('booking_brokerage_payments')->where('booking_id', $r->id)->whereNull('deleted_at')->count(),
            ])
        );

        if ($this->option('dry-run')) {
            $this->info($rows->count().' booking(s) would change from completed to partial. Nothing saved (dry run).');

            return self::SUCCESS;
        }

        DB::table('bookings')->whereIn('id', $rows->pluck('id'))->update(['payment_status' => 'partial']);
        $this->info($rows->count().' booking(s) changed from completed to partial: '.$rows->pluck('id')->implode(', '));

        return self::SUCCESS;
    }
}
