@extends('layouts.app')

@section('content')
@php
    $left = max(0, round((float) $booking->total_brokerage_percent - $usedPercent, 2));
    $d = fn ($v) => $v ? substr((string) $v, 0, 10) : '';
    $val = fn ($f) => old($f, $payment->$f);
@endphp
<style>
    .bpe .form-label { font-weight: 600; font-size: .82rem; margin-bottom: 4px; }
    .bpe .form-control, .bpe .form-select { min-height: 44px; border-radius: 10px; font-size: 15px; }
    .bpe .sec { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--rs-navy, #011e48); margin: 4px 0 10px; }
    .bpe .card { border-radius: 14px; }
    .bpe .actions { position: sticky; bottom: 0; background: #fff; padding: 12px 0; display: flex; gap: 8px; border-top: 1px solid #eef1f6; }
    .bpe .actions .btn { min-height: 46px; border-radius: 10px; font-weight: 700; }
</style>

<div class="container-xxl flex-grow-1 container-p-y bpe" style="max-width: 980px">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h4 class="fw-bold mb-0"><a href="{{ route('brokerage-payments.index') }}" class="text-muted fw-light">Brokerage payments /</a> Edit invoice</h4>
        <a href="{{ route('brokerage-payments.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-chevron-left"></i> Back</a>
    </div>

    @include('include.form-errors')

    <div class="card mb-3"><div class="card-body">
        <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
                <div class="fw-bold">
                    @if ($booking->trashed())
                        Booking #{{ $booking->id }} (deleted)
                    @else
                        <a href="{{ route('booking.show', $booking->id) }}">Booking #{{ $booking->id }}</a>
                    @endif
                    · {{ $booking->client_name }}
                </div>
                <div class="small text-muted">{{ optional($booking->project)->name }} · {{ optional($booking->developer)->name }}</div>
            </div>
            <div class="small text-md-end">
                Agreement <b>₹{{ number_format((float) $booking->agreement_value, 0) }}</b> ·
                Brokerage <b>{{ (float) $booking->total_brokerage_percent }}%</b><br>
                Other invoices use {{ round($usedPercent, 2) }}%, so this one can be up to <b>{{ $left }}%</b>
            </div>
        </div>
    </div></div>

    <form method="POST" action="{{ route('brokerage-payments.update', $payment->id) }}" enctype="multipart/form-data" novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" id="agreement_value" value="{{ (float) $booking->agreement_value }}">
        <input type="hidden" id="max_percent" value="{{ $left }}">

        <div class="card mb-3"><div class="card-body">
            <div class="sec">Invoice</div>
            <div class="row g-3">
                <div class="col-6 col-md-4">
                    <label class="form-label" for="invoice_number">Invoice number</label>
                    <input id="invoice_number" name="invoice_number" class="form-control" value="{{ $val('invoice_number') }}" maxlength="100">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label" for="invoice_type">Type</label>
                    <select id="invoice_type" name="invoice_type" class="form-select">
                        @foreach (['tax_invoice' => 'Tax invoice', 'proforma' => 'Proforma invoice', 'credit_note' => 'Credit note'] as $k => $label)
                            <option value="{{ $k }}" @selected($val('invoice_type') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="invoice_date">Invoice date</label>
                    <input id="invoice_date" name="invoice_date" type="date" class="form-control @error('invoice_date') is-invalid @enderror" value="{{ $d($val('invoice_date')) }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="invoice_percent">Invoice %</label>
                    <input id="invoice_percent" name="invoice_percent" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" value="{{ $val('invoice_percent') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="invoice_amount">Amount before GST</label>
                    <input id="invoice_amount" name="invoice_amount" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" value="{{ $val('invoice_amount') }}">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label" for="cgst_percent">CGST %</label>
                    <input id="cgst_percent" name="cgst_percent" type="number" step="0.01" min="0" class="form-control" value="{{ $val('cgst_percent') }}">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label" for="sgst_percent">SGST %</label>
                    <input id="sgst_percent" name="sgst_percent" type="number" step="0.01" min="0" class="form-control" value="{{ $val('sgst_percent') }}">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label" for="total_gst_amount">GST ₹</label>
                    <input id="total_gst_amount" name="total_gst_amount" type="number" step="0.01" class="form-control" value="{{ $val('total_gst_amount') }}" readonly>
                    <input type="hidden" id="cgst_amount" name="cgst_amount" value="{{ $val('cgst_amount') }}">
                    <input type="hidden" id="sgst_amount" name="sgst_amount" value="{{ $val('sgst_amount') }}">
                </div>
                <div class="col-12 small text-muted">Grand invoice (with GST): <b id="grandText">–</b></div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="developer_billing_entity_id">Developer billing entity</label>
                    <select id="developer_billing_entity_id" name="developer_billing_entity_id" class="form-select">
                        <option value="">Select billing entity</option>
                        @foreach ($billingEntities as $entity)
                            <option value="{{ $entity->id }}" @selected((string) $val('developer_billing_entity_id') === (string) $entity->id)>{{ $entity->entity_name }}{{ $entity->gstin ? ' · ' . $entity->gstin : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="company_bank_account_id">Our bank account</label>
                    <select id="company_bank_account_id" name="company_bank_account_id" class="form-select">
                        <option value="">Select bank</option>
                        @foreach ($companyBanks as $bank)
                            <option value="{{ $bank->id }}" @selected((string) $val('company_bank_account_id') === (string) $bank->id)>{{ $bank->account_name }} - {{ $bank->bank_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="invoice_file">Invoice file</label>
                    @if ($payment->invoice_file)
                        <a href="{{ asset('storage/' . $payment->invoice_file) }}" target="_blank" class="btn btn-outline-info btn-sm mb-2 d-inline-block">View current file</a>
                    @endif
                    <input id="invoice_file" type="file" name="invoice_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx">
                </div>
            </div>
        </div></div>

        <div class="card mb-3"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="sec mb-0">Payment received</div>
                <button type="button" class="btn btn-sm btn-outline-success" id="fillFull"><i class="bx bx-check-double"></i> Fill full payment</button>
            </div>
            <div class="row g-3 mt-0">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="actual_receipt_amount">Received from developer (incl. GST)</label>
                    <input id="actual_receipt_amount" name="actual_receipt_amount" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" value="{{ $val('actual_receipt_amount') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="bank_received_amount">Brokerage received (after TDS, excl. GST)</label>
                    <input id="bank_received_amount" name="bank_received_amount" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" value="{{ $val('bank_received_amount') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="tds_amount">TDS</label>
                    <input id="tds_amount" name="tds_amount" type="number" step="0.01" min="0" inputmode="decimal" class="form-control" value="{{ $val('tds_amount') }}">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="bank_received_date">Bank received date</label>
                    <input id="bank_received_date" name="bank_received_date" type="date" class="form-control @error('bank_received_date') is-invalid @enderror" value="{{ $d($val('bank_received_date')) }}">
                    @error('bank_received_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div></div>

        <div class="card mb-3 cn-fields {{ $val('invoice_type') === 'credit_note' ? '' : 'd-none' }}"><div class="card-body">
            <div class="sec">Credit note</div>
            <div class="row g-3">
                <div class="col-6"><label class="form-label" for="credit_note_number">Credit note number</label>
                    <input id="credit_note_number" name="credit_note_number" class="form-control" value="{{ $val('credit_note_number') }}" maxlength="100"></div>
                <div class="col-6"><label class="form-label" for="credit_note_date">Credit note date</label>
                    <input id="credit_note_date" name="credit_note_date" type="date" class="form-control" value="{{ $d($val('credit_note_date')) }}"></div>
                <div class="col-12"><label class="form-label" for="credit_note_reason">Reason</label>
                    <textarea id="credit_note_reason" name="credit_note_reason" class="form-control" rows="2">{{ $val('credit_note_reason') }}</textarea></div>
            </div>
        </div></div>

        <div class="card mb-3"><div class="card-body">
            <label class="form-label" for="remarks">Remarks</label>
            <textarea id="remarks" name="remarks" class="form-control" rows="3">{{ $val('remarks') }}</textarea>
        </div></div>

        <div class="actions">
            <button type="submit" class="btn btn-success"><i class="bx bx-check"></i> Save invoice</button>
            <a href="{{ route('brokerage-payments.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection

@section('script')
<script>
(function () {
    function n(id) { return parseFloat($('#' + id).val()) || 0; }
    function inr(v) { return '₹' + (Math.round(v * 100) / 100).toLocaleString('en-IN'); }

    function gst() {
        var amt = n('invoice_amount');
        var c = Math.round(amt * n('cgst_percent')) / 100, s = Math.round(amt * n('sgst_percent')) / 100;
        $('#cgst_amount').val(c.toFixed(2));
        $('#sgst_amount').val(s.toFixed(2));
        $('#total_gst_amount').val((c + s).toFixed(2));
        $('#grandText').text(inr(amt + c + s));
    }

    $('#invoice_percent').on('input change', function () {
        var p = n('invoice_percent'), max = n('max_percent');
        if (p > max + 0.001) {
            alert('This booking has only ' + max + '% left to invoice.');
            $(this).val(max || '');
            p = max;
        }
        if (p > 0) $('#invoice_amount').val((n('agreement_value') * p / 100).toFixed(2));
        gst();
    });
    $('#invoice_amount, #cgst_percent, #sgst_percent').on('input change', gst);
    $('#invoice_type').on('change', function () {
        var t = this.value;
        $('#cgst_percent, #sgst_percent').val(t === 'proforma' ? 0 : 9);
        $('.cn-fields').toggleClass('d-none', t !== 'credit_note');
        gst();
    });
    $('#fillFull').on('click', function () {
        var amt = n('invoice_amount'), tds = Math.round(amt * 2) / 100;
        $('#actual_receipt_amount').val((amt + n('total_gst_amount') - tds).toFixed(2));
        $('#tds_amount').val(tds.toFixed(2));
        $('#bank_received_amount').val((amt - tds).toFixed(2));
        if (!$('#bank_received_date').val()) $('#bank_received_date').val(new Date().toISOString().slice(0, 10)).trigger('focus');
    });
    $('#grandText').text(inr(n('invoice_amount') + n('total_gst_amount')));
})();
</script>
@endsection
