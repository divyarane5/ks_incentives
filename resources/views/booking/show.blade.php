@use('App\Support\PeopleFormat', 'F')
@extends('layouts.app')
@section('content')
@include('users.partials.people-styles')
@php
   $inr = fn ($v) => F::inr((float) ($v ?? 0));
   $pct = fn ($v) => number_format((float) ($v ?? 0), 2) . '%';
   $date = fn ($v) => F::date($v) ?? '—';

   $statusChip = [
      'approved' => ['ok', 'Approved'],
      'cancelled' => ['bad', 'Cancelled'],
   ][$booking->booking_confirm] ?? ['warn', 'Pending approval'];
   $payChip = [
      'completed' => ['ok', 'Fully collected'],
      'partial' => ['warn', 'Partly collected'],
   ][$booking->payment_status] ?? ['bad', 'Collection pending'];

   // Team: the team saved on the booking (at the time of booking), else today's reporting line
   $sales = $booking->user;
   $saved = $booking->team_source !== null || $booking->tl_user_id || $booking->sr_tl_user_id || $booking->ch_user_id;
   $tl = $saved ? $booking->teamLeader : optional($sales)->reportingManager;
   $srTl = $saved ? $booking->seniorTeamLeader : optional(optional($sales)->reportingManager)->reportingManager;
   $ch = $saved ? $booking->clusterHead : optional(optional(optional($sales)->reportingManager)->reportingManager)->reportingManager;

   $totalTds = (float) $payments->sum('tds_amount');
   $settledBrokerage = (float) ($booking->total_received_amount ?? 0) + $totalTds;
   $creditNotes = $payments->filter(fn ($p) => ! empty($p->credit_note_number));

   // Collection progress against the grand invoice total
   $grandTotal = (float) ($booking->total_grand_invoice_amount ?? 0);
   $received = (float) ($booking->total_actual_receipt_amount ?? 0);
   $pendingColl = (float) ($booking->pending_collection_amount ?? 0);
   $share = fn ($v) => $grandTotal > 0 ? max(0, min(100, round(100 * $v / $grandTotal, 1))) : 0;
   $invoicedShare = (float) ($booking->total_brokerage_percent ?? 0) > 0
      ? max(0, min(100, round(100 * (float) $booking->total_invoice_percent / (float) $booking->total_brokerage_percent)))
      : 0;

   $unit = collect([
      $booking->tower ? 'Tower ' . $booking->tower : null,
      $booking->wing ? 'Wing ' . $booking->wing : null,
      $booking->flat_no ? 'Flat ' . $booking->flat_no : null,
      $booking->configuration,
   ])->filter()->implode(' · ');
   $phone = $booking->client_contact;
