<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\BookingBrokeragePayment;
use Yajra\DataTables\Facades\DataTables;
use App\Models\Project;
use App\Models\Developer;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\BrokeragePaymentsExport;

class BookingBrokeragePaymentController extends Controller
{
    use \App\Traits\UserHierarchyTrait;

    public function __construct()
    {
        $this->middleware(
            'permission:payment-view',
            ['only' => ['index', 'datatable', 'export', 'summary', 'agingReport']]
        );

        $this->middleware(
            'permission:payment-create',
            ['only' => ['create','store']]
        );

        $this->middleware(
            'permission:payment-edit',
            ['only' => ['edit','update']]
        );

        $this->middleware(
            'permission:payment-delete',
            ['only' => ['destroy']]
        );
    }
    public function export(Request $request)
    {
        $query = BookingBrokeragePayment::with(['booking.project', 'booking.developer']);
        $this->applyPaymentFilters($query, $request);
        $this->applyPaymentSearch($query, $request->input('search'));

        $payments = $query->orderBy('invoice_date')->orderBy('booking_brokerage_payments.id')->get();

        $fy = $request->filled('financial_year') && preg_match('/^\d{4}$/', (string) $request->financial_year)
            ? (int) $request->financial_year
            : null;
        $name = $fy ? 'brokerage-payments-FY-' . $fy . '-' . substr((string) ($fy + 1), -2) : 'brokerage-payments-all-years';

        return Excel::download(
            new BrokeragePaymentsExport($payments),
            $name . '-' . now()->format('Y-m-d') . '.xlsx'
        );
    }
    public function index()
    {
        // Financial years (April to March) that have at least one invoice, newest first
        $financialYears = BookingBrokeragePayment::whereNotNull('invoice_date')
            ->selectRaw('DISTINCT IF(MONTH(invoice_date) >= 4, YEAR(invoice_date), YEAR(invoice_date) - 1) AS fy')
            ->pluck('fy')
            ->map(fn ($y) => (int) $y)
            ->sortDesc()
            ->values();
        // A mistyped year (e.g. 0005) gets one "Wrong date" chip instead of "FY 5-6"
        $hasBadDates = $financialYears->contains(fn ($y) => $y < 2000);
        $financialYears = $financialYears->filter(fn ($y) => $y >= 2000)->values()->all();
        // Open on the current year, or the latest year with invoices
        $currentFy = now()->month >= 4 ? now()->year : now()->year - 1;
        if (!in_array($currentFy, $financialYears, true)) {
            $currentFy = $financialYears[0] ?? null;
        }

        return view('booking_brokerage_payments.index', compact('financialYears', 'currentFy', 'hasBadDates'));
    }

    /**
     * Filters shared by the list, the totals, the aging tiles and Export Excel.
     * Financial year is April to March and goes by each invoice's own date,
     * so one booking's invoices can fall in different years.
     */
    protected function applyPaymentFilters($query, Request $request)
    {
        if ($request->project_id) {
            $query->whereHas('booking', fn ($q) => $q->where('project_id', $request->project_id));
        }

        if ($request->developer_id) {
            $query->whereHas('booking', fn ($q) => $q->where('developer_id', $request->developer_id));
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->date_from) {
            $query->whereDate('invoice_date', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('invoice_date', '<=', $request->date_to);
        }

        if ($request->financial_year === 'bad') {
            // Invoices whose date has a mistyped year (before 2000)
            $query->whereNotNull('invoice_date')->where('invoice_date', '<', '2000-01-01');
        } elseif ($request->filled('financial_year')
            && preg_match('/^\d{4}$/', (string) $request->financial_year)) {
            $fyStart = (int) $request->financial_year;
            $query->whereDate('invoice_date', '>=', $fyStart . '-04-01')
                ->whereDate('invoice_date', '<=', ($fyStart + 1) . '-03-31');
        }

        return $query;
    }

    /** Search box: client, project, developer, booking #, remarks, status, date, amounts. Any case. */
    protected function applyPaymentSearch($q, $keyword)
    {
        $kw = mb_strtolower(trim((string) $keyword));
        if ($kw === '') {
            return;
        }
        $kwNoHash = ltrim($kw, '#');
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $kw) . '%';

        $num = str_replace(',', '', $kw);
        $numLike = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $num) . '%';

