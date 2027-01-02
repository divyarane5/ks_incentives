<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingBrokeragePayment;

/**
 * Totals on a booking from its invoices and receipts (invoiced %, GST, received, pending)
 * and its payment status. Run after an invoice is added, changed or deleted, and after the
 * booking's brokerage changes (pending brokerage and "completed" depend on it).
 *
 * Completed = every invoice is paid AND the full brokerage % is invoiced (user rule, 3 Dec 2026).
 */
class BookingPaymentSummary
{
    public function refresh($bookingId): void
    {
        $booking = Booking::withTrashed()->find($bookingId);
        if (! $booking) {
            return;
        }

        $payments = BookingBrokeragePayment::where('booking_id', $bookingId);

        // Credit notes count as minus on the invoiced side
        $signed = (clone $payments)->selectRaw(BookingBrokeragePayment::signedSum('invoice_percent') . ' AS pct, '
            . BookingBrokeragePayment::signedSum('invoice_amount') . ' AS amt, '
            . BookingBrokeragePayment::signedSum('total_gst_amount') . ' AS gst')->toBase()->first();
        $totalInvoicePercent = max(0, (float) $signed->pct);
        $totalInvoiceAmount = max(0, (float) $signed->amt);
        $totalGSTAmount = max(0, (float) $signed->gst);
        $totalGrandInvoiceAmount = $totalInvoiceAmount + $totalGSTAmount;

        // Total received from the developer (including GST)
        $totalActualReceiptAmount = (float) $payments->sum('actual_receipt_amount');
        // Bank receipt excluding GST (used for brokerage and incentives)
        $totalReceivedAmount = (float) $payments->sum('bank_received_amount');
        // TDS deducted by the developer
        $totalTdsAmount = (float) $payments->sum('tds_amount');

        $pendingCollectionAmount = max(0, $totalGrandInvoiceAmount - ($totalActualReceiptAmount + $totalTdsAmount));

        $totalBrokeragePercent = (float) $booking->total_brokerage_percent;
        $pendingBrokeragePercent = max(0, $totalBrokeragePercent - $totalInvoicePercent);
        $pendingBrokerageAmount = max(0, (float) $booking->final_revenue - ($totalReceivedAmount + $totalTdsAmount));

        $settled = $totalActualReceiptAmount + $totalTdsAmount;
        if ($settled <= 0) {
            $status = 'pending';
        } elseif (round($settled, 2) < round($totalGrandInvoiceAmount, 2)) {
            $status = 'partial';
        } elseif (
            // Every invoice so far is paid, but part of the brokerage is not invoiced yet.
            // Small rounding gaps (up to 0.05% or 1% of the amount) count as fully invoiced.
            $totalInvoicePercent + 0.05 < $totalBrokeragePercent
            && $totalInvoiceAmount < 0.99 * (float) $booking->current_effective_amount
        ) {
            $status = 'partial';
        } else {
            $status = 'completed';
        }

        // Straight to the table: these totals must not re-run brokerage or the team fill.
        Booking::withTrashed()->whereKey($bookingId)->toBase()->update([
            'invoice_raised' => $totalInvoicePercent > 0 || $totalInvoiceAmount > 0 ? 1 : 0,
            'total_invoice_percent' => round($totalInvoicePercent, 2),
            'total_invoice_amount' => round($totalInvoiceAmount, 2),
            'total_gst_amount' => round($totalGSTAmount, 2),
            'total_grand_invoice_amount' => round($totalGrandInvoiceAmount, 2),
            'total_actual_receipt_amount' => round($totalActualReceiptAmount, 2),
            'total_received_amount' => round($totalReceivedAmount, 2),
            'pending_collection_amount' => round($pendingCollectionAmount, 2),
            'pending_brokerage_percent' => round($pendingBrokeragePercent, 2),
            'pending_brokerage_amount' => round($pendingBrokerageAmount, 2),
            'payment_status' => $status,
            'updated_at' => now(),
        ]);
    }
}