@endphp
<style>
   .bkv .kp-hero .kp-sub + .kp-sub { margin-top: 2px; }
   .bkv .kp-actions { grid-template-columns: repeat(4, 1fr); }
   .bkv .kp-fact .v { font-size: 1.05rem; }
   .bkv-stmt { list-style: none; margin: 0; padding: 0; }
   .bkv-stmt li { display: flex; justify-content: space-between; gap: 12px; padding: 9px 0; border-bottom: 1px dashed var(--kp-line); font-size: .9rem; }
   .bkv-stmt li:last-child { border-bottom: 0; }
   .bkv-stmt li span:first-child { color: var(--kp-muted); }
   .bkv-stmt li span:last-child { font-weight: 600; font-variant-numeric: tabular-nums; text-align: right; }
   .bkv-stmt li.sub span:first-child { padding-left: 12px; }
   .bkv-stmt li.total { border-top: 2px solid var(--kp-line); border-bottom: 0; margin-top: 2px; }
   .bkv-stmt li.total span { color: var(--kp-navy) !important; font-weight: 700; font-size: 1rem; }
   .bkv-stmt li .minus { color: #b42318; }
   .bkv-inv { border: 1px solid var(--kp-line); border-radius: 12px; padding: 12px; margin: 10px 0; }
   .bkv-inv-top { display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; }
   .bkv-inv-top .t { font-weight: 700; color: var(--kp-text); }
   .bkv-inv-top .m { font-size: .78rem; color: var(--kp-muted); }
   .bkv-inv-top .r { text-align: right; flex-shrink: 0; }
   .bkv-inv-top .r .amt { font-weight: 700; color: var(--kp-navy); font-variant-numeric: tabular-nums; }
   .bkv-inv-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px; margin-top: 10px; }
   .bkv-inv-grid div { background: #f6f8fb; border-radius: 8px; padding: 6px 8px; min-width: 0; }
   .bkv-inv-grid .l { font-size: .64rem; text-transform: uppercase; letter-spacing: .04em; color: var(--kp-muted); font-weight: 600; }
   .bkv-inv-grid .v { font-weight: 600; font-size: .85rem; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
   .bkv-inv-grid .v.due { color: #b42318; }
   .bkv-inv-note { font-size: .78rem; color: var(--kp-muted); margin-top: 8px; }
   .bkv-bar-line { display: flex; justify-content: space-between; font-size: .8rem; color: var(--kp-muted); gap: 8px; flex-wrap: wrap; }
   .bkv-bar-line b { color: var(--kp-text); }
   @media (min-width: 768px) {
      .bkv .kp-actions { grid-template-columns: repeat(4, 96px); }
      .bkv-inv-grid { grid-template-columns: repeat(6, 1fr); }
      .bkv-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
      .bkv-cols > .kp-panel { margin-bottom: 14px; }
   }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp bkv">

   <div class="kp-crumb">
      <a href="{{ route('booking.index') }}"><i class="bx bx-chevron-left"></i> Bookings</a>
      <span>/</span>
      <span>#{{ $booking->id }}</span>
   </div>

   {{-- ================= HEADER ================= --}}
   <div class="kp-hero">
      <div class="kp-hero-top">
         <div class="kp-avatar-initials" aria-hidden="true">{{ F::initials($booking->client_name) }}</div>
         <div style="min-width:0">
            <h1>{{ $booking->client_name }}</h1>
            <div class="kp-sub">{{ optional($booking->project)->name ?? '—' }} · {{ optional($booking->developer)->name ?? '—' }}</div>
            @if($unit)
            <div class="kp-sub">{{ $unit }}</div>
            @endif
            <div class="kp-chips">
               <span class="kp-chip gold">#{{ $booking->id }}</span>
               <span class="kp-chip {{ $statusChip[0] }}">{{ $statusChip[1] }}</span>
               <span class="kp-chip {{ $payChip[0] }}">{{ $payChip[1] }}</span>
               <span class="kp-chip"><i class="bx bx-calendar"></i> {{ $date($booking->booking_date) }}</span>
               @if($booking->trashed())
               <span class="kp-chip bad">Deleted</span>
               @endif
            </div>
         </div>
      </div>
      @if(!isset($pdf))
      <div class="kp-actions">
         @can('booking-edit')
         <a class="kp-act" href="{{ route('booking.edit', $booking->id) }}"><i class="bx bx-edit-alt"></i>Edit</a>
         @endcan
         <a class="kp-act" href="{{ route('booking.pdf', $booking->id) }}"><i class="bx bx-download"></i>PDF</a>
         <a class="kp-act {{ $phone ? '' : 'disabled' }}" href="{{ $phone ? 'tel:' . $phone : '#' }}"><i class="bx bx-phone"></i>Call client</a>
         <a class="kp-act" href="{{ route('booking.index') }}"><i class="bx bx-list-ul"></i>All bookings</a>
      </div>
      @endif
   </div>

   {{-- ================= KEY NUMBERS ================= --}}
   <div class="kp-facts">
      <div class="kp-fact">
         <div class="l">Agreement value</div>
         <div class="v kp-money">{{ $inr($booking->agreement_value) }}</div>
         <div class="s">Booking amount {{ $inr($booking->booking_amount) }}</div>
      </div>
      <div class="kp-fact">
         <div class="l">Brokerage</div>
         <div class="v">{{ $pct($booking->total_brokerage_percent) }}</div>
         <div class="s">Revenue {{ $inr($booking->current_effective_amount) }}</div>
      </div>
      <div class="kp-fact">
         <div class="l">Final revenue</div>
         <div class="v kp-money">{{ $inr($booking->final_revenue) }}</div>
         <div class="s">After kicker and passback</div>
      </div>
      <div class="kp-fact">
         <div class="l">Pending collection</div>
         <div class="v kp-money" style="{{ $pendingColl > 0 ? 'color:#b42318' : '' }}">{{ $inr($pendingColl) }}</div>
         <div class="s">Invoiced, not yet received</div>
      </div>
   </div>

   {{-- ================= COLLECTION PROGRESS ================= --}}
   <div class="kp-panel">
      <div class="kp-panel-h">
         <h2><i class="bx bx-wallet"></i> Collection</h2>
         <span class="kp-note">{{ $invoicedShare }}% of brokerage invoiced</span>
      </div>
      <div class="kp-panel-b">
         @if($grandTotal > 0)
         <div class="kp-bar" role="img" aria-label="Received {{ $share($received) }}%, TDS {{ $share($totalTds) }}%, pending {{ $share($pendingColl) }}%">
            <span style="width: {{ $share($received) }}%; background: #1a7f3c"></span>
            <span style="width: {{ $share($totalTds) }}%; background: var(--kp-gold)"></span>
            <span style="width: {{ $share($pendingColl) }}%; background: #f0b4ae"></span>
         </div>
         <div class="kp-legend">
            <span><i style="background:#1a7f3c"></i>Received {{ $inr($received) }}</span>
            <span><i style="background:var(--kp-gold)"></i>TDS {{ $inr($totalTds) }}</span>
            <span><i style="background:#f0b4ae"></i>Pending {{ $inr($pendingColl) }}</span>
         </div>
         <div class="bkv-bar-line mt-2">
            <span>Grand invoice (incl. GST) <b>{{ $inr($grandTotal) }}</b></span>
            <span>Settled brokerage <b>{{ $inr($settledBrokerage) }}</b></span>
         </div>
         @else
         <div class="kp-empty">No invoice raised yet. Add one from the booking list (⋮ menu, Add Payment).</div>
         @endif
      </div>
   </div>

   <div class="bkv-cols">
      {{-- ================= BOOKING DETAILS ================= --}}
      <div class="kp-panel">
         <div class="kp-panel-h"><h2><i class="bx bx-detail"></i> Booking details</h2></div>
         <div class="kp-panel-b">
            <dl class="kp-fields one">
               <div class="kp-field"><dt>Client</dt><dd>{{ $booking->client_name }}</dd></div>
               <div class="kp-field"><dt>Client contact</dt>
                  <dd class="{{ $phone ? '' : 'empty' }}">@if($phone)<a href="tel:{{ $phone }}">{{ $phone }}</a>@else Not added @endif</dd></div>
               <div class="kp-field"><dt>Booking date</dt><dd>{{ $date($booking->booking_date) }}</dd></div>
               <div class="kp-field"><dt>Lead source</dt><dd class="{{ $booking->lead_source ? '' : 'empty' }}">{{ $booking->lead_source ?: 'Not added' }}</dd></div>
               <div class="kp-field"><dt>Project</dt><dd>{{ optional($booking->project)->name ?? '—' }}</dd></div>
               <div class="kp-field"><dt>Developer</dt><dd>{{ optional($booking->developer)->name ?? '—' }}</dd></div>
               <div class="kp-field"><dt>Unit</dt><dd class="{{ $unit ? '' : 'empty' }}">{{ $unit ?: 'Not added' }}</dd></div>
               <div class="kp-field"><dt>Registration</dt>
                  <dd>{{ $booking->registration_confirm ? 'Done' . ($booking->registration_date ? ' on ' . $date($booking->registration_date) : '') : 'Not yet' }}</dd></div>
               @if($booking->remark)
               <div class="kp-field"><dt>Remark</dt><dd>{{ $booking->remark }}</dd></div>
               @endif
            </dl>
         </div>
      </div>

      <div>
         {{-- ================= TEAM ================= --}}
         <div class="kp-panel">
            <div class="kp-panel-h">
               <h2><i class="bx bx-group"></i> Team</h2>
               <span class="kp-note">{{ $saved ? 'At the time of booking' : 'Current reporting line' }}</span>
            </div>
            <div class="kp-panel-b">
               <ul class="kp-list">
                  @foreach([['Sales manager (FOS)', $sales], ['Team leader', $tl], ['Sr. team leader', $srTl], ['Cluster head', $ch]] as [$label, $person])
                  <li>
                     <div class="ic">{{ $person ? F::initials($person->name) : '–' }}</div>
                     <div class="bd">
                        <div class="t">{{ $person->name ?? '—' }}</div>
                        <div class="m">{{ $label }}</div>
                     </div>
                  </li>
                  @endforeach
               </ul>
            </div>
         </div>

         {{-- ================= BROKERAGE ================= --}}
         <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-line-chart"></i> Brokerage</h2></div>
            <div class="kp-panel-b">
               <ul class="bkv-stmt">
                  <li><span>Base brokerage</span><span>{{ $pct($booking->base_brokerage_percent) }}</span></li>
                  <li><span>+ Site ladder</span><span>{{ $pct($booking->site_ladder_percent) }}</span></li>
                  <li><span>+ AOP ladder</span><span>{{ $pct($booking->aop_ladder_percent) }}</span></li>
                  <li><span><b>Total brokerage</b></span><span>{{ $pct($booking->total_brokerage_percent) }}</span></li>
                  <li><span>Revenue on {{ $inr($booking->agreement_value) }}</span><span>{{ $inr($booking->current_effective_amount) }}</span></li>
                  <li class="sub"><span>+ Additional kicker</span><span>{{ $inr($booking->additional_kicker) }}</span></li>
                  <li class="sub"><span>− Passback</span><span class="{{ (float) $booking->passback > 0 ? 'minus' : '' }}">{{ $inr($booking->passback) }}</span></li>
                  <li class="total"><span>Final revenue</span><span>{{ $inr($booking->final_revenue) }}</span></li>
               </ul>
            </div>
         </div>
      </div>
   </div>

   {{-- ================= INVOICES ================= --}}
   <div class="kp-panel">
      <div class="kp-panel-h">
         <h2><i class="bx bx-receipt"></i> Invoices</h2>
         <span class="kp-note">{{ $payments->count() }} {{ \Illuminate\Support\Str::plural('invoice', $payments->count()) }} · {{ $pct($booking->total_invoice_percent) }} invoiced</span>
      </div>
      <div class="kp-panel-b">
         @forelse($payments as $payment)
         @php
            $isCredit = $payment->isCreditNote();
            $grand = $payment->sign() * ((float) $payment->invoice_amount + (float) $payment->total_gst_amount);
            $due = $isCredit ? 0 : max(0, $grand - ((float) $payment->actual_receipt_amount + (float) $payment->tds_amount));
            $chip = $isCredit ? '' : (['received' => 'ok', 'partial' => 'warn'][$payment->status] ?? 'bad');
            $chipText = $isCredit ? 'Credit note (minus)' : (['received' => 'Received', 'partial' => 'Part received', 'invoice_raised' => 'Awaiting payment'][$payment->status] ?? ucfirst(str_replace('_', ' ', (string) $payment->status)));
         @endphp
         <div class="bkv-inv">
            <div class="bkv-inv-top">
               <div style="min-width:0">
                  <div class="t">{{ $payment->invoice_number ?: 'No invoice number' }}</div>
                  <div class="m">
                     {{ ucfirst(str_replace('_', ' ', $payment->invoice_type ?? 'invoice')) }}
                     · {{ (float) $payment->invoice_percent > 0 ? ($isCredit ? '−' : '') . $pct($payment->invoice_percent) : ($isCredit ? 'Credit' : 'Additional') }}
                     · {{ $date($payment->invoice_date) }}
                  </div>
               </div>
               <div class="r">
                  <div class="amt">{{ $inr($grand) }}</div>
                  <span class="kp-chip {{ $chip }}">{{ $chipText }}</span>
               </div>
            </div>
            <div class="bkv-inv-grid">
               <div><div class="l">Invoice</div><div class="v">{{ $inr($payment->sign() * (float) $payment->invoice_amount) }}</div></div>
               <div><div class="l">GST</div><div class="v">{{ $inr($payment->sign() * (float) $payment->total_gst_amount) }}</div></div>
               <div><div class="l">Received</div><div class="v">{{ $inr($payment->actual_receipt_amount) }}</div></div>
               <div><div class="l">In bank</div><div class="v">{{ $inr($payment->bank_received_amount) }}</div></div>
               <div><div class="l">TDS</div><div class="v">{{ $inr($payment->tds_amount) }}</div></div>
               <div><div class="l">Pending</div><div class="v {{ $due > 0 ? 'due' : '' }}">{{ $inr($due) }}</div></div>
            </div>
            @if($payment->credit_note_number)
            <div class="bkv-inv-note"><i class="bx bx-error-circle"></i> Credit note {{ $payment->credit_note_number }} · {{ $date($payment->credit_note_date) }}{{ $payment->credit_note_reason ? ' · ' . $payment->credit_note_reason : '' }}</div>
            @endif
         </div>
         @empty
         <div class="kp-empty">No invoices yet.</div>
         @endforelse

         @if($payments->count())
         <ul class="bkv-stmt mt-2">
            <li><span>Invoice amount</span><span>{{ $inr($booking->total_invoice_amount) }}</span></li>
            <li><span>GST</span><span>{{ $inr($booking->total_gst_amount) }}</span></li>
            <li class="total"><span>Grand invoice</span><span>{{ $inr($booking->total_grand_invoice_amount) }}</span></li>
         </ul>
         @endif
      </div>
   </div>

   {{-- ================= CREDIT NOTES (only when there are any) ================= --}}
   @if($creditNotes->count())
   <div class="kp-panel">
      <div class="kp-panel-h">
         <h2><i class="bx bx-error-circle"></i> Credit notes</h2>
         <span class="kp-note">{{ $creditNotes->count() }} · {{ $inr($creditNotes->sum('invoice_amount')) }}</span>
      </div>
      <div class="kp-panel-b">
         <ul class="kp-list">
            @foreach($creditNotes as $payment)
            <li>
               <div class="ic"><i class="bx bx-receipt"></i></div>
               <div class="bd">
                  <div class="t">{{ $payment->credit_note_number }}</div>
                  <div class="m">{{ $date($payment->credit_note_date) }} · against {{ $payment->invoice_number ?: '—' }}{{ $payment->credit_note_reason ? ' · ' . $payment->credit_note_reason : '' }}</div>
               </div>
               <div class="r">
                  <div class="fw-bold">{{ $inr((float) $payment->invoice_amount + (float) $payment->total_gst_amount) }}</div>
                  <div class="m">incl. GST</div>
               </div>
            </li>
            @endforeach
         </ul>
      </div>
   </div>
   @endif

   <div class="bkv-cols">
      {{-- ================= SETTLEMENT ================= --}}
      <div class="kp-panel">
         <div class="kp-panel-h"><h2><i class="bx bx-money"></i> Settlement</h2></div>
         <div class="kp-panel-b">
            <ul class="bkv-stmt">
               <li><span>Received from developer (incl. GST)</span><span>{{ $inr($booking->total_actual_receipt_amount) }}</span></li>
               <li><span>Credited to bank (excl. GST)</span><span>{{ $inr($booking->total_received_amount) }}</span></li>
               <li><span>TDS deducted by developer</span><span>{{ $inr($totalTds) }}</span></li>
               <li><span>Settled brokerage (bank + TDS)</span><span>{{ $inr($settledBrokerage) }}</span></li>
               <li><span>Brokerage not yet invoiced</span><span>{{ $pct($booking->pending_brokerage_percent) }}</span></li>
               <li><span>Brokerage not yet settled (final revenue − settled)</span><span>{{ $inr($booking->pending_brokerage_amount) }}</span></li>
               <li class="total"><span>Pending collection</span><span>{{ $inr($booking->pending_collection_amount) }}</span></li>
            </ul>
         </div>
      </div>

      {{-- ================= TIMELINE ================= --}}
      <div class="kp-panel">
         <div class="kp-panel-h"><h2><i class="bx bx-time-five"></i> Timeline</h2></div>
         <div class="kp-panel-b pt-3">
            <ul class="kp-timeline">
               <li class="{{ $timeline->isEmpty() ? 'now' : '' }}">
                  <div class="t">Booked</div>
                  <div class="m">{{ $date($booking->booking_date) }} · {{ $inr($booking->agreement_value) }} at {{ $pct($booking->total_brokerage_percent) }}</div>
               </li>
               @foreach($timeline as $payment)
               <li class="{{ $loop->last ? 'now' : '' }}">
                  <div class="t">{{ ucfirst(str_replace('_', ' ', $payment->invoice_type ?? 'invoice')) }} {{ $payment->invoice_number }}</div>
                  <div class="m">
                     {{ $date($payment->invoice_date) }} · invoiced {{ $inr((float) $payment->invoice_amount + (float) $payment->total_gst_amount) }}
                     · received {{ $inr($payment->actual_receipt_amount) }}
                     @if((float) $payment->tds_amount > 0) · TDS {{ $inr($payment->tds_amount) }} @endif
                  </div>
               </li>
               @endforeach
            </ul>
         </div>
      </div>
   </div>
</div>
@endsection