        $q->where(function ($w) use ($like, $numLike, $kwNoHash) {
            if ($kwNoHash !== '' && ctype_digit($kwNoHash)) {
                $w->orWhere('booking_brokerage_payments.id', (int) $kwNoHash)
                  ->orWhere('booking_brokerage_payments.booking_id', (int) $kwNoHash);
            }
            $w->orWhereRaw('LOWER(booking_brokerage_payments.remarks) LIKE ?', [$like])
              ->orWhereRaw('LOWER(booking_brokerage_payments.status) LIKE ?', [$like])
              ->orWhereRaw("LOWER(REPLACE(booking_brokerage_payments.status, '_', ' ')) LIKE ?", [$like])
              ->orWhereRaw("DATE_FORMAT(booking_brokerage_payments.invoice_date, '%d-%m-%Y') LIKE ?", [$like])
              ->orWhereRaw('CAST(booking_brokerage_payments.invoice_amount AS CHAR) LIKE ?', [$numLike])
              ->orWhereRaw('CAST(booking_brokerage_payments.invoice_percent AS CHAR) LIKE ?', [$like])
              ->orWhereHas('booking', function ($b) use ($like) {
                  $b->whereRaw('LOWER(client_name) LIKE ?', [$like])
                    ->orWhereHas('project', fn ($p) => $p->whereRaw('LOWER(name) LIKE ?', [$like]))
                    ->orWhereHas('developer', fn ($d) => $d->whereRaw('LOWER(name) LIKE ?', [$like]));
              });
        });
    }
    public function datatable(Request $request)
    {
        $query = BookingBrokeragePayment::with([
            'booking.project',
            'booking.developer'
        ]);

        $this->applyPaymentFilters($query, $request);

        return datatables()->of($query)

            // Search box: the shown columns (client, project, developer...) are
            // computed, so the default search skipped them. Search them here,
            // ignoring upper/lower case.
            ->filter(function ($q) use ($request) {
                $this->applyPaymentSearch($q, $request->input('search.value'));
            })

            ->addColumn('booking_id', function($row){
                if (! $row->booking) {
                    // The booking was deleted; its invoices stay on record
                    return '<span class="text-muted" title="Booking deleted">#'.(int) $row->booking_id.' (deleted)</span>';
                }
                return '<a href="'.url('booking/'.$row->booking->id).'"
                    target="_blank">
                    #'.$row->booking->id.'
                </a>';
            })

            ->addColumn('client_name', function($row){
                return optional($row->booking)->client_name ?? '-';
            })

            ->addColumn('project_name', function($row){
                return optional(optional($row->booking)->project)->name ?? '-';
            })
            ->addColumn('developer_name', function($row){

                return optional(
                    optional($row->booking)->developer
                )->name ?? '-';

            })
            ->addColumn('invoice_date_format', function($row){

                return $row->invoice_date
                    ? date('d-m-Y',strtotime($row->invoice_date))
                    : '-';
            })

            ->addColumn('invoice_amount_format', function($row){
                return ($row->isCreditNote() ? '−' : '') . number_format($row->invoice_amount,2);
            })

            ->addColumn('received_amount_format', function($row){
                return number_format($row->bank_received_amount,2);
            })
            ->addColumn('tds_amount_format', function($row){

                return number_format(
                    $row->tds_amount,
                    2
                );
            })
            ->addColumn('outstanding_amount_format', function($row){

                return number_format($row->outstanding(), 2);

            })
            ->addColumn('remarks_text', function($row){

                return $row->remarks ?? '-';

            })
            ->addColumn('status_badge', function ($row) {

                if ($row->isCreditNote()) {
                    return '<span class="badge bg-secondary">Credit note</span>';
                }

                switch ($row->status) {

                    case 'received':
                        return '<span class="badge bg-success">Received</span>';

                    case 'partial':
                        return '<span class="badge bg-info text-dark">Partial Payment</span>';

                    case 'invoice_raised':
                        return '<span class="badge bg-warning text-dark">Invoice Raised</span>';

                    default:
                        return '<span class="badge bg-secondary">Unknown</span>';
                }
            })
            ->addColumn('invoice_age', function ($row) {

                if ($row->isCreditNote()) {
                    return '-';
                }

                if ($row->status == 'received') {

                    return '<span class="badge bg-success">
                                Paid
                            </span>';
                }

                if (!$row->invoice_date) {

                    return '<span class="badge bg-secondary">
                                No Invoice Date
                            </span>';
                }

                // Carbon 3 returns a signed decimal; keep whole days as before
                $days = (int) abs(\Carbon\Carbon::parse($row->invoice_date)
                    ->startOfDay()->diffInDays(now()->startOfDay()));

                if ($days <= 30) {

                    return '<span class="badge bg-info">
                                '.$days.' Days
                            </span>';
                }

                if ($days <= 60) {

                    return '<span class="badge bg-warning">
                                '.$days.' Days
                            </span>';
                }

                if ($days <= 90) {

                    return '<span class="badge bg-orange">
                                '.$days.' Days
                            </span>';
                }

                return '<span class="badge bg-danger">
                            '.$days.' Days
                        </span>';
            })
            ->addColumn('invoice_file_html', function($row){

                if(!$row->invoice_file){
                    return '-';
                }

                return '<a href="'.asset('storage/'.$row->invoice_file).'"
                            target="_blank"
                            class="btn btn-sm btn-info">
                            View
                        </a>';
            })
            ->addColumn('action', function($row){

                return '
                <button
                    class="btn btn-sm btn-primary editInvoiceBtn"
                    data-id="'.$row->id.'">
                    Edit
                </button>';
            })

            ->rawColumns([
                'booking_id',
                'status_badge',
                'invoice_age',
                'invoice_file_html',
                'action'
            ])

            ->make(true);
    }
    public function projects()
    {
        return \App\Models\Project::whereHas('bookings.brokeragePayments')
            ->select('id','name')
            ->orderBy('name')
            ->get();
    }

    public function developers()
    {
        return \App\Models\Developer::whereHas('bookings.brokeragePayments')
            ->select('id','name')
            ->orderBy('name')
            ->get();
    }
    public function create()
    {
        $bookings = Booking::with('project')
            ->where('booking_confirm', 'approved')
            ->orderBy('id','desc')
            ->get();

        return view(
            'booking_brokerage_payments.create',
            compact('bookings')
        );
    }

    public function edit($id)
    {
        $payment = BookingBrokeragePayment::findOrFail($id);
        $booking = Booking::withTrashed()->with(['project', 'developer'])->findOrFail($payment->booking_id);
        $this->authorizeBookingAccess($booking);

        // What the other invoices of this booking already use
        $usedPercent = (float) BookingBrokeragePayment::where('booking_id', $booking->id)
            ->where('id', '!=', $payment->id)->sum('invoice_percent');

        $billingEntities = \App\Models\DeveloperBillingEntity::where('developer_id', $booking->developer_id)
            ->where(fn ($q) => $q->where('status', 1)->orWhere('id', $payment->developer_billing_entity_id))
            ->orderBy('entity_name')->get();
        $companyBanks = \App\Models\CompanyBankAccount::orderBy('bank_name')->get();

        return view(
            'booking_brokerage_payments.edit',
            compact('payment', 'booking', 'usedPercent', 'billingEntities', 'companyBanks')
        );
    }
    public function destroy($id)
    {
        $payment = BookingBrokeragePayment::findOrFail($id);
        $this->authorizeBookingAccess(Booking::withTrashed()->findOrFail($payment->booking_id));

        $bookingId = $payment->booking_id;

        $payment->delete();

        $this->updateBookingPaymentSummary($bookingId);

        return response()->json([
            'success' => true
        ]);
    }
    public function store(Request $request)
    {
        $request->validate([
            'invoice_percent' => 'nullable|numeric|min:0',
            'invoice_amount' => 'nullable|numeric|min:0',
            'bank_received_amount' => 'nullable|numeric|min:0',
            'tds_amount' => 'nullable|numeric|min:0',
            'invoice_date' => 'nullable|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'bank_received_date' => 'nullable|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,xlsx,xls|max:5120',
            'invoice_number' => 'nullable|string|max:100',
            'booking_id' => 'required|integer|exists:bookings,id,deleted_at,NULL',
            'invoice_type' => 'required|in:tax_invoice,proforma,credit_note',
            'actual_receipt_amount' => 'nullable|numeric|min:0',
            'developer_billing_entity_id' => 'nullable|integer',
            'company_bank_account_id' => 'nullable|integer',

            'cgst_percent' => 'nullable|numeric',
            'cgst_amount' => 'nullable|numeric',

            'sgst_percent' => 'nullable|numeric',
            'sgst_amount' => 'nullable|numeric',

            'total_gst_amount' => 'nullable|numeric',

            'credit_note_date' => 'nullable|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'credit_note_reason' => 'nullable|string',
            'credit_note_number' => 'nullable|string|max:100',
        ], [
            'invoice_date.after_or_equal' => 'The invoice date looks wrong (before 2015). Check the year.',
            'bank_received_date.after_or_equal' => 'The received date looks wrong (before 2015). Check the year.',
        ]);
        $this->requireReceivedDate($request);
        if(
            empty($request->invoice_percent) &&
            empty($request->invoice_amount) &&
            empty($request->bank_received_amount) &&
            empty($request->tds_amount)
        ){
            return back()->withInput()->with('error','Not saved: enter the invoice %, amount or a receipt.');
        }
        $totalInvoicePercent = (float) BookingBrokeragePayment::where('booking_id',$request->booking_id)
                ->selectRaw(BookingBrokeragePayment::signedSum('invoice_percent') . ' AS s')->value('s');

        $booking = Booking::findOrFail($request->booking_id);
        $this->authorizeBookingAccess($booking);

        $newPercent = (float) ($request->invoice_percent ?? 0);
        $isCredit = $request->invoice_type === 'credit_note';
        if ($isCredit && round($newPercent, 2) > round($totalInvoicePercent, 2) + 0.001) {
            return back()->withInput()->with('error', 'Not saved: the credit note is more than what is invoiced on booking #'
                . $booking->id . ' (' . round($totalInvoicePercent, 2) . '% invoiced).');
        }

        if (! $isCredit && round($totalInvoicePercent + $newPercent, 2) > round((float) $booking->total_brokerage_percent, 2) + 0.001) {
            return back()->withInput()->with('error', 'Not saved: invoice % is more than what is left to invoice on booking #'
                . $booking->id . ' (' . max(0, round($booking->total_brokerage_percent - $totalInvoicePercent, 2)) . '% left of '
                . (float) $booking->total_brokerage_percent . '%).');
        }
        $payment = new BookingBrokeragePayment();

        $payment->booking_id = $request->booking_id;
        $payment->invoice_number = $request->invoice_number;
        $payment->invoice_type = $request->invoice_type;

        $payment->developer_billing_entity_id =
            $request->developer_billing_entity_id;

        $payment->company_bank_account_id =
            $request->company_bank_account_id;

        $payment->cgst_percent = $request->cgst_percent ?? 0;
        $payment->cgst_amount = $request->cgst_amount ?? 0;

        $payment->sgst_percent = $request->sgst_percent ?? 0;
        $payment->sgst_amount = $request->sgst_amount ?? 0;

        $payment->total_gst_amount =
            $request->total_gst_amount ?? 0;
        $payment->credit_note_number =
            $request->credit_note_number;
        $payment->credit_note_date =
            $request->credit_note_date;

        $payment->credit_note_reason =
            $request->credit_note_reason;
        $payment->invoice_percent = $request->invoice_percent ?? 0;
        $payment->invoice_amount = $request->invoice_amount ?? 0;
        $payment->invoice_date = $request->invoice_date;

        $payment->bank_received_amount = $request->bank_received_amount ?? 0;
        $payment->actual_receipt_amount = $request->actual_receipt_amount;
        $payment->bank_received_date = $request->bank_received_date;
        $payment->tds_amount = $request->tds_amount ?? 0;
        $payment->remarks = $request->remarks;

        $actualReceipt = (float) ($request->actual_receipt_amount ?? 0);
        $tdsAmount = (float) ($request->tds_amount ?? 0);

        $grandInvoice =
            ($request->invoice_amount ?? 0)
            + ($request->total_gst_amount ?? 0);

        $settledAmount = $actualReceipt + $tdsAmount;

        if ($payment->invoice_type === 'credit_note') {

            // Nothing to collect on a credit note
            $payment->status = 'received';

        }
        elseif ($settledAmount <= 0) {

            $payment->status = 'invoice_raised';

        }
        elseif (round($settledAmount, 2) < round($grandInvoice, 2)) {

            $payment->status = 'partial';

        }
        else {

            $payment->status = 'received';

        }
        if($request->hasFile('invoice_file')){

            $file = $request->file('invoice_file')
                            ->store('invoice-files','public');

            $payment->invoice_file = $file;
        }

        $payment->save();

        $this->updateBookingPaymentSummary($payment->booking_id);

        return back()->with('success','Payment Added');
    }


    public function history($id)
    {
        $user = auth()->user();
        abort_unless($user->can('payment-view') || $user->can('payment-create'), 403);
        $this->authorizeBookingAccess(Booking::withTrashed()->findOrFail($id));

        $payments = BookingBrokeragePayment::where('booking_id',$id)
                    ->orderBy('id','desc')
                    ->get();

        return response()->json($payments);
    }


    public function update(Request $request,$id)
    {
        
        $request->validate([
            'invoice_percent' => 'nullable|numeric|min:0',
            'invoice_amount' => 'nullable|numeric|min:0',
            'bank_received_amount' => 'nullable|numeric|min:0',
            'tds_amount' => 'nullable|numeric|min:0',
            'invoice_date' => 'nullable|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'bank_received_date' => 'nullable|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,xlsx,xls|max:5120',
            'invoice_number' => 'nullable|string|max:100',
            // The short edit page (Brokerage payments > Edit) has no type field
            'invoice_type' => 'sometimes|required|in:tax_invoice,proforma,credit_note',
            'actual_receipt_amount' => 'nullable|numeric|min:0',
            'developer_billing_entity_id' => 'nullable|integer',
            'company_bank_account_id' => 'nullable|integer',

            'cgst_percent' => 'nullable|numeric',
            'cgst_amount' => 'nullable|numeric',

            'sgst_percent' => 'nullable|numeric',
            'sgst_amount' => 'nullable|numeric',

            'total_gst_amount' => 'nullable|numeric',

            'credit_note_date' => 'nullable|date|after_or_equal:2015-01-01|before_or_equal:' . now()->addYear()->toDateString(),
            'credit_note_reason' => 'nullable|string',
            'credit_note_number' => 'nullable|string|max:100',
        ], [
            'invoice_date.after_or_equal' => 'The invoice date looks wrong (before 2015). Check the year.',
            'bank_received_date.after_or_equal' => 'The received date looks wrong (before 2015). Check the year.',
        ]);
        $this->requireReceivedDate($request);
        if(
            empty($request->invoice_percent) &&
            empty($request->invoice_amount) &&
            empty($request->bank_received_amount) &&
            empty($request->tds_amount) &&
            empty($request->invoice_date) &&
            empty($request->bank_received_date) &&
            empty($request->invoice_number) &&
            empty($request->remarks) &&
            !$request->hasFile('invoice_file')
        ){
            return back()->withInput()->with('error','Not saved: the form was empty.');
        }
        $payment = BookingBrokeragePayment::findOrFail($id);
        $booking = Booking::withTrashed()->findOrFail($payment->booking_id);
        $this->authorizeBookingAccess($booking);

        $usedPercent = (float) BookingBrokeragePayment::where(
                'booking_id',
                $payment->booking_id
            )
            ->where('id', '!=', $payment->id)
            ->selectRaw(BookingBrokeragePayment::signedSum('invoice_percent') . ' AS s')->value('s');

        $newPercent = (float) ($request->exists('invoice_percent') ? ($request->invoice_percent ?? 0) : $payment->invoice_percent);
        $isCredit = ($request->input('invoice_type', $payment->invoice_type)) === 'credit_note';
        if ($isCredit && round($newPercent, 2) > round($usedPercent, 2) + 0.001) {
            return back()->withInput()->with('error', 'Not saved: the credit note is more than what is invoiced on booking #'
                . $booking->id . ' (' . round($usedPercent, 2) . '% invoiced on the other rows).');
        }

        if (! $isCredit && round($usedPercent + $newPercent, 2) > round((float) $booking->total_brokerage_percent, 2) + 0.001) {
            return back()->withInput()->with(
                'error',
                'Not saved: invoice % is more than what is left to invoice on booking #' . $booking->id
                . ' (' . max(0, round($booking->total_brokerage_percent - $usedPercent, 2)) . '% left of '
                . (float) $booking->total_brokerage_percent . '%).'
            );
        }
        // Only change what the form sent. The short edit page (Brokerage
        // payments > Edit) has fewer fields than the bookings page popup, and
        // must not wipe GST, invoice type, credit note or actual receipt.
        $fields = [
            'invoice_percent', 'invoice_amount', 'invoice_date', 'invoice_number', 'invoice_type',
            'developer_billing_entity_id', 'company_bank_account_id',
            'credit_note_number', 'credit_note_date', 'credit_note_reason',
            'bank_received_amount', 'actual_receipt_amount', 'bank_received_date',
            'tds_amount', 'remarks',
        ];
        $zeroIfEmpty = ['invoice_percent', 'invoice_amount', 'bank_received_amount', 'tds_amount'];
        foreach ($fields as $field) {
            if ($request->exists($field)) {
                $value = $request->input($field);
                $payment->{$field} = ($value === null && in_array($field, $zeroIfEmpty, true)) ? 0 : $value;
            }
        }

        // GST (default 9% + 9% when the form sends GST fields but leaves them empty)
        if ($request->exists('cgst_percent') || $request->exists('total_gst_amount')) {
            $payment->cgst_percent = $request->cgst_percent ?? 9;
            $payment->sgst_percent = $request->sgst_percent ?? 9;
            $payment->cgst_amount = $request->cgst_amount ?? 0;
            $payment->sgst_amount = $request->sgst_amount ?? 0;
            $payment->total_gst_amount = $request->total_gst_amount ?? 0;
        }

        $actualReceipt = (float) ($payment->actual_receipt_amount ?? 0);
        $tdsAmount = (float) ($payment->tds_amount ?? 0);

        $grandInvoice =
            (float) ($payment->invoice_amount ?? 0)
            + (float) ($payment->total_gst_amount ?? 0);

        $settledAmount = $actualReceipt + $tdsAmount;

        if ($payment->invoice_type === 'credit_note') {

            // Nothing to collect on a credit note
            $payment->status = 'received';

        }
        elseif ($settledAmount <= 0) {

            $payment->status = 'invoice_raised';

        }
        elseif (round($settledAmount, 2) < round($grandInvoice, 2)) {

            $payment->status = 'partial';

        }
        else {

            $payment->status = 'received';

        }

        if($request->hasFile('invoice_file')){

            $file = $request->file('invoice_file')
                            ->store('invoice-files','public');

            $payment->invoice_file = $file;
        }

        $payment->save();

        // recalculate booking summary
        $this->updateBookingPaymentSummary($payment->booking_id);

        return back()->with('success','Payment updated successfully');
    }


    /** Money received needs the date it reached the bank (incentives go by that date). */
    private function requireReceivedDate(Request $request): void
    {
        $received = (float) $request->input('bank_received_amount', 0) + (float) $request->input('actual_receipt_amount', 0);
        if ($received > 0 && $request->exists('bank_received_date') && ! $request->filled('bank_received_date')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bank_received_date' => 'Enter the bank received date for the amount received (incentives are counted by that date).',
            ]);
        }
    }

    private function updateBookingPaymentSummary($bookingId)
    {
        app(\App\Services\BookingPaymentSummary::class)->refresh($bookingId);
    }
    public function summary(Request $request)
    {
        $query = BookingBrokeragePayment::query();

        $this->applyPaymentFilters($query, $request);
        $this->applyPaymentSearch($query, $request->input('search'));

        // Credit notes take their amount off what was invoiced
        $invoice = (float) (clone $query)->selectRaw(BookingBrokeragePayment::signedSum('invoice_amount') . ' AS s')->value('s');

        $received = $query->sum('bank_received_amount');

        $tds = $query->sum('tds_amount');
        $collectionEfficiency = 0;

        if($invoice > 0){

            $collectionEfficiency =
                min(
                    100,
                    (($received + $tds) / $invoice) * 100
                );
        }
        $pending =
            max(
                0,
                $invoice - ($received + $tds)
            );
        $excessCollection =
            max(
                0,
                ($received + $tds) - $invoice
            );
        $outstanding = $pending;
        return response()->json([

            'invoice' => $invoice,
            'received' => $received,
            'tds' => $tds,
            'pending' => $pending,
            'collection_efficiency' => round($collectionEfficiency,2),

            'excess_collection' => $excessCollection,

            'outstanding' => $outstanding

        ]);
    }
    public function agingReport(Request $request)
    {
        $today = now();

        $agingQuery = BookingBrokeragePayment::where(
            'status',
            '!=',
            'received'
        )->where('invoice_type', '!=', 'credit_note');
        $this->applyPaymentFilters($agingQuery, $request);
        $this->applyPaymentSearch($agingQuery, $request->input('search'));
        $payments = $agingQuery->get();

        $aging30 = 0;
        $aging60 = 0;
        $aging90 = 0;
        $aging90plus = 0;

        foreach($payments as $payment){

            if(!$payment->invoice_date){
                continue;
            }

            // Carbon 3 returns a signed decimal; keep whole days as before
            $days = (int) abs(\Carbon\Carbon::parse($today)->startOfDay()->diffInDays(
                \Carbon\Carbon::parse($payment->invoice_date)->startOfDay()
            ));

            $amount = max(0,
                $payment->invoice_amount -
                $payment->bank_received_amount -
                $payment->tds_amount);

            if($days <= 30){

                $aging30 += $amount;

            } elseif($days <= 60){

                $aging60 += $amount;

            } elseif($days <= 90){

                $aging90 += $amount;

            } else {

                $aging90plus += $amount;
            }
        }

        return response()->json([
            'aging30' => $aging30,
            'aging60' => $aging60,
            'aging90' => $aging90,
            'aging90plus' => $aging90plus,
        ]);
    }
    public function getDeveloperBillingEntities($developerId)
    {
        return \App\Models\DeveloperBillingEntity::where('developer_id', $developerId)
            ->where('status', 1)
            ->orderBy('entity_name')
            ->get(['id', 'entity_name', 'gstin']);
    }
    public function getCompanyBankAccounts()
    {
        return \App\Models\CompanyBankAccount::orderBy('bank_name')->get(['id', 'account_name', 'bank_name']);
    }
}