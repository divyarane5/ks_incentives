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
    public function __construct()
    {
        $this->middleware(
            'permission:payment-view',
            ['only' => ['index','datatable']]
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
                return '<a href="'.url('booking/'.$row->booking->id).'"
                    target="_blank">
                    #'.$row->booking->id.'
                </a>';
            })

            ->addColumn('client_name', function($row){
                return $row->booking->client_name ?? '-';
            })

            ->addColumn('project_name', function($row){
                return optional($row->booking->project)->name ?? '-';
            })
            ->addColumn('developer_name', function($row){

                return optional(
                    $row->booking->developer
                )->name ?? '-';

            })
            ->addColumn('invoice_date_format', function($row){

                return $row->invoice_date
                    ? date('d-m-Y',strtotime($row->invoice_date))
                    : '-';
            })

            ->addColumn('invoice_amount_format', function($row){
                return number_format($row->invoice_amount,2);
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

                $outstanding =
                    $row->invoice_amount
                    -
                    $row->bank_received_amount
                    -
                    $row->tds_amount;

                return number_format(
                    max(0,$outstanding),
                    2
                );

            })
            ->addColumn('remarks_text', function($row){

                return $row->remarks ?? '-';

            })
            ->addColumn('status_badge', function ($row) {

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
        $payment = BookingBrokeragePayment::with('booking.project')
            ->findOrFail($id);

        return view(
            'booking_brokerage_payments.edit',
            compact('payment')
        );
    }
    public function destroy($id)
    {
        $payment = BookingBrokeragePayment::findOrFail($id);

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
            'invoice_type' => 'required',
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
        ]);
        if(
            empty($request->invoice_percent) &&
            empty($request->invoice_amount) &&
            empty($request->bank_received_amount) &&
            empty($request->tds_amount)
        ){
            return back()->with('error','Cannot save empty payment row.');
        }
        $totalInvoicePercent = BookingBrokeragePayment::where('booking_id',$request->booking_id)
                ->sum('invoice_percent');

        $booking = Booking::findOrFail($request->booking_id);

        $newPercent = $request->invoice_percent ?? 0;

        if(($totalInvoicePercent + $newPercent) > $booking->total_brokerage_percent){
            return back()->with('error','Invoice percent exceeds total brokerage limit');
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

        if ($settledAmount <= 0) {

            $payment->status = 'invoice_raised';

        }
        elseif ($settledAmount < $grandInvoice) {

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
            'invoice_type' => 'required',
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
        ]);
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
            return back()->with('error','Cannot update empty payment row.');
        }
        $payment = BookingBrokeragePayment::findOrFail($id);
        $booking = Booking::findOrFail($payment->booking_id);

        $usedPercent = BookingBrokeragePayment::where(
                'booking_id',
                $payment->booking_id
            )
            ->where('id', '!=', $payment->id)
            ->sum('invoice_percent');

        $newPercent = $request->invoice_percent ?? 0;

        if(($usedPercent + $newPercent) > $booking->total_brokerage_percent){

            return back()->with(
                'error',
                'Invoice percent exceeds total brokerage limit'
            );
        }
        $payment->invoice_percent = $request->invoice_percent;
        $payment->invoice_amount = $request->invoice_amount;
        $payment->invoice_date = $request->invoice_date;
        $payment->invoice_number = $request->invoice_number;

        $payment->invoice_type = $request->invoice_type;

        $payment->developer_billing_entity_id =
            $request->developer_billing_entity_id;

        $payment->company_bank_account_id =
            $request->company_bank_account_id;

        /*
        |--------------------------------------------------------------------------
        | GST
        |--------------------------------------------------------------------------
        */

        $payment->cgst_percent = $request->cgst_percent ?? 9;
        $payment->sgst_percent = $request->sgst_percent ?? 9;

        $payment->cgst_amount = $request->cgst_amount ?? 0;
        $payment->sgst_amount = $request->sgst_amount ?? 0;

        $payment->total_gst_amount =
            $request->total_gst_amount ?? 0;

        /*
        |--------------------------------------------------------------------------
        | Credit Note
        |--------------------------------------------------------------------------
        */
        $payment->credit_note_number =
            $request->credit_note_number;
        $payment->credit_note_date =
            $request->credit_note_date;

        $payment->credit_note_reason =
            $request->credit_note_reason;
        $payment->bank_received_amount = $request->bank_received_amount;
        $payment->actual_receipt_amount = $request->actual_receipt_amount;
        $payment->bank_received_date = $request->bank_received_date;

        $payment->tds_amount = $request->tds_amount;

        $payment->remarks = $request->remarks;

        $actualReceipt = (float) ($request->actual_receipt_amount ?? 0);
        $tdsAmount = (float) ($request->tds_amount ?? 0);

        $grandInvoice =
            ($request->invoice_amount ?? 0)
            + ($request->total_gst_amount ?? 0);

        $settledAmount = $actualReceipt + $tdsAmount;

        if ($settledAmount <= 0) {

            $payment->status = 'invoice_raised';

        }
        elseif ($settledAmount < $grandInvoice) {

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


    private function updateBookingPaymentSummary($bookingId)
    {
        $booking = Booking::findOrFail($bookingId);

        $payments = BookingBrokeragePayment::where('booking_id', $bookingId);

        /*
        |--------------------------------------------------------------------------
        | Payment Totals
        |--------------------------------------------------------------------------
        */

        $totalInvoicePercent = $payments->sum('invoice_percent');

        $totalInvoiceAmount = $payments->sum('invoice_amount');

        $totalGSTAmount = $payments->sum('total_gst_amount');

        $totalGrandInvoiceAmount = $totalInvoiceAmount + $totalGSTAmount;

        // Total amount received from developer (Including GST)
        $totalActualReceiptAmount = $payments->sum('actual_receipt_amount');

        // Bank receipt excluding GST (Used only for Brokerage & Incentives)
        $totalReceivedAmount = $payments->sum('bank_received_amount');

        // TDS deducted by developer
        $totalTdsAmount = $payments->sum('tds_amount');

        /*
        |--------------------------------------------------------------------------
        | Collection Summary
        |--------------------------------------------------------------------------
        */

        $pendingCollectionAmount = max(
            0,
            $totalGrandInvoiceAmount - ($totalActualReceiptAmount + $totalTdsAmount)
        );

        /*
        |--------------------------------------------------------------------------
        | Brokerage Summary
        |--------------------------------------------------------------------------
        */

        $totalBrokeragePercent = $booking->total_brokerage_percent;

        $totalBrokerageAmount = $booking->final_revenue;

        // Brokerage settlement = Bank Receipt + TDS
        $totalSettledAmount = $totalReceivedAmount + $totalTdsAmount;

        $pendingBrokeragePercent = max(
            0,
            $totalBrokeragePercent - $totalInvoicePercent
        );

        $pendingBrokerageAmount = max(
            0,
            $totalBrokerageAmount - $totalSettledAmount
        );

        /*
        |--------------------------------------------------------------------------
        | Payment Status (Invoice Collection Status)
        |--------------------------------------------------------------------------
        */

        $totalSettledCollection =
            $totalActualReceiptAmount +
            $totalTdsAmount;

        if ($totalSettledCollection <= 0) {

            $status = 'pending';

        }
        elseif ($totalSettledCollection < $totalGrandInvoiceAmount) {

            $status = 'partial';

        }
        elseif (
            // Every invoice so far is paid, but part of the brokerage is not invoiced yet.
            // Small rounding gaps (up to 0.05% or 1% of the amount) count as fully invoiced.
            (float) $totalInvoicePercent + 0.05 < (float) $totalBrokeragePercent
            && (float) $totalInvoiceAmount < 0.99 * (float) $booking->current_effective_amount
        ) {

            $status = 'partial';

        }
        else {

            $status = 'completed';

        }

        /*
        |--------------------------------------------------------------------------
        | Update Booking Summary
        |--------------------------------------------------------------------------
        */

        $booking->invoice_raised = $totalInvoicePercent > 0 ? 1 : 0;

        // Invoice Summary
        $booking->total_invoice_percent = round($totalInvoicePercent, 2);
        $booking->total_invoice_amount = round($totalInvoiceAmount, 2);
        $booking->total_gst_amount = round($totalGSTAmount, 2);
        $booking->total_grand_invoice_amount = round($totalGrandInvoiceAmount, 2);

        // Collection Summary
        $booking->total_actual_receipt_amount = round($totalActualReceiptAmount, 2);
        $booking->total_received_amount = round($totalReceivedAmount, 2); // Excluding GST
        $booking->pending_collection_amount = round($pendingCollectionAmount, 2);

        // Brokerage Summary
        $booking->pending_brokerage_percent = round($pendingBrokeragePercent, 2);
        $booking->pending_brokerage_amount = round($pendingBrokerageAmount, 2);

        // Payment Status (Based on Invoice Collection)
        $booking->payment_status = $status;

        $booking->save();
    }
    public function summary(Request $request)
    {
        $query = BookingBrokeragePayment::query();

        $this->applyPaymentFilters($query, $request);
        $this->applyPaymentSearch($query, $request->input('search'));

        $invoice = $query->sum('invoice_amount');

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
        );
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

            $amount =
                $payment->invoice_amount -
                $payment->bank_received_amount -
                $payment->tds_amount;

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
        return \App\Models\DeveloperBillingEntity::where(
            'developer_id',
            $developerId
        )->get();
    }
    public function getCompanyBankAccounts()
    {
        return \App\Models\CompanyBankAccount::all();
    }
}