<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookingBrokeragePayment extends Model
{
    use SoftDeletes;

    protected $fillable = [
            
        'booking_id',
        'invoice_number',
        'invoice_percent',
        'invoice_amount',
        'invoice_date',

        'bank_received_amount',
        'actual_receipt_amount',   // <-- add here
        'tds_amount',

        'cgst_percent',
        'cgst_amount',
        'sgst_percent',
        'sgst_amount',
        'total_gst_amount',

        'remarks',
        'status',

    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * A credit note takes back part of what was invoiced: its %, amount and GST are saved as
     * positive numbers and count as minus in every total (user decision, 2 Jan 2027).
     */
    public function isCreditNote(): bool
    {
        return $this->invoice_type === 'credit_note';
    }

    /** +1 for an invoice, -1 for a credit note. */
    public function sign(): int
    {
        return $this->isCreditNote() ? -1 : 1;
    }

    /** SQL sum of a column with credit notes counted as minus. */
    public static function signedSum(string $column): string
    {
        return "COALESCE(SUM(CASE WHEN invoice_type = 'credit_note' THEN -{$column} ELSE {$column} END), 0)";
    }

    /** What is still to be collected on this row (0 for a credit note). */
    public function outstanding(): float
    {
        if ($this->isCreditNote()) {
            return 0;
        }
        return max(0, (float) $this->invoice_amount - (float) $this->bank_received_amount - (float) $this->tds_amount);
    }

    public function billingEntity()
    {
        return $this->belongsTo(
            DeveloperBillingEntity::class,
            'developer_billing_entity_id'
        );
    }

    public function companyBank()
    {
        return $this->belongsTo(
            CompanyBankAccount::class,
            'company_bank_account_id'
        );
    }
}