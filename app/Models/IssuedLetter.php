<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class IssuedLetter extends Model
{
    protected $fillable = ['user_id', 'letter_template_id', 'type', 'subject', 'body', 'letter_date', 'reference', 'issued_by', 'letter_signatory_id', 'no_signature', 'signed_pdf', 'emailed_at', 'emailed_to', 'view_token', 'opened_at', 'acknowledged_at', 'acknowledged_via'];

    protected $casts = ['letter_date' => 'date', 'no_signature' => 'boolean', 'emailed_at' => 'datetime', 'opened_at' => 'datetime', 'acknowledged_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function signatory()
    {
        return $this->belongsTo(LetterSignatory::class, 'letter_signatory_id');
    }

    public function template()
    {
        return $this->belongsTo(LetterTemplate::class, 'letter_template_id');
    }

    /** Whether the read-receipt columns exist yet (before the migration runs, everything works as before). */
    public static function tracksReceipts(): bool
    {
        static $has;

        return $has ??= Schema::hasColumn('issued_letters', 'view_token');
    }

    /** The private link in the email: opens the letter and lets the person acknowledge it, no sign-in needed. */
    public function publicUrl(): ?string
    {
        if (! self::tracksReceipts()) {
            return null;
        }
        if (! $this->view_token) {
            $this->forceFill(['view_token' => Str::random(48)])->save();
        }

        return route('letters.public', $this->view_token);
    }

    public function markOpened(): void
    {
        if (self::tracksReceipts() && ! $this->opened_at) {
            $this->forceFill(['opened_at' => now()])->save();
        }
    }

    public function acknowledge(string $via): void
    {
        if (self::tracksReceipts() && ! $this->acknowledged_at) {
            $this->forceFill(['acknowledged_at' => now(), 'acknowledged_via' => $via, 'opened_at' => $this->opened_at ?? now()])->save();
        }
    }

    /** Emailed / Opened / Acknowledged, for the HR list. */
    public function receiptStatus(): string
    {
        return $this->acknowledged_at ? 'acknowledged' : ($this->opened_at ? 'opened' : ($this->emailed_at ? 'emailed' : 'not sent'));
    }
}
