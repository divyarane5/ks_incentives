@extends('layouts.app')
@section('content')
@include('users.partials.people-styles')
<style>
   /* ---------- KeyBookings list (phone first) ---------- */
   .bk .kp-hero h1 { margin-bottom: 4px; }
   .bk-hero-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; position: relative; z-index: 1; }
   .bk-hero-btns { display: flex; gap: 6px; flex-shrink: 0; }
   .bk-hero-btns .btn { font-size: .8rem; padding: 7px 12px; border-radius: 9px; white-space: nowrap; }
   .bk-fy { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; margin: 14px -16px 0; padding: 0 16px; position: relative; z-index: 1; }
   .bk-fy::-webkit-scrollbar { display: none; }
   .bk-fy button { flex: 0 0 auto; border: 1px solid color-mix(in srgb, #fff 28%, transparent); background: transparent; color: #fff; border-radius: 999px; padding: 6px 13px; font-size: .8rem; font-weight: 600; white-space: nowrap; }
   .bk-fy button.on { background: var(--kp-gold); border-color: var(--kp-gold); color: var(--kp-navy); }
   .bk .kp-fact .v { font-size: 1.05rem; }
   .bk .kp-fact .v.loading { color: #c4cad6; }

   .bk-filter-toggle { width: 100%; display: flex; align-items: center; justify-content: space-between; background: #fff; border: 1px solid var(--kp-line); border-radius: 12px; padding: 11px 14px; font-weight: 700; color: var(--kp-navy); margin-bottom: 10px; }
   .bk-filter-toggle .n { background: var(--kp-gold); color: var(--kp-navy); border-radius: 999px; font-size: .72rem; padding: 2px 8px; margin-left: 6px; }
   .bk-filter-toggle .n:empty { display: none; }
   .bk-filters .kp-panel-b { padding: 12px 14px 14px; }
   .bk-filters label { font-size: .72rem; font-weight: 600; color: var(--kp-muted); text-transform: uppercase; letter-spacing: .04em; margin-bottom: 3px; display: block; }
   .bk-filters .form-control, .bk-filters .form-select, .bk-filters .bootstrap-select > .dropdown-toggle { min-height: 42px; border-radius: 10px; font-size: 15px; }
   .bk-filters .bootstrap-select { width: 100% !important; }
   .bk-filter-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
   .bk-filter-actions .btn { min-height: 42px; border-radius: 10px; font-weight: 700; flex: 1 1 0; }

   /* list panel + datatables controls */
   .bk-list .kp-panel-h { flex-wrap: wrap; }
   .bk-list .dataTables_wrapper { padding: 0; }
   .bk-list .dataTables_length, .bk-list .dataTables_filter { padding: 10px 14px 0; }
   .bk-list .dataTables_filter { text-align: left !important; }
   .bk-list .dataTables_filter label { width: 100%; font-size: 0; display: block; }
   .bk-list .dataTables_filter input { display: block !important; }
   .bk-list .dataTables_filter input { width: 100% !important; margin: 0 !important; min-height: 42px; border-radius: 10px; font-size: 15px; padding-left: 36px !important; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='none' stroke='%236b778c' stroke-width='2' viewBox='0 0 24 24'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E") no-repeat 12px center; }
   .bk-list .dataTables_length { display: none; }
   @media (min-width: 768px) { .bk-list .dataTables_length { display: block; } .bk-list .dataTables_filter { text-align: right !important; margin-left: auto; } .bk-list .dataTables_length label { font-size: .8rem; color: var(--kp-muted); } }
   .bk-list .dataTables_info { padding: 12px 14px 0 !important; font-size: .8rem; color: var(--kp-muted); }
   .bk-list .dataTables_paginate { padding: 8px 14px 14px !important; }
   .bk-list .dataTables_paginate .pagination { justify-content: center; flex-wrap: wrap; margin: 0; }
   .bk-list .dataTables_processing { top: 60px !important; z-index: 4; border-radius: 10px; }

   #booking-datatable { font-size: .84rem; margin: 0 !important; border-collapse: collapse !important; }
   #booking-datatable thead th, .bk-list .dataTables_scrollHead th { background: #f6f8fb; color: var(--kp-muted); font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 700; border-bottom: 1px solid var(--kp-line) !important; white-space: nowrap; }
   #booking-datatable tbody td { vertical-align: middle; border-color: var(--kp-line); }
   #booking-datatable tbody tr:hover td { background: #fafbfd; }
   #booking-datatable td.bk-id a { font-weight: 700; color: var(--kp-navy); }
   #booking-datatable td.bk-client .c { font-weight: 600; color: var(--kp-text); }
   #booking-datatable td.bk-client .p { font-size: .75rem; color: var(--kp-muted); }
   #booking-datatable td.bk-num { text-align: right; font-variant-numeric: tabular-nums; }
   #booking-datatable select, #bookingCards select.bk-status { width: 118px; border: 1px solid var(--kp-line); border-radius: 8px; padding: 4px 6px; font-size: .78rem; background: #fff; }

   /* phone cards */
   #bookingCards { display: none; padding: 10px 14px 0; }
   .bk-card { border: 1px solid var(--kp-line); border-radius: 12px; padding: 12px; margin-bottom: 10px; background: #fff; }
   .bk-card-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
   .bk-card-top a.t { font-weight: 700; color: var(--kp-text); font-size: .98rem; text-decoration: none; display: block; }
   .bk-card .m { font-size: .78rem; color: var(--kp-muted); }
   .bk-card .id { font-size: .72rem; font-weight: 700; color: var(--kp-navy); background: var(--rs-navy-soft, #eef1f6); border-radius: 6px; padding: 2px 7px; white-space: nowrap; }
   .bk-card-nums { display: grid; grid-template-columns: repeat(4, 1fr); gap: 5px; margin: 10px 0; }
   .bk-card-nums > div { background: #f6f8fb; border-radius: 8px; padding: 5px 6px; min-width: 0; }
   .bk-card-nums .l { font-size: .6rem; text-transform: uppercase; letter-spacing: .04em; color: var(--kp-muted); font-weight: 600; }
   .bk-card-nums .v { font-weight: 700; color: var(--kp-navy); font-size: .8rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
   .bk-card-foot { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
   .bk-card-foot .grow { flex: 1; }
   .bk-card-foot .badge { font-size: .7rem; }
   .bk-card-team { font-size: .78rem; color: var(--kp-muted); margin-top: 8px; }
   .bk-card-team b { color: var(--kp-text); font-weight: 600; }
   .bk-empty { text-align: center; color: var(--kp-muted); padding: 24px 0; }

   @media (max-width: 767.98px) {
      .bk-list .dataTables_scroll, .bk-list table#booking-datatable { display: none !important; }
      #bookingCards { display: block; }
      .bk-list .dataTables_paginate .paginate_button.page-item:not(.previous):not(.next):not(.active) { display: none; }
   }
   @media (min-width: 768px) {
      .bk-filter-toggle { display: none; }
      .bk-filters.collapse:not(.show) { display: block; }
      .bk-filter-actions .btn { flex: 0 0 auto; min-width: 130px; }
      .bk-fy { margin: 16px 0 0; padding: 0; }
      .bk-list .dataTables_filter { max-width: 360px; }
   }
</style>
<div id="statusMsg" style="position:fixed; top:20px; right:20px; z-index:9999;"></div>
<div class="container-xxl flex-grow-1 container-p-y kp bk">
   @include('include.form-errors')

   {{-- ================= HEADER ================= --}}
   <div class="kp-hero">
      <div class="bk-hero-row">
         <div>
            <h1>Bookings</h1>
            <div class="kp-sub" id="bkSubtitle">All bookings you can see</div>
         </div>
         <div class="bk-hero-btns">
            @can('booking-create')
            <a href="{{ route('booking.create') }}" class="btn btn-kp">
               <i class="bx bx-plus"></i> Add<span class="d-none d-sm-inline"> booking</span>
            </a>
            @endcan
         </div>
      </div>
      <div class="bk-fy" id="fyChips" role="tablist" aria-label="Financial year">
         <button type="button" data-fy="">All years</button>
         @foreach(($financialYears ?? []) as $fy)
         <button type="button" data-fy="{{ $fy }}">FY {{ $fy }}-{{ substr($fy + 1, -2) }}</button>
         @endforeach
      </div>
      {{-- the chips above drive this hidden select --}}
      <select id="financialYearFilter" class="raw-select d-none" aria-hidden="true" tabindex="-1">
         <option value="">All years</option>
         @foreach(($financialYears ?? []) as $fy)
         <option value="{{ $fy }}">FY {{ $fy }}-{{ substr($fy + 1, -2) }}</option>
         @endforeach
      </select>
   </div>

   {{-- ================= TOTALS FOR THE CURRENT FILTERS ================= --}}
   <div class="kp-facts">
      <div class="kp-fact">
         <div class="l">Bookings</div>
         <div class="v loading" id="totBookings">–</div>
         <div class="s" id="totBookingsSub">&nbsp;</div>
      </div>
      <div class="kp-fact">
         <div class="l">Agreement value</div>
         <div class="v loading kp-money" id="totAgreement">–</div>
         <div class="s">Not counting cancelled</div>
      </div>
      <div class="kp-fact">
         <div class="l">Revenue</div>
         <div class="v loading kp-money" id="totRevenue">–</div>
         <div class="s">Final revenue</div>
      </div>
      <div class="kp-fact">
         <div class="l">Pending collection</div>
         <div class="v loading kp-money" id="totPending">–</div>
         <div class="s">Invoiced, not yet received</div>
      </div>
   </div>

   {{-- ================= FILTERS ================= --}}
   <button type="button" class="bk-filter-toggle" data-bs-toggle="collapse" data-bs-target="#bkFilters" aria-expanded="false" aria-controls="bkFilters">
      <span><i class="bx bx-filter-alt"></i> Filters<span class="n" id="bkFilterCount"></span></span>
      <i class="bx bx-chevron-down"></i>
   </button>
   <div class="kp-panel bk-filters collapse" id="bkFilters">
      <div class="kp-panel-h d-none d-md-flex">
         <h2><i class="bx bx-filter-alt"></i> Filters</h2>
         <span class="kp-note">Pick filters, then press Apply</span>
      </div>
      <div class="kp-panel-b">
         <div class="row g-2">
            <div class="col-6 col-md-4 col-xl-2">
               <label for="projectFilter">Project</label>
               <select id="projectFilter" class="selectpicker form-select" data-live-search="true"></select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="developerFilter">Developer</label>
               <select id="developerFilter" class="selectpicker form-select" data-live-search="true"></select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="fosFilter">FOS</label>
               <select id="fosFilter" class="selectpicker form-select" data-live-search="true"></select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="tlFilter">TL</label>
               <select id="tlFilter" class="selectpicker form-select" data-live-search="true"></select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="srtlFilter">Sr TL</label>
               <select id="srtlFilter" class="selectpicker form-select" data-live-search="true"></select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="chFilter">CH</label>
               <select id="chFilter" class="selectpicker form-select" data-live-search="true"></select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="bookingStatusFilter">Booking status</label>
               <select id="bookingStatusFilter" class="form-select">
                  <option value="">All</option>
                  <option value="approved">Approved</option>
                  <option value="pending">Pending</option>
                  <option value="cancelled">Cancelled</option>
               </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="paymentStatusFilter">Payment status</label>
               <select id="paymentStatusFilter" class="form-select">
                  <option value="">All</option>
                  <option value="pending">Pending</option>
                  <option value="partial">Partial</option>
                  <option value="completed">Completed</option>
               </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="leadSourceFilter">Lead source</label>
               <input type="text" id="leadSourceFilter" class="form-control" placeholder="e.g. 99acres">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="bookingFrom">Booked from</label>
               <input type="date" id="bookingFrom" class="form-control">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="bookingTo">Booked to</label>
               <input type="date" id="bookingTo" class="form-control">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="agreementMin">Agreement min</label>
               <input type="number" id="agreementMin" class="form-control" inputmode="numeric">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
               <label for="agreementMax">Agreement max</label>
               <input type="number" id="agreementMax" class="form-control" inputmode="numeric">
            </div>
         </div>
         <div class="bk-filter-actions">
            <button type="button" class="btn btn-primary" id="applyFilter"><i class="bx bx-check"></i> Apply</button>
            <button type="button" class="btn btn-outline-secondary" id="clearBookingFilters" title="Go back to page 1 with no filters"><i class="bx bx-reset"></i> Clear filters</button>
            <button type="button" class="btn btn-outline-success" id="exportBookings"><i class="bx bx-download"></i> Export Excel</button>
         </div>
      </div>
   </div>

   {{-- ================= LIST ================= --}}
   <div class="kp-panel bk-list">
      <div class="kp-panel-h">
         <h2><i class="bx bx-building-house"></i> Booking list</h2>
         <span class="kp-note">Tap a booking to open it</span>
      </div>
      <div id="bookingCards" aria-live="polite"></div>
      <div class="table-responsive">
        <table id="booking-datatable"
            class="table nowrap"
            width="100%">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Booking Date</th>
                    <th>Client Name</th>
                    <th>Client Contact</th>
                    <th>Lead Source</th>
                    <th>Project</th>
                    <th>Developer</th>

                    <th>Booking Amount</th>
                    <th>Agreement Value</th>

                    <th>Total Brokerage %</th>
                    <th>Revenue</th>
                    <th>Final Revenue</th>

                    <th>Team Hierarchy</th>
                    <th>Booking Status</th>

                    <!-- Invoice Summary -->
                    <th>Total Invoice %</th>
                    <th>Total Invoice Amount</th>
                    <th>Total GST</th>
                    <th>Grand Invoice</th>

                    <!-- Collection Summary -->
                    <th>Amount Received from Developer (Incl. GST)</th>
                    <th>Brokerage Received (After TDS)</th>
                    <th>Pending Collection</th>

                    <!-- Brokerage Summary -->
                    <th>Pending %</th>
                    <th>Pending Brokerage</th>

                    <th>Payment Status</th>
                    <th>Actions</th>
                </tr>
                </thead>
            <tbody></tbody>
         </table>
      </div>
   </div>
</div>
{{-- ================= PAYMENT MODAL ================= --}}
<div class="modal fade" id="addPaymentModal">
   <div class="modal-dialog modal-lg">
      <div class="modal-content">
         <form method="POST"
            action="{{ route('booking.brokerage.payment.store') }}"
            enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="booking_id" id="booking_id">
            <input type="hidden" name="agreement_value_raw" id="agreement_value_raw">
            <input type="hidden" name="brokerage_amount_raw" id="brokerage_amount_raw">
            <div class="modal-header">
               <h5 class="modal-title">Brokerage Payments</h5>
               <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
               {{-- SUMMARY --}}
               <div class="row mb-3">
                  <div class="col-md-4">
                     <label>Agreement Value</label>
                     <input type="text" id="agreement_value" class="form-control" readonly>
                  </div>
                  <div class="col-md-4">
                     <label>Total Brokerage %</label>
                     <input type="text" id="total_brokerage_percent" class="form-control" readonly>
                  </div>
                  <div class="col-md-4">
                     <label>Final revenue (brokerage + kicker − passback)</label>
                     <input type="text" id="total_brokerage_amount" class="form-control" readonly>
                  </div>
               </div>
               <hr>
               {{-- HISTORY --}}
               <h6>Invoice History</h6>
               <div class="table-responsive">
               <table class="table table-bordered table-sm">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Type</th>
                        <th>%</th>
                        <th>Invoice</th>
                        <th>GST</th>
                        <th>Grand</th>
                        <th>Amount Received from Developer (Incl. GST)</th>
                        <th>Brokerage Received (After TDS)</th>
                        <th>Pending</th>
                        <th>TDS</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="paymentHistory">
                </tbody>
            </table>
                </div>
               @can('payment-create')
               <hr>
               <h6>Add New Invoice</h6>
               <div class="row">
                  {{-- Invoice Details --}}
                  <div class="col-md-4 mb-3">
                     <label>Invoice Number</label>
                     <input type="text"
                        name="invoice_number"
                        class="form-control">
                  </div>
                  <div class="col-md-4 mb-3">
                     <label>Invoice Type</label>
                     <select name="invoice_type" class="form-control">
                        <option value="tax_invoice">Tax Invoice</option>
                        <option value="proforma">Proforma Invoice</option>
                        <option value="credit_note">Credit Note</option>
                     </select>
                  </div>
                  <div class="col-md-4 mb-3">
                     <label>Invoice Date</label>
                     <input type="date"
                        name="invoice_date" required
                        class="form-control">
                  </div>
                  {{-- Brokerage --}}
                  <div class="col-md-6 mb-3">
                     <label>Invoice %</label>
                     <input type="number"
                        name="invoice_percent"
                        id="invoice_percent"
                        class="form-control"
                        step="0.01">
                  </div>
                  <div class="col-md-6 mb-3">
                     <label>Invoice Amount (Before GST)</label>
                     <input type="number"
                        name="invoice_amount"
                        id="invoice_amount"
                        class="form-control"
                        step="0.01"
                        >
                  </div>
                  <div class="col-md-3 mb-3">
                     <label>CGST %</label>
                     <input type="number"
                        name="cgst_percent"
                        id="cgst_percent"
                        value="9"
                        readonly
                        class="form-control">
                  </div>
                  <div class="col-md-3 mb-3">
                     <label>CGST Amount</label>
                     <input type="number"
                        name="cgst_amount"
                        id="cgst_amount"
                        readonly
                        class="form-control">
                  </div>
                  <div class="col-md-3 mb-3">
                     <label>SGST %</label>
                     <input type="number"
                        name="sgst_percent"
                        id="sgst_percent"
                        value="9"
                        readonly
                        class="form-control">
                  </div>
                  <div class="col-md-3 mb-3">
                     <label>SGST Amount</label>
                     <input type="number"
                        name="sgst_amount"
                        id="sgst_amount"
                        readonly
                        class="form-control">
                  </div>
                  <div class="col-md-6 mb-3">
                     <label>Total GST Amount</label>
                     <input type="number"
                        name="total_gst_amount"
                        id="total_gst_amount"
                        readonly
                        class="form-control">
                  </div>
                  <div class="col-md-6 mb-3">
                     <label>Grand Invoice Value</label>
                     <input type="number"
                        name="grand_invoice_amount"
                        id="grand_invoice_amount"
                        step="0.01"
                        readonly
                        class="form-control">
                  </div>
                  <div class="col-12 mb-2">
                     <div class="d-flex flex-wrap align-items-center gap-2 p-2 rounded" style="background:#f6f8fb">
                        <span class="small text-muted flex-grow-1">Payment already received? Fill in what reached the bank (leave empty if not paid yet).</span>
                        <button type="button" class="btn btn-sm btn-outline-success" id="fillFullPayment"><i class="bx bx-check-double"></i> Fill full payment</button>
                     </div>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label>Amount Received from Developer (Incl. GST)</label>
                    <input type="number"
                        name="actual_receipt_amount"
                        id="actual_receipt_amount"
                        class="form-control" step="0.01" min="0"
                        >
                </div>
                  <div class="col-md-6 mb-3">
                     <label>Developer Billing Entity</label>
                     <select name="developer_billing_entity_id" id="add_billing_entity"
                        class="form-control">
                        <option value="">Select Billing Entity</option>
                        @foreach($developerBillingEntities as $entity)
                        <option value="{{ $entity->id }}">
                           {{ $entity->entity_name }}
                        </option>
                        @endforeach
                     </select>
                  </div>
                  {{-- Bank --}}
                  <div class="col-md-6 mb-3">
                     <label>Company Bank Account</label>
                     <select name="company_bank_account_id"
                        class="form-control">
                        <option value="">Select Bank</option>
                        @foreach($companyBanks as $bank)
                        <option value="{{ $bank->id }}">
                           {{ $bank->account_name }}
                           - {{ $bank->bank_name }}
                        </option>
                        @endforeach
                     </select>
                  </div>
                  <div class="col-md-6 mb-3">
                     <label>Invoice File</label>
                     <input type="file"
                        name="invoice_file"
                        accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx"
                        class="form-control">
                  </div>
                  {{-- Payment --}}
                  <div class="col-md-6 mb-3">
                     <label>Brokerage Received (After TDS)</label>
                     <input type="number"
                        name="bank_received_amount"
                        class="form-control"
                        step="0.01">
                  </div>
                  <div class="col-md-6 mb-3">
                     <label>TDS Amount</label>
                     <input type="number"
                        name="tds_amount"
                        class="form-control"
                        step="0.01">
                  </div>
                  <div class="col-md-6 mb-3">
                     <label>Bank Received Date</label>
                     <input type="date"
                        name="bank_received_date"
                        class="form-control">
                  </div>
                  <div class="col-md-6 mb-3 credit-note-fields d-none">
                        <label>Credit Note Number</label>
                        <input type="text"
                            name="credit_note_number"
                            class="form-control">
                    </div>

                    <div class="col-md-6 mb-3 credit-note-fields d-none">
                        <label>Credit Note Date</label>
                        <input type="date"
                            name="credit_note_date"
                            class="form-control">
                    </div>

                    <div class="col-md-12 mb-3 credit-note-fields d-none">
                        <label>Credit Note Reason</label>
                        <textarea name="credit_note_reason"
                                class="form-control"></textarea>
                    </div>
                  <div class="col-md-12 mb-3">
                     <label>Remarks</label>
                     <textarea name="remarks"
                        class="form-control"></textarea>
                  </div>
               </div>
               @endcan
            </div>
            <div class="modal-footer">
               @can('payment-create')
               <button type="submit" class="btn btn-success" id="savePaymentBtn">
               Save Payment
               </button>
               @else
               <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
               @endcan
            </div>
         </form>
      </div>
   </div>
</div>
{{-- ================= EDIT PAYMENT MODAL ================= --}}
<div class="modal fade" id="receivePaymentModal">
   <div class="modal-dialog modal-lg">
      <div class="modal-content">
         <form method="POST"
            id="receiveForm"
            enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <div class="modal-header">
               <h5 class="modal-title">Edit Invoice / Payment</h5>
               <button type="button"
                  class="btn-close"
                  data-bs-dismiss="modal">
               </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                    <label>Invoice Number</label>
                    <input type="text"
                        name="invoice_number"
                        id="edit_invoice_number"
                        class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Invoice Type</label>
                    <select name="invoice_type"
                        id="edit_invoice_type"
                        class="form-select">
                        <option value="tax_invoice">Tax Invoice</option>
                        <option value="proforma">Proforma Invoice</option>
                        <option value="credit_note">Credit Note</option>
                    </select>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Developer Billing Entity</label>
                    <select
                        name="developer_billing_entity_id"
                        id="edit_developer_billing_entity_id"
                        class="form-select">
                        <option value="">Select Entity</option>
                        @foreach($developerBillingEntities as $entity)
                        <option value="{{ $entity->id }}">
                            {{ $entity->entity_name }}
                        </option>
                        @endforeach
                    </select>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Company Bank Account</label>
                    <select name="company_bank_account_id"
                        id="edit_company_bank_account_id"
                        class="form-select">
                        <option value="">Select Bank</option>
                        @foreach($companyBanks as $bank)
                        <option value="{{ $bank->id }}">
                            {{ $bank->account_name }}
                            -
                            {{ $bank->bank_name }}
                        </option>
                        @endforeach
                    </select>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Invoice %</label>
                    <input type="number"
                        step="0.01"
                        name="invoice_percent"
                        id="edit_invoice_percent"
                        class="form-control">
                    <input type="hidden" id="edit_booking_agreement_value">
                    <input type="hidden" id="edit_total_brokerage_percent">
                    <input type="hidden" id="edit_current_invoice_percent">
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Invoice Amount</label>
                    <input type="number"
                        step="0.01"
                        name="invoice_amount"
                        id="edit_invoice_amount"
                        class="form-control"
                        step="0.01"
                        readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>CGST %</label>
                    <input type="number"
                        step="0.01"
                        name="cgst_percent"
                        id="edit_cgst_percent"
                        class="form-control"
                        readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>CGST Amount</label>
                    <input type="number"
                        step="0.01"
                        name="cgst_amount"
                        id="edit_cgst_amount"
                        class="form-control"
                        readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>SGST %</label>
                    <input type="number"
                        step="0.01"
                        name="sgst_percent"
                        id="edit_sgst_percent"
                        class="form-control"
                        readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>SGST Amount</label>
                    <input type="number"
                        step="0.01"
                        name="sgst_amount"
                        id="edit_sgst_amount"
                        class="form-control"
                        readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Total GST Amount</label>
                    <input type="number"
                        step="0.01"
                        name="total_gst_amount"
                        id="edit_total_gst_amount"
                        class="form-control"
                        readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Grand Invoice Value</label>
                        <input type="number"
                            id="edit_grand_invoice_amount"
                            readonly
                            class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Amount Received from Developer (Incl. GST)</label>
                        <input type="number"
                            name="actual_receipt_amount"
                            id="edit_actual_receipt_amount"
                            class="form-control" step="0.01"
                            >
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Invoice Date</label>
                    <input type="date"
                        name="invoice_date"
                        id="edit_invoice_date"
                        class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Invoice File</label>
                    <input type="file"
                        name="invoice_file"
                        class="form-control">
                        <div id="existingInvoiceFile"></div>
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Brokerage Received (After TDS)</label>
                    <input type="number"
                        step="0.01"
                        name="bank_received_amount"
                        id="edit_received_amount"
                        class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>TDS Amount</label>
                    <input type="number"
                        step="0.01"
                        name="tds_amount"
                        id="edit_tds_amount"
                        class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                    <label>Bank Received Date</label>
                    <input type="date"
                        name="bank_received_date"
                        id="edit_received_date"
                        class="form-control">
                    </div>
                    <div class="col-md-6 mb-3 credit-note-fields d-none">
                    <label>Credit Note Date</label>
                    <input type="date"
                        name="credit_note_date"
                        id="edit_credit_note_date"
                        class="form-control">
                    </div>
                    <div class="col-md-6 mb-3 credit-note-fields d-none">
                        <label>Credit Note Number</label>
                        <input type="text"
                            name="credit_note_number"
                            id="edit_credit_note_number"
                            class="form-control">
                    </div>
                    <div class="col-md-12 mb-3 credit-note-fields d-none">
                    <label>Credit Note Reason</label>
                    <textarea name="credit_note_reason"
                        id="edit_credit_note_reason"
                        class="form-control"></textarea>
                    </div>
                    <div class="col-md-12 mb-3">
                    <label>Remarks</label>
                    <textarea name="remarks"
                        id="edit_remarks"
                        class="form-control"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
               <button type="button" class="btn btn-sm btn-outline-success me-auto" id="fillFullPaymentEdit"><i class="bx bx-check-double"></i> Fill full payment</button>
               <button type="submit"
                  class="btn btn-success">
               Update Payment
               </button>
            </div>
         </form>
      </div>
   </div>
</div>
@endsection
@section('script')
<script>
 let totalInvoiceUsed = 0;

    /* ================= REMEMBER PAGE AND FILTERS =================
       The list keeps its page, sort, search box and filters for this
       browser tab, so after viewing or editing a booking you come back
       to the same place. "Clear filters" starts fresh. */

    var RS_BOOKING_FILTERS_KEY = 'rsBookingListFilters';
    var rsBookingFilterIds = [
        'projectFilter', 'developerFilter',
        'fosFilter', 'tlFilter', 'srtlFilter', 'chFilter',
        'bookingStatusFilter', 'paymentStatusFilter', 'leadSourceFilter',
        'financialYearFilter',
        'bookingFrom', 'bookingTo', 'agreementMin', 'agreementMax'
    ];
    // These dropdowns get their options later (by ajax), so their saved
    // value waits here until the options arrive.
    var rsBookingAsyncFilters = [
        'projectFilter', 'developerFilter',
        'fosFilter', 'tlFilter', 'srtlFilter', 'chFilter'
    ];
    var rsPendingFilters = {};

    // Links from the KeyBookings dashboard carry their filters in the address
    // (?fy=2026&status=pending ...). They replace the saved filters once.
    var rsDeepLink = false;
    (function () {
        var saved = {};
        try {
            saved = JSON.parse(localStorage.getItem(RS_BOOKING_FILTERS_KEY) || '{}') || {};
        } catch (e) {
            saved = {};
        }
        var urlKeys = {
            fy: 'financialYearFilter', status: 'bookingStatusFilter', payment: 'paymentStatusFilter',
            project: 'projectFilter', developer: 'developerFilter', fos: 'fosFilter', tl: 'tlFilter',
            srtl: 'srtlFilter', ch: 'chFilter', source: 'leadSourceFilter', from: 'bookingFrom', to: 'bookingTo'
        };
        try {
            var params = new URLSearchParams(window.location.search);
            var fromUrl = {};
            Object.keys(urlKeys).forEach(function (k) {
                if (params.has(k)) {
                    rsDeepLink = true;
                    var v = params.get(k);
                    fromUrl[urlKeys[k]] = (k === 'fy' && v === 'all') ? '' : v;
                }
            });
            if (rsDeepLink) {
                saved = fromUrl;
                if (!Object.prototype.hasOwnProperty.call(saved, 'financialYearFilter')) {
                    saved.financialYearFilter = '';
                }
                localStorage.setItem(RS_BOOKING_FILTERS_KEY, JSON.stringify(saved));
                window.history.replaceState(null, '', window.location.pathname);
            }
        } catch (e) {}
        rsBookingFilterIds.forEach(function (id) {
            var v = saved[id];
            if (v === undefined || v === null || v === '') {
                return;
            }
            if (rsBookingAsyncFilters.indexOf(id) !== -1) {
                rsPendingFilters[id] = String(v);
            } else {
                $('#' + id).val(v);
            }
        });
        // First visit in this browser tab: open on the current financial
        // year. Picking "All years" is remembered like any other filter.
        if (!Object.prototype.hasOwnProperty.call(saved, 'financialYearFilter')) {
            $('#financialYearFilter').val("{{ $defaultFy ?? '' }}");
        }
    })();

    function rsFilterVal(id) {
        if (Object.prototype.hasOwnProperty.call(rsPendingFilters, id)) {
            return rsPendingFilters[id];
        }
        return $('#' + id).val() || '';
    }

    function rsSaveBookingFilters() {
        var values = {};
        rsBookingFilterIds.forEach(function (id) {
            values[id] = rsFilterVal(id);
        });
        try {
            localStorage.setItem(RS_BOOKING_FILTERS_KEY, JSON.stringify(values));
        } catch (e) {}
    }

    /* ---------- small display helpers ---------- */

    var RS_BOOKING_BASE = "{{ url('booking') }}";

    function rsBookingUrl(id) {
        return RS_BOOKING_BASE + '/' + encodeURIComponent(id);
    }

    function rsEsc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function rsDate(v) {
        if (!v) return '–';
        var m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (!m) return rsEsc(v);
        var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return m[3] + ' ' + months[parseInt(m[2], 10) - 1] + ' ' + m[1];
    }

    // Indian short money: ₹4.25 Cr, ₹18.6 L, ₹45,000
    function rsMoney(n) {
        n = Number(n) || 0;
        var a = Math.abs(n), s = n < 0 ? '-' : '';
        if (a >= 1e7) return s + '₹' + (a / 1e7).toFixed(a >= 1e9 ? 0 : 2) + ' Cr';
        if (a >= 1e5) return s + '₹' + (a / 1e5).toFixed(1) + ' L';
        return s + '₹' + Math.round(a).toLocaleString('en-IN');
    }

    // Numbers in the list come formatted ("3,270,000"); turn them back for short money
    function rsNum(v) {
        return Number(String(v === null || v === undefined ? '' : v).replace(/[^0-9.\-]/g, '')) || 0;
    }

    function rsShowBookingTotals(t) {
        if (!t) return;
        $('#totBookings').text(Number(t.bookings || 0).toLocaleString('en-IN')).removeClass('loading');
        $('#totBookingsSub').text((Number(t.approved || 0)).toLocaleString('en-IN') + ' approved · ' + (Number(t.cancelled || 0)).toLocaleString('en-IN') + ' cancelled');
        $('#totAgreement').text(rsMoney(t.agreement)).removeClass('loading');
        $('#totRevenue').text(rsMoney(t.revenue)).removeClass('loading');
        $('#totPending').text(rsMoney(t.pending_collection)).removeClass('loading');
    }

    function rsSyncFyChips() {
        var fy = String(rsFilterVal('financialYearFilter') || '');
        var label = 'All bookings you can see';
        $('#fyChips button').each(function () {
            var on = String($(this).data('fy')) === fy;
            $(this).toggleClass('on', on).attr('aria-pressed', on ? 'true' : 'false');
            if (on && fy) label = 'Booked in ' + $(this).text() + ' (April to March)';
        });
        $('#bkSubtitle').text(label);
        var $on = $('#fyChips button.on');
        if ($on.length && $on[0].scrollIntoView) {
            var box = $('#fyChips')[0];
            box.scrollLeft = Math.max(0, $on[0].offsetLeft - 16);
        }
    }

    // How many filters are on (shown on the phone Filters button)
    function rsCountFilters() {
        var n = 0;
        rsBookingFilterIds.forEach(function (id) {
            if (id !== 'financialYearFilter' && rsFilterVal(id) !== '') n++;
        });
        $('#bkFilterCount').text(n ? n : '');
    }

    function rsBadge(status) {
        var map = { approved: 'success', pending: 'warning', cancelled: 'danger' };
        return map[status] || 'secondary';
    }

    // Phone view: one card per booking, same data as the table
    function rsDrawBookingCards(table) {
        var rows = table.rows({ page: 'current' }).data().toArray();
        if (!rows.length) {
            $('#bookingCards').html('<div class="bk-empty">No bookings match these filters</div>');
            return;
        }
        var html = rows.map(function (r) {
            var team = $('<div>').html(r.team_hierarchy || '').text().trim();
            return '<div class="bk-card">' +
                '<div class="bk-card-top"><div style="min-width:0">' +
                    '<a class="t" href="' + rsBookingUrl(r.id) + '">' + rsEsc(r.client_name) + '</a>' +
                    '<div class="m">' + rsEsc(r.project_name) + ' · ' + rsEsc(r.developer_name) + '</div>' +
                    '<div class="m">' + rsDate(r.booking_date) + (r.lead_source ? ' · ' + rsEsc(r.lead_source) : '') + '</div>' +
                '</div><span class="id">#' + rsEsc(r.id) + '</span></div>' +
                '<div class="bk-card-nums">' +
                    '<div><div class="l">Agreement</div><div class="v">' + rsMoney(rsNum(r.agreement_value)) + '</div></div>' +
                    '<div><div class="l">Brokerage</div><div class="v">' + rsEsc($('<div>').html(r.total_brokerage_percent || '').text().replace(/\s+/g, '')) + '</div></div>' +
                    '<div><div class="l">Revenue</div><div class="v">' + rsMoney(rsNum(r.final_revenue)) + '</div></div>' +
                    '<div><div class="l">Pending</div><div class="v">' + rsMoney(rsNum(r.pending_collection_amount)) + '</div></div>' +
                '</div>' +
                '<div class="bk-card-foot">' +
                    String(r.booking_confirm || '').replace('<select ', '<select class="bk-status" aria-label="Booking status" ') +
                    '<span class="grow">' + (r.payment_status || '') + '</span>' +
                    (r.action || '') +
                '</div>' +
                (team ? '<div class="bk-card-team">Team: <b>' + rsEsc(team) + '</b></div>' : '') +
            '</div>';
        }).join('');
        $('#bookingCards').html(html);
    }

    // Called after a filter dropdown has its options: put the saved value back.
    function rsRestoreFilterSelect(selector) {
        var id = selector.replace('#', '');
        if (!Object.prototype.hasOwnProperty.call(rsPendingFilters, id)) {
            return;
        }
        var $el = $(selector);
        var v = rsPendingFilters[id];
        delete rsPendingFilters[id];
        var found = $el.find('option').filter(function () {
            return String(this.value) === v;
        }).length > 0;
        if (found) {
            $el.val(v);
        }
        if ($el.hasClass('selectpicker')) {
            $el.selectpicker('refresh');
        }
        rsCountFilters();
        if (!found && $.fn.DataTable.isDataTable('#booking-datatable')) {
            // Saved choice no longer exists: show the list without it,
            // staying on the same page.
            $('#booking-datatable').DataTable().ajax.reload(null, false);
        }
    }

    $(document).on('click', '#clearBookingFilters', function () {
        try {
            localStorage.removeItem(RS_BOOKING_FILTERS_KEY);
        } catch (e) {}
        if ($.fn.DataTable.isDataTable('#booking-datatable')) {
            $('#booking-datatable').DataTable().state.clear();
        }
        window.location = "{{ route('booking.index') }}";
    });

    $(document).ready(function () {

        loadUsersByRole('fos', '#fosFilter');
        loadUsersByRole('tl', '#tlFilter');
        loadUsersByRole('srtl', '#srtlFilter');
        loadUsersByRole('ch', '#chFilter');

        $('.selectpicker').selectpicker();

        /* ================= DATATABLE ================= */

        if ($.fn.DataTable.isDataTable('#booking-datatable')) {
            $('#booking-datatable').DataTable().destroy();
        }

        let table = $('#booking-datatable').DataTable({

            processing: true,
            serverSide: true,
            scrollX: true,
            responsive: false,
            order: [[0, 'desc']],

            // Remember page, sort, rows per page and search across tabs
            // (a booking opened in a new tab comes back to the same page)
            stateSave: true,
            stateDuration: 0,
            // Opened from a dashboard link: start on page 1 with no search
            stateLoadParams: function (settings, data) {
                if (rsDeepLink) {
                    data.start = 0;
                    if (data.search) data.search.search = '';
                }
            },

            // Wait until typing pauses before searching (one request, not one per key)
            searchDelay: 500,

            ajax: {
                url: "{{ route('booking.index') }}",

                data: function (d) {

                    d.project_id = rsFilterVal('projectFilter');
                    d.developer_id = rsFilterVal('developerFilter');

                    d.fos_id = rsFilterVal('fosFilter');
                    d.tl_id = rsFilterVal('tlFilter');
                    d.srtl_id = rsFilterVal('srtlFilter');
                    d.ch_id = rsFilterVal('chFilter');

                    d.booking_status = rsFilterVal('bookingStatusFilter');
                    d.payment_status = rsFilterVal('paymentStatusFilter');

                    d.lead_source = rsFilterVal('leadSourceFilter');

                    d.financial_year = rsFilterVal('financialYearFilter');

                    d.booking_from = rsFilterVal('bookingFrom');
                    d.booking_to = rsFilterVal('bookingTo');

                    d.agreement_min = rsFilterVal('agreementMin');
                    d.agreement_max = rsFilterVal('agreementMax');

                    rsSaveBookingFilters();
                }
            },

            language: {
                search: '',
                searchPlaceholder: 'Search client, phone, project, booking no.',
                processing: 'Loading bookings…',
                info: 'Showing _START_–_END_ of _TOTAL_ bookings',
                infoEmpty: 'No bookings',
                infoFiltered: '',
                zeroRecords: 'No bookings match these filters',
                lengthMenu: 'Show _MENU_'
            },

            columns: [

                { data: 'id', className: 'bk-id', render: function (v, type) {
                    return type === 'display' ? '<a href="' + rsBookingUrl(v) + '">#' + v + '</a>' : v;
                } },
                { data: 'booking_date', render: function (v, type) {
                    return type === 'display' ? rsDate(v) : v;
                } },
                { data: 'client_name', className: 'bk-client', render: function (v, type) {
                    return type === 'display' ? '<div class="c">' + rsEsc(v) + '</div>' : v;
                } },
                { data: 'client_contact', render: function (v, type) {
                    return type === 'display' && v ? '<a href="tel:' + rsEsc(v) + '">' + rsEsc(v) + '</a>' : rsEsc(v || '');
                } },
                { data: 'lead_source', render: function (v) { return rsEsc(v || '–'); } },

                { data: 'project_name', render: function (v) { return rsEsc(v); } },
                { data: 'developer_name', render: function (v) { return rsEsc(v); } },

                { data: 'booking_amount', className: 'bk-num' },
                { data: 'agreement_value', className: 'bk-num' },

                { data: 'total_brokerage_percent', className: 'bk-num' },
                { data: 'current_effective_amount', className: 'bk-num' },
                { data: 'final_revenue', className: 'bk-num' },

                {
                    data: 'team_hierarchy',
                    orderable: false,
                    searchable: false
                },

                {
                    data: 'booking_confirm',
                    orderable: false,
                    searchable: false
                },

                { data: 'total_invoice_percent', className: 'bk-num' },
                { data: 'total_invoice_amount', className: 'bk-num' },
                { data: 'total_gst_amount', className: 'bk-num' },
                { data: 'total_grand_invoice_amount', className: 'bk-num' },

                { data: 'total_actual_receipt_amount', className: 'bk-num' },
                { data: 'total_received_amount', className: 'bk-num' },
                { data: 'pending_collection_amount', className: 'bk-num' },

                { data: 'pending_brokerage_percent', className: 'bk-num' },
                { data: 'pending_brokerage_amount', className: 'bk-num' },

                { data: 'payment_status' },

                {
                    data: 'action',
                    orderable: false,
                    searchable: false
                }
            ]
        });

        // Put the phone cards under the search box, above page numbers
        $('#bookingCards').insertBefore(
            $('#booking-datatable_wrapper .dataTables_scroll').closest('.row')
        );

        // Phone cards and the totals tiles are drawn from the same data
        table.on('draw', function () {
            rsDrawBookingCards(table);
        });
        table.on('xhr', function (e, settings, json) {
            rsShowBookingTotals(json && json.totals);
        });

        // If the remembered page is now past the end (fewer bookings),
        // jump to the last page that has bookings.
        table.on('draw', function () {
            var info = table.page.info();
            if (info.recordsDisplay > 0 && info.start >= info.recordsDisplay) {
                table.page('last').draw('page');
            }
        });

        /* ================= APPLY FILTER ================= */

        $('#applyFilter').click(function () {
            table.ajax.reload();
            rsSyncFyChips();
            rsCountFilters();
            if (window.matchMedia('(max-width: 767.98px)').matches) {
                $('#bkFilters').collapse('hide');
            }
        });

        /* ================= FINANCIAL YEAR CHIPS ================= */

        $('#fyChips').on('click', 'button', function () {
            $('#financialYearFilter').val(String($(this).data('fy')));
            rsSyncFyChips();
            rsCountFilters();
            table.ajax.reload();
        });
        rsSyncFyChips();
        rsCountFilters();

    });
   
  /* ================= DELETE BOOKING ================= */

    $(document).on('click', '.rs-delete-booking', function () {
        var $a = $(this);
        var msg = 'Delete booking #' + $a.data('id') + ' (' + $a.data('client') + ')?';
        if (String($a.data('invoiced')) === '1') {
            msg += '\n\nThis booking has invoices. Its collections will no longer count in reports or incentives.';
        }
        if (!window.confirm(msg)) {
            return;
        }
        var $f = $('<form method="POST"></form>').attr('action', $a.data('url'));
        $f.append($('<input type="hidden" name="_token">').val('{{ csrf_token() }}'));
        $f.append('<input type="hidden" name="_method" value="DELETE">');
        $('body').append($f);
        $f.trigger('submit');
    });

  /* ================= OPEN PAYMENT MODAL ================= */

    $(document).on('click', '.add-payment', function () {

        /* ================= RESET FORM ================= */

        $('#invoice_percent').val('');
        $('#invoice_amount').val('');

        $('#cgst_amount').val('');
        $('#sgst_amount').val('');
        $('#total_gst_amount').val('');
        $('#grand_invoice_amount').val('');

        $('#addPaymentModal input[name="invoice_date"]').val('');
        $('#addPaymentModal input[name="invoice_number"]').val('');
        $('#addPaymentModal input[name="invoice_file"]').val('');
        $('#actual_receipt_amount').val('');
        $('#addPaymentModal input[name="credit_note_number"], #addPaymentModal input[name="credit_note_date"]').val('');
        $('#addPaymentModal textarea[name="credit_note_reason"]').val('');
        $('#addPaymentModal .credit-note-fields').addClass('d-none');
        $('#cgst_percent, #sgst_percent').val(9);
        $('#addPaymentModal input[name="bank_received_amount"]').val('');
        $('#addPaymentModal input[name="bank_received_date"]').val('');
        $('#addPaymentModal input[name="tds_amount"]').val('');

        $('#addPaymentModal textarea[name="remarks"]').val('');

        $('#addPaymentModal select[name="invoice_type"]')
            .val('tax_invoice');

        $('#addPaymentModal select[name="developer_billing_entity_id"]')
            .val('');

        $('#addPaymentModal select[name="company_bank_account_id"]')
            .val('');

        totalInvoiceUsed = 0;

        let booking_id = $(this).data('id');
        rsCurrentDeveloper = String($(this).data('developer') || '');
        rsLoadBillingEntities(rsCurrentDeveloper, '#add_billing_entity', '');
        let agreement = $(this).data('agreement');
        let percent = $(this).data('percent');
        let brokerage = $(this).data('brokerage');
        let status = $(this).data('status');

        $('#booking_id').val(booking_id);

        $('#agreement_value').val(
            '₹ ' + Number(agreement).toLocaleString()
        );

        $('#total_brokerage_percent').val(
            percent + '%'
        );

        $('#total_brokerage_amount').val(
            '₹ ' + Number(brokerage).toLocaleString()
        );

        $('#agreement_value_raw').val(agreement);
        $('#brokerage_amount_raw').val(brokerage);

        /* ================= HISTORY AJAX ================= */

        $('#paymentHistory').html(
            '<tr><td colspan="13" class="text-center">Loading...</td></tr>'
        );

        $.get(
            "{{ url('booking/payment-history') }}/" + booking_id,
            function (data) {

                let html = '';

                if (data.length > 0) {

                    let totalPercent = 0;
                    let totalInvoice = 0;
                    let totalGST = 0;
                    let totalGrand = 0;
                    let totalActualReceipt = 0;
                    let totalBankReceipt = 0;
                    let totalPending = 0;
                    let totalTds = 0;

                    data.forEach(function (p) {

                        // A credit note takes back part of what was invoiced: it counts as minus
                        let isCredit = p.invoice_type === 'credit_note';
                        let sign = isCredit ? -1 : 1;

                        totalPercent += sign * parseFloat(p.invoice_percent || 0);

                        let invoice = sign * Number(p.invoice_amount || 0);
                        let gst = sign * Number(p.total_gst_amount || 0);
                        let grand = invoice + gst;

                        let actualReceipt = Number(p.actual_receipt_amount || 0);
                        let bankReceipt = Number(p.bank_received_amount || 0);
                        let tds = Number(p.tds_amount || 0);

                        // Pending after considering TDS deducted by client
                        let pending = isCredit ? 0 : grand - (actualReceipt + tds);

                        if (pending < 0) {
                            pending = 0;
                        }

                        totalInvoice += invoice;
                        totalGST += gst;
                        totalGrand += grand;
                        totalActualReceipt += actualReceipt;
                        totalBankReceipt += bankReceipt;
                        totalPending += pending;
                        totalTds += tds;

                        totalInvoiceUsed += sign * parseFloat(
                            p.invoice_percent || 0
                        );

                        let badge = '';

                        switch (isCredit ? 'credit_note' : p.status) {

                            case 'credit_note':
                                badge = '<span class="badge bg-secondary">Credit note</span>';
                                break;

                            case 'received':
                                badge = '<span class="badge bg-success">Received</span>';
                                break;

                            case 'partial':
                                badge = '<span class="badge bg-info">Partial</span>';
                                break;

                            default:
                                badge = '<span class="badge bg-warning">Invoice Raised</span>';
                        }

                        let fileBtn = '';

                        if (p.invoice_file) {

                            fileBtn = `
                                <a href="{{ asset('storage') }}/${encodeURI(p.invoice_file)}"
                                    target="_blank"
                                    class="btn btn-sm btn-info">
                                    View File
                                </a>
                            `;
                        }

                        let actionBtn = `
                            <button type="button"
                                class="btn btn-sm btn-primary update-payment"

                                data-id="${p.id}"
                                data-agreement="${agreement}"
                                data-total_brokerage_percent="${percent}"
                                data-old_invoice_percent="${p.invoice_percent || 0}"

                                data-invoice_number="${rsEsc(p.invoice_number || '')}"
                                data-invoice_type="${rsEsc(p.invoice_type || 'tax_invoice')}"

                                data-developer_billing_entity_id="${p.developer_billing_entity_id || ''}"
                                data-company_bank_account_id="${p.company_bank_account_id || ''}"

                                data-invoice_percent="${p.invoice_percent || ''}"
                                data-booking_agreement="${agreement}"
                                data-invoice_amount="${p.invoice_amount || ''}"

                                data-cgst_percent="${p.cgst_percent || 9}"
                                data-cgst_amount="${p.cgst_amount || ''}"

                                data-sgst_percent="${p.sgst_percent || 9}"
                                data-sgst_amount="${p.sgst_amount || ''}"

                                data-total_gst_amount="${p.total_gst_amount || ''}"

                                data-invoice_date="${p.invoice_date || ''}"

                                data-bank_received_amount="${p.bank_received_amount || ''}"
                                data-actual_receipt_amount="${p.actual_receipt_amount || ''}"
                                data-bank_received_date="${p.bank_received_date || ''}"

                                data-tds_amount="${p.tds_amount || ''}"

                                data-credit_note_date="${rsEsc(p.credit_note_date || '')}"
                                data-credit_note_reason="${rsEsc(p.credit_note_reason || '')}"
                                data-credit_note_number="${rsEsc(p.credit_note_number || '')}"
                                data-status="${rsEsc(p.status || '')}"
                                data-remarks="${rsEsc(p.remarks || '')}"
                                data-invoice_file="${rsEsc(p.invoice_file || '')}">
                                Edit
                            </button>
                        `;

                        html += `
                            <tr>

                                <td>${rsEsc(p.invoice_number || '-')}</td>

                                <td>${rsEsc(({tax_invoice: 'Tax invoice', proforma: 'Proforma', credit_note: 'Credit note'})[p.invoice_type] || p.invoice_type || '-')}</td>

                                <td>
                                    ${
                                        parseFloat(p.invoice_percent || 0) > 0
                                        ? p.invoice_percent + '%'
                                        : 'Additional'
                                    }
                                </td>

                                <td>
                                    ₹ ${invoice.toLocaleString()}
                                </td>

                                <td>
                                    ₹ ${gst.toLocaleString()}
                                </td>

                                <td>
                                    <strong>₹ ${grand.toLocaleString()}</strong>
                                </td>

                                <td>
                                    ₹ ${actualReceipt.toLocaleString()}
                                </td>

                                <td>
                                    ₹ ${bankReceipt.toLocaleString()}
                                </td>

                                <td>
                                    <span class="${
                                        pending > 0
                                            ? 'text-danger fw-bold'
                                            : 'text-success fw-bold'
                                    }">
                                        ₹ ${pending.toLocaleString()}
                                    </span>
                                </td>

                                <td>
                                    ₹ ${tds.toLocaleString()}
                                </td>

                                <td>
                                    ${badge}
                                </td>

                                <td>
                                    ${rsDate(p.invoice_date)}
                                    <br>
                                    ${fileBtn}
                                </td>

                                <td>
                                    ${RS_CAN_EDIT_PAYMENT ? actionBtn : ''}
                                </td>

                            </tr>
                        `;
                    });

                    html += `
                        <tr class="table-dark fw-bold">

                            <td colspan="2" class="text-center">
                                Total
                            </td>

                            <td>${totalPercent.toFixed(2)}%</td>

                            <td>₹ ${totalInvoice.toLocaleString()}</td>

                            <td>₹ ${totalGST.toLocaleString()}</td>

                            <td>₹ ${totalGrand.toLocaleString()}</td>

                            <td>₹ ${totalActualReceipt.toLocaleString()}</td>

                            <td>₹ ${totalBankReceipt.toLocaleString()}</td>

                            <td>
                                <span class="text-warning">
                                    ₹ ${totalPending.toLocaleString()}
                                </span>
                            </td>

                            <td>₹ ${totalTds.toLocaleString()}</td>

                            <td colspan="3"></td>

                        </tr>
                    `;

                } else {

                    html =
                        '<tr><td colspan="13" class="text-center">No history found</td></tr>';
                }

                $('#paymentHistory').html(html);
            }
        ).fail(function () {

            $('#paymentHistory').html(
                '<tr><td colspan="13" class="text-center text-danger">Failed to load payment history.</td></tr>'
            );

        });
        /* ================= DISABLE IF COMPLETED ================= */

        // if (status === 'completed') {

        //     $('#addPaymentModal')
        //         .find('input, textarea, select')
        //         .prop('disabled', true);

        //     $('#savePaymentBtn').hide();

        // } else {

        //     $('#addPaymentModal')
        //         .find('input, textarea, select')
        //         .prop('disabled', false);

        //     $('#savePaymentBtn').show();
        // }
        $('#addPaymentModal')
        .find('input, textarea, select')
        .prop('disabled', false);

        $('#savePaymentBtn').show();
        $('#addPaymentModal').modal('show');

    });
   
   
  /* ================= UPDATE PAYMENT ================= */

    $(document).on('click', '.update-payment', function () {

        let id = $(this).data('id');

        $('#receiveForm').attr(
            'action',
            "{{ url('booking/payment-update') }}/" + id
        );

        $('#edit_invoice_number').val(
            $(this).data('invoice_number')
        );

        $('#edit_invoice_type').val(
            $(this).data('invoice_type')
        );

        let entityId = String(
            $(this).data('developer_billing_entity_id') || ''
        );

        let bankId = String(
            $(this).data('company_bank_account_id') || ''
        );

        rsLoadBillingEntities(rsCurrentDeveloper, '#edit_developer_billing_entity_id', entityId);

        $('#edit_company_bank_account_id')
            .val(bankId)
            .trigger('change');

        $('#edit_invoice_percent').val(
            $(this).data('invoice_percent')
        );

        $('#edit_booking_agreement_value').val(
            $(this).data('booking_agreement')
        );

        $('#edit_total_brokerage_percent').val(
            $(this).data('total_brokerage_percent')
        );

        $('#edit_current_invoice_percent').val(
            $(this).data('invoice_percent')
        );

        $('#edit_invoice_amount').val(
            $(this).data('invoice_amount')
        );

        $('#edit_cgst_percent').val(
            $(this).data('cgst_percent')
        );

        $('#edit_cgst_amount').val(
            $(this).data('cgst_amount')
        );

        $('#edit_sgst_percent').val(
            $(this).data('sgst_percent')
        );

        $('#edit_sgst_amount').val(
            $(this).data('sgst_amount')
        );

        $('#edit_total_gst_amount').val(
            $(this).data('total_gst_amount')
        );

        let invoiceAmount =
            parseFloat($(this).data('invoice_amount')) || 0;
        let cgstAmount =
            parseFloat($(this).data('cgst_amount')) || 0;

        let sgstAmount =
            parseFloat($(this).data('sgst_amount')) || 0;
        let gstAmount =
            parseFloat($(this).data('total_gst_amount')) || 0;
        if(cgstAmount == 0 && sgstAmount == 0 && invoiceAmount > 0 && $(this).data('invoice_type') !== 'proforma'){

            cgstAmount = invoiceAmount * 0.09;
            sgstAmount = invoiceAmount * 0.09;

            $('#edit_cgst_percent').val(9);
            $('#edit_sgst_percent').val(9);

            $('#edit_cgst_amount').val(cgstAmount.toFixed(2));
            $('#edit_sgst_amount').val(sgstAmount.toFixed(2));

            $('#edit_total_gst_amount').val(
                (cgstAmount + sgstAmount).toFixed(2)
            );
        }
        $('#edit_grand_invoice_amount').val(
            (invoiceAmount + gstAmount).toFixed(2)
        );

        $('#edit_invoice_date').val(
            $(this).data('invoice_date')
        );

        $('#edit_received_amount').val(
            $(this).data('bank_received_amount')
        );
        $('#edit_actual_receipt_amount').val(
            $(this).data('actual_receipt_amount')
        );

        $('#edit_received_date').val(
            $(this).data('bank_received_date')
        );

        $('#edit_tds_amount').val(
            $(this).data('tds_amount')
        );

        $('#edit_credit_note_date').val(
            $(this).data('credit_note_date')
        );

        $('#edit_credit_note_reason').val(
            $(this).data('credit_note_reason')
        );

        $('#edit_credit_note_number').val(
            $(this).data('credit_note_number')
        );

        $('#edit_remarks').val(
            $(this).data('remarks')
        );
        let invoiceFile = $(this).attr('data-invoice_file');

        if(invoiceFile){

            $('#existingInvoiceFile').html(`
                <a href="{{ asset('storage') }}/${encodeURI(invoiceFile)}"
                target="_blank"
                class="btn btn-info btn-sm mt-2">
                View Existing Invoice
                </a>
            `);

        }else{

            $('#existingInvoiceFile').html(
                '<span class="text-muted">No file uploaded</span>'
            );
        }

        $('#receivePaymentModal .credit-note-fields').toggleClass('d-none', $('#edit_invoice_type').val() !== 'credit_note');

        $('#receivePaymentModal').modal('show');

    });

    $(document).on('change', '#addPaymentModal select[name="invoice_type"]', function () {

        let type = $(this).val();

        if (type === 'proforma') {

            $('#cgst_percent').val(0);
            $('#sgst_percent').val(0);

        } else {

            $('#cgst_percent').val(9);
            $('#sgst_percent').val(9);

        }

        calculateGST();

    });
    $(document).on('change', '#edit_invoice_type', function () {

        let type = $(this).val();

        if (type === 'proforma') {

            $('#edit_cgst_percent').val(0);
            $('#edit_sgst_percent').val(0);

        } else {

            $('#edit_cgst_percent').val(9);
            $('#edit_sgst_percent').val(9);

        }

        calculateEditGST();

    });
    /* ================= CREDIT NOTE TOGGLE ================= */

    $(document).on('change', 'select[name="invoice_type"]', function () {
        $(this).closest('.modal').find('.credit-note-fields').toggleClass('d-none', $(this).val() !== 'credit_note');
    });

   /* =====================================================
    | EDIT PAYMENT CALCULATION
    ===================================================== */

    $(document).on('keyup change', '#edit_invoice_percent', function () {

        let percent =
            parseFloat($(this).val()) || 0;

        let agreement =
            parseFloat($('#edit_booking_agreement_value').val()) || 0;

        let totalBrokeragePercent =
            parseFloat($('#edit_total_brokerage_percent').val()) || 0;

        let currentInvoicePercent =
            parseFloat($('#edit_current_invoice_percent').val()) || 0;

        let remainingAllowed =
            totalBrokeragePercent -
            (totalInvoiceUsed - currentInvoicePercent);

        if (percent > remainingAllowed) {

            alert(
                'Invoice % exceeds brokerage balance.\nRemaining Allowed: '
                + remainingAllowed.toFixed(2) + '%'
            );

            $(this).val(currentInvoicePercent);

            percent = currentInvoicePercent;
        }

        let amount = 0;

        if (percent > 0) {
            amount = (agreement * percent) / 100;
        }

        $('#edit_invoice_amount').val(
            amount.toFixed(2)
        );

        calculateEditGST();

    });

    $(document).on('keyup change', '#invoice_percent', function () {

    let percent =
        parseFloat($(this).val()) || 0;

    let agreement =
        parseFloat($('#agreement_value_raw').val()) || 0;

    let totalBrokeragePercent =
        parseFloat(
            $('#total_brokerage_percent')
                .val()
                .replace('%', '')
        ) || 0;

    let remainingAllowed =
        totalBrokeragePercent - totalInvoiceUsed;
    if ($('#addPaymentModal select[name="invoice_type"]').val() === 'credit_note') {
        remainingAllowed = totalInvoiceUsed; // a credit note can take back at most what is invoiced
    }


    if (percent > remainingAllowed) {

        alert(
            'Invoice % exceeds brokerage balance.\nRemaining Allowed: '
            + remainingAllowed.toFixed(2) + '%'
        );

        $(this).val('');

        $('#invoice_amount').val('');

        calculateGST();

        return;
    }

    let amount =
        (agreement * percent) / 100;

    $('#invoice_amount').val(
        amount.toFixed(2)
    );

    calculateGST();
});
    function calculateGST() {

        let invoiceAmount =
            parseFloat($('#invoice_amount').val()) || 0;

        let cgstPercent =
            parseFloat($('#cgst_percent').val()) || 0;

        let sgstPercent =
            parseFloat($('#sgst_percent').val()) || 0;

        let cgstAmount =
            invoiceAmount * cgstPercent / 100;

        let sgstAmount =
            invoiceAmount * sgstPercent / 100;

        let totalGST =
            cgstAmount + sgstAmount;

        let grandTotal =
            invoiceAmount + totalGST;

        $('#cgst_amount').val(cgstAmount.toFixed(2));
        $('#sgst_amount').val(sgstAmount.toFixed(2));
        $('#total_gst_amount').val(totalGST.toFixed(2));
        $('#grand_invoice_amount').val(grandTotal.toFixed(2));

        // Receipts are NOT filled here: a new invoice is unpaid until money reaches the bank.
        // "Fill full payment" fills them when it is actually paid.
    }

    // Full payment = grand invoice less 2% TDS on the invoice amount (before GST)
    function rsFillFullPayment(prefix) {
        let invoiceAmount = parseFloat($(prefix.invoice).val()) || 0;
        let gst = parseFloat($(prefix.gst).val()) || 0;
        let tds = Math.round(invoiceAmount * 0.02 * 100) / 100;
        $(prefix.actual).val((invoiceAmount + gst - tds).toFixed(2));
        $(prefix.tds).val(tds.toFixed(2));
        $(prefix.bank).val((invoiceAmount - tds).toFixed(2));
        if (!$(prefix.date).val()) {
            $(prefix.date).val(new Date().toISOString().slice(0, 10)).trigger('focus');
        }
    }
    $(document).on('click', '#fillFullPayment', function () {
        rsFillFullPayment({ invoice: '#invoice_amount', gst: '#total_gst_amount', actual: '#actual_receipt_amount',
            tds: '#addPaymentModal input[name="tds_amount"]', bank: '#addPaymentModal input[name="bank_received_amount"]',
            date: '#addPaymentModal input[name="bank_received_date"]' });
    });
    $(document).on('click', '#fillFullPaymentEdit', function () {
        rsFillFullPayment({ invoice: '#edit_invoice_amount', gst: '#edit_total_gst_amount', actual: '#edit_actual_receipt_amount',
            tds: '#edit_tds_amount', bank: '#edit_received_amount', date: '#edit_received_date' });
    });
    $(document).on(
        'keyup change',
        '#invoice_amount,#cgst_percent,#sgst_percent',
        calculateGST
    );
    function calculateEditGST() {

        let invoiceAmount =
            parseFloat($('#edit_invoice_amount').val()) || 0;

        let cgstPercent =
            parseFloat($('#edit_cgst_percent').val()) || 0;

        let sgstPercent =
            parseFloat($('#edit_sgst_percent').val()) || 0;

        let cgstAmount =
            invoiceAmount * cgstPercent / 100;

        let sgstAmount =
            invoiceAmount * sgstPercent / 100;

        let totalGST =
            cgstAmount + sgstAmount;

        let grandTotal =
            invoiceAmount + totalGST;

        $('#edit_cgst_amount').val(cgstAmount.toFixed(2));
        $('#edit_sgst_amount').val(sgstAmount.toFixed(2));
        $('#edit_total_gst_amount').val(totalGST.toFixed(2));
        $('#edit_grand_invoice_amount').val(grandTotal.toFixed(2));
        // Receipts stay as entered; use "Fill full payment" when it is fully paid.
    }


    /* Recalculate GST if amount or GST % changes */

    $(document).on(
        'keyup change',
        '#edit_invoice_amount,#edit_cgst_percent,#edit_sgst_percent',
        calculateEditGST
    );
   /* ================= TOOLTIP FIX ================= */

    $(document).on('draw.dt', function () {
        $('[data-bs-toggle="tooltip"]').tooltip({
            html: true
        });
    });


    /* ================= LOAD PROJECTS ================= */

    $.get("{{ route('booking.projects') }}", function (data) {


        let $el = $('#projectFilter');

        $el.empty().append('<option value="">All</option>');

        data.forEach(function (item) {
            $el.append(
                `<option value="${item.id}">${rsEsc(item.name)}</option>`
            );
        });

        if ($el.hasClass('selectpicker')) {
            $el.selectpicker('refresh');
        }

        rsRestoreFilterSelect('#projectFilter');

    }).fail(function (xhr) {

        console.log(
            'Projects Error =>',
            xhr.responseText
        );

    });


    /* ================= LOAD DEVELOPERS ================= */

    $.get("{{ route('booking.developers') }}", function (data) {


        let $el = $('#developerFilter');

        $el.empty().append('<option value="">All</option>');

        data.forEach(function (item) {

            $el.append(
                `<option value="${item.id}">${rsEsc(item.name)}</option>`
            );

        });

        if ($el.hasClass('selectpicker')) {
            $el.selectpicker('refresh');
        }

        rsRestoreFilterSelect('#developerFilter');

    }).fail(function (xhr) {

        console.log(
            'Developers Error =>',
            xhr.responseText
        );

    });



    /* ================= UPDATE BOOKING STATUS ================= */

    function updateBStatus(el, bookingId) {

        let status = el.value;
        let old = el.getAttribute('data-old') || '';
        let label = el.options[el.selectedIndex].text;

        if (status === 'cancelled' && !window.confirm('Cancel booking #' + bookingId + '? Its brokerage becomes 0 and the project ladder is worked out again.')) {
            el.value = old;
            return;
        }
        el.disabled = true;

        fetch(
            "{{ route('booking.update_bstatus') }}",
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": "{{ csrf_token() }}"
                },
                body: JSON.stringify({
                    id: bookingId,
                    booking_confirm: status
                })
            }
        )
        .then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) throw new Error(data.message || ('Could not change the status (error ' + res.status + ').'));
                return data;
            });
        })
        .then(data => {
            el.setAttribute('data-old', status);
            rsStatusMsg('success', data.message || ('Booking #' + bookingId + ' is now ' + label));
            // Brokerage and totals change with the status
            $('#booking-datatable').DataTable().ajax.reload(null, false);
        })
        .catch(function (err) {
            el.value = old;
            rsStatusMsg('danger', err.message);
        })
        .finally(function () {
            el.disabled = false;
        });
    }

    function rsStatusMsg(type, text) {
        $('#statusMsg').html(
            '<div class="alert alert-' + type + ' alert-dismissible fade show">' + rsEsc(text) +
            '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>'
        );
        setTimeout(function () { $('#statusMsg').html(''); }, 4000);
    }

    /* ================= BILLING ENTITIES OF THE BOOKING'S DEVELOPER ================= */

    var rsCurrentDeveloper = '';
    var RS_CAN_EDIT_PAYMENT = @json(auth()->user()->can('payment-edit'));

    function rsLoadBillingEntities(developerId, selector, selected) {
        let $el = $(selector);
        $el.html('<option value="">Select billing entity</option>');
        let done = function () {
            $el.val(selected || '');
            if ($el.hasClass('selectpicker')) { $el.selectpicker('refresh'); }
        };
        if (!developerId) { done(); return; }
        $.get("{{ url('developer-billing') }}/" + encodeURIComponent(developerId), function (rows) {
            (rows || []).forEach(function (r) {
                $el.append('<option value="' + r.id + '">' + rsEsc(r.entity_name) + (r.gstin ? ' · ' + rsEsc(r.gstin) : '') + '</option>');
            });
            // An invoice may point at an entity no longer in the list: keep it so saving doesn't lose it
            if (selected && !$el.find('option[value="' + selected + '"]').length) {
                $el.append('<option value="' + rsEsc(selected) + '">Entity #' + rsEsc(selected) + ' (removed)</option>');
            }
            done();
        }).fail(done);
    }



    /* ================= LOAD USERS BY ROLE ================= */

    function loadUsersByRole(role, selector) {

        $.get(
            "{{ route('booking.users-by-role') }}",
            {
                role: role
            },
            function (data) {

                let $el = $(selector);

                $el.empty().append(
                    '<option value="">All</option>'
                );

                data.forEach(function (item) {

                    $el.append(
                        `<option value="${item.id}">${rsEsc(item.name)}</option>`
                    );

                });

                if ($el.hasClass('selectpicker')) {
                    $el.selectpicker('refresh');
                }

                rsRestoreFilterSelect(selector);
            }
        );
    }


    /* ================= EXPORT BOOKINGS ================= */

    $('#exportBookings').on('click', function () {

        let params = $.param({

            project_id:
                rsFilterVal('projectFilter'),

            developer_id:
                rsFilterVal('developerFilter'),

            fos_id:
                rsFilterVal('fosFilter'),

            tl_id:
                rsFilterVal('tlFilter'),

            srtl_id:
                rsFilterVal('srtlFilter'),

            ch_id:
                rsFilterVal('chFilter'),

            booking_status:
                rsFilterVal('bookingStatusFilter'),

            payment_status:
                rsFilterVal('paymentStatusFilter'),

            lead_source:
                rsFilterVal('leadSourceFilter'),

            financial_year:
                rsFilterVal('financialYearFilter'),

            booking_from:
                rsFilterVal('bookingFrom'),

            booking_to:
                rsFilterVal('bookingTo'),

            agreement_min:
                rsFilterVal('agreementMin'),

            agreement_max:
                rsFilterVal('agreementMax'),

            search:
                ($.fn.DataTable.isDataTable('#booking-datatable')
                    ? $('#booking-datatable').DataTable().search() : '')
        });

        window.location =
            "{{ route('booking.export') }}?" + params;

    });
   
</script>
@endsection