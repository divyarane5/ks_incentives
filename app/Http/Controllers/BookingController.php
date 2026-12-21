<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\User;
use App\Models\Project;
use App\Models\Developer;
use App\Models\BusinessUnit;
use App\Models\CompanyBankAccount;
use App\Models\BookingBrokeragePayment;
use App\Models\DeveloperBillingEntity;
use App\Traits\UserHierarchyTrait;
use App\Http\Requests\BookingRequest;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Http\Request;
use App\Mail\BookingMail;
use Illuminate\Support\Facades\Mail;
use DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Spatie\Permission\Models\Role;
//use App\Services\BookingRevenueService;
use App\Services\BrokerageCalculationService;

class BookingController extends Controller
{
    use UserHierarchyTrait; // ✅ MUST ADD THIS
    function __construct()
    {
        $this->middleware('permission:booking-view', ['only' => ['index', 'show', 'export']]);
        $this->middleware('permission:booking-send-mail', ['only' => ['sendBookingMail']]);
        $this->middleware('permission:booking-create', ['only' => ['create','store']]);
        $this->middleware('permission:booking-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:booking-delete', ['only' => ['destroy']]);
        $this->middleware('permission:booking-status-update')->only([
            'updateStatus','updateIStatus','updateBStatus'
        ]);

    }
    
    
    
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = $this->bookingListQuery($request);
            $data = $query;

            return DataTables::of($data)
                ->filter(function ($query) use ($request) {

                    $this->applyBookingSearch($query, $request->input('search.value'));
                })
                // Totals for the tiles at the top of the list (same filters and search)
                ->withQuery('totals', function ($filtered) {
                    $q = clone $filtered;
                    $base = $q instanceof \Illuminate\Database\Eloquent\Builder ? $q->toBase() : $q;
                    $row = $base->cloneWithout(['orders', 'limit', 'offset', 'columns'])
                        ->cloneWithoutBindings(['order', 'select'])
                        ->selectRaw("
                            COUNT(*) as bookings,
                            SUM(CASE WHEN bookings.booking_confirm = 'approved' THEN 1 ELSE 0 END) as approved,
                            SUM(CASE WHEN bookings.booking_confirm = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                            SUM(CASE WHEN bookings.booking_confirm <> 'cancelled' AND bookings.deleted_at IS NULL THEN bookings.agreement_value ELSE 0 END) as agreement,
                            SUM(CASE WHEN bookings.booking_confirm <> 'cancelled' AND bookings.deleted_at IS NULL THEN bookings.final_revenue ELSE 0 END) as revenue,
                            SUM(CASE WHEN bookings.booking_confirm <> 'cancelled' AND bookings.deleted_at IS NULL THEN bookings.pending_collection_amount ELSE 0 END) as pending_collection
                        ")
                        ->first();

                    return [
                        'bookings' => (int) ($row->bookings ?? 0),
                        'approved' => (int) ($row->approved ?? 0),
                        'cancelled' => (int) ($row->cancelled ?? 0),
                        'agreement' => (float) ($row->agreement ?? 0),
                        'revenue' => (float) ($row->revenue ?? 0),
                        'pending_collection' => (float) ($row->pending_collection ?? 0),
                    ];
                })
                ->addColumn('project_name', function ($row) {
                    return optional($row->project)->name ?? '-';
                })

                ->addColumn('developer_name', function ($row) {
                    return optional($row->developer)->name ?? '-';
                })

                ->addColumn('booking_amount', fn($row) => number_format($row->booking_amount ?? 0, 0))

                ->addColumn('agreement_value', fn($row) => number_format($row->agreement_value ?? 0, 0))

                ->addColumn('current_effective_amount', fn($row) => number_format($row->current_effective_amount ?? 0, 0))

                ->addColumn('additional_kicker', fn($row) => number_format($row->additional_kicker ?? 0, 0))

                ->addColumn('passback', fn($row) => number_format($row->passback ?? 0, 0))

                ->addColumn('final_revenue', fn($row) => number_format($row->final_revenue ?? 0, 0))

                /*
                |--------------------------------------------------------------------------
                | Invoice Summary
                |--------------------------------------------------------------------------
                */

                ->addColumn('total_invoice_percent', function ($row) {
                    return number_format($row->total_invoice_percent ?? 0, 2) . '%';
                })

                ->addColumn('total_invoice_amount', function ($row) {
                    return number_format($row->total_invoice_amount ?? 0, 0);
                })

                ->addColumn('total_gst_amount', function ($row) {
                    return number_format($row->total_gst_amount ?? 0, 0);
                })

                ->addColumn('total_grand_invoice_amount', function ($row) {
                    return number_format($row->total_grand_invoice_amount ?? 0, 0);
                })

                /*
                |--------------------------------------------------------------------------
                | Collection Summary
                |--------------------------------------------------------------------------
                */

                ->addColumn('total_actual_receipt_amount', function ($row) {
                    return number_format($row->total_actual_receipt_amount ?? 0, 0);
                })

                ->addColumn('total_received_amount', function ($row) {
                    return number_format($row->total_received_amount ?? 0, 0);
                })

                ->addColumn('pending_collection_amount', function ($row) {
                    return number_format($row->pending_collection_amount ?? 0, 0);
                })

                /*
                |--------------------------------------------------------------------------
                | Brokerage Summary
                |--------------------------------------------------------------------------
                */

                ->addColumn('pending_brokerage_percent', function ($row) {
                    return number_format($row->pending_brokerage_percent ?? 0, 2) . '%';
                })

                ->addColumn('pending_brokerage_amount', function ($row) {
                    return number_format($row->pending_brokerage_amount ?? 0, 0);
                })

                /*
                |--------------------------------------------------------------------------
                | Payment Status
                |--------------------------------------------------------------------------
                */

                ->addColumn('payment_status', function ($row) {

                    if ($row->payment_status == 'completed') {
                        return '<span class="badge bg-success">Completed</span>';
                    }

                    if ($row->payment_status == 'partial') {
                        return '<span class="badge bg-warning">Partial</span>';
                    }

                    return '<span class="badge bg-danger">Pending</span>';
                })
                ->addColumn('base_brokerage_percent', function ($row) {
                    return number_format($row->base_brokerage_percent ?? 0, 2) . '%';
                })

                ->addColumn('site_increment_percent', function ($row) {
                    $increment = ($row->site_ladder_percent ?? 0) - ($row->base_brokerage_percent ?? 0);
                    return number_format($increment, 2) . '%';
                })

                ->addColumn('aop_ladder_percent', function ($row) {
                    return number_format($row->aop_ladder_percent ?? 0, 2) . '%';
                })

                ->addColumn('total_brokerage_percent', function ($row) {

                    $base = $row->base_brokerage_percent ?? 0;

                    // ✅ FIXED
                    $site_increment = $row->site_ladder_percent ?? 0;

                    $aop = $row->aop_ladder_percent ?? 0;

                    $total = $row->total_brokerage_percent ?? 0;

                    $tooltip = "
                        Base: ".number_format($base,2)." %<br>
                        Site Increment: ".number_format($site_increment,2)." %<br>
                        AOP: ".number_format($aop,2)." %
                    ";

                    return '<span data-bs-toggle="tooltip" title="'.$tooltip.'">
                                '.number_format($total,2).' %
                            </span>';
                })
                //->rawColumns(['total_brokerage_percent'])
                // ->addColumn('sales_manager', function ($row) {
                //     return optional($row->user)->name ?? '-';
                // })

                // ->addColumn('tl', function ($row) {
                //     return optional(optional($row->user)->reportingManager)->name ?? '-';
                // })

                // ->addColumn('sr_tl', function ($row) {
                //     return optional(
                //         optional(optional($row->user)->reportingManager)->reportingManager
                //     )->name ?? '-';
                // })

                // ->addColumn('cluster_head', function ($row) {
                //     return optional(
                //         optional(
                //             optional(optional($row->user)->reportingManager)
                //                 ->reportingManager
                //         )->reportingManager
                //     )->name ?? '-';
                // })
                ->addColumn('team_hierarchy', function ($row) {

                    $salesManager = optional($row->user)->name ?? '-';
                    $tl = optional(optional($row->user)->reportingManager)->name ?? '-';
                    $srTl = optional(optional(optional($row->user)->reportingManager)->reportingManager)->name ?? '-';
                    $clusterHead = optional(
                        optional(
                            optional(optional($row->user)->reportingManager)
                            ->reportingManager
                        )->reportingManager
                    )->name ?? '-';

                    $fullHierarchy = "
                    <strong>SM:</strong> {$salesManager}<br>
                    <strong>TL:</strong> {$tl}<br>
                    <strong>Sr TL:</strong> {$srTl}<br>
                    <strong>CH:</strong> {$clusterHead}
                    ";

                    return '
                    <span 
                        class="badge bg-label-primary team-hover"
                        data-bs-toggle="tooltip"
                        data-bs-html="true"
                        title="'.$fullHierarchy.'"
                    >
                        '.$salesManager.' <i class="bx bx-group"></i>
                    </span>';
                })
                ->addColumn('booking_confirm', function ($row) {

                    return '<select onchange="updateBStatus(this, ' . $row->id . ')">
                        <option value="pending" ' . ($row->booking_confirm == 'pending' ? 'selected' : '') . '>Pending</option>
                        <option value="approved" ' . ($row->booking_confirm == 'approved' ? 'selected' : '') . '>Approved</option>
                        <option value="cancelled" ' . ($row->booking_confirm == 'cancelled' ? 'selected' : '') . '>Cancelled</option>
                    </select>';

                })

                // ->addColumn('registration_confirm', function ($row) {
                //     return '<input type="checkbox"
                //             onchange="updateStatus(this,' . $row->id . ')"
                //             ' . ($row->registration_confirm ? 'checked' : '') . '>';
                // })

                // ->addColumn('invoice_raised', function ($row) {
                //     return '<input type="checkbox"
                //             onchange="updateIStatus(this,' . $row->id . ')"
                //             ' . ($row->invoice_raised ? 'checked' : '') . '>';
                // })
 
                ->addColumn('action', function ($row) {

                    return '
                    <div class="dropdown">
                        <button class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                            <i class="bx bx-dots-vertical-rounded"></i>
                        </button>
                    
                        <div class="dropdown-menu">
                            <a class="dropdown-item" href="' . route('booking.show', $row->id) . '">
                                <i class="bx bx-show me-1"></i> View Booking
                            </a>
                            <a class="dropdown-item" href="' . route('booking.edit', $row->id) . '">
                                <i class="bx bx-edit-alt me-1"></i> Edit
                            </a>

                            <a class="dropdown-item add-payment"
                                data-id="'.$row->id.'"
                                data-agreement="'.$row->agreement_value.'"
                                data-percent="'.$row->total_brokerage_percent.'"
                                data-brokerage="'.$row->final_revenue.'"
                                data-status="'.$row->payment_status.'"
                                data-bs-toggle="modal"
                                data-bs-target="#addPaymentModal">

                                <i class="bx bx-money me-1"></i> Add Payment
                            </a>
                            ' . (auth()->user()->can('booking-delete') ? '
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item text-danger rs-delete-booking" href="javascript:void(0)"
                                data-url="' . route('booking.destroy', $row->id) . '"
                                data-id="' . $row->id . '"
                                data-client="' . e($row->client_name) . '"
                                data-invoiced="' . ((float) $row->total_invoice_amount > 0 ? 1 : 0) . '">
                                <i class="bx bx-trash me-1"></i> Delete
                            </a>' : '') . '
                        </div>
                    </div>';
                })
                ->rawColumns([
                     'team_hierarchy',
                        'payment_status',
                        'booking_confirm',
                        'registration_confirm',
                        'invoice_raised',
                        'total_brokerage_percent',
                        'action'
                ])

                ->make(true);
        }
        $companyBanks = CompanyBankAccount::whereNull('deleted_at')
        ->orderBy('bank_name')
        ->get();
        $developerBillingEntities =
            DeveloperBillingEntity::where('status',1)
            ->orderBy('entity_name')
            ->get();
        // Financial years (April to March) from the first booking to today
        $currentFy = now()->month >= 4 ? now()->year : now()->year - 1;
        $firstDate = Booking::withTrashed()->min('booking_date');
        $firstFy = $currentFy;
        if ($firstDate) {
            $first = \Carbon\Carbon::parse($firstDate);
            $firstFy = min($currentFy, $first->month >= 4 ? $first->year : $first->year - 1);
        }
        $financialYears = range($currentFy, max($firstFy, $currentFy - 30));

         return view('booking.index', compact('companyBanks','developerBillingEntities','financialYears'));
    }

    public function create()
    {
        $developer_name = Developer::all();
        $project_name   = Project::all();

        // Get Business Unit ID where code = KREA
        $businessUnit = BusinessUnit::where('code', 'KREA')->first();

        // Fetch users belonging to that business unit
        $salesManagers = User::where('business_unit_id', $businessUnit->id ?? null)
                            ->get();

        return view('booking.create', compact(
            'developer_name',
            'project_name',
            'salesManagers'
        ));
    }
    public function store(BookingRequest $request, BrokerageCalculationService $service)
    {
        $booking = new Booking();

        // Basic Details
        $booking->booking_date = $request->booking_date;
        $booking->client_name = $request->client_name;
        $booking->client_contact = $request->client_contact;
        $booking->lead_source = $request->lead_source;

        $booking->project_id = $request->project_id;
        $booking->developer_id = $request->developer_id;
        $booking->tower = $request->tower ?? '';
        $booking->wing = $request->wing ?? '';
        $booking->flat_no = $request->flat_no ?? '';
        $booking->configuration = $request->configuration ?? '';

        // Financial
        $booking->booking_amount = $request->booking_amount ?? 0;   
        $booking->agreement_value = $request->agreement_value ?? 0;

        $booking->additional_kicker = $request->additional_kicker ?? 0;
        $booking->passback = $request->passback ?? 0;

        // Registration
        $booking->registration_date = $request->registration_date;
        $booking->remark = $request->remark;
        $booking->sales_user_id = $request->sales_user_id;

        $booking->created_by = auth()->id();

        $booking->save();

        // Recalculate Site Ladder
        $service->recalculateAll($booking->project_id);
        
        // Recalculate Developer AOP
        $service->recalculateDeveloperAop($booking->developer_id);

        return redirect()
            ->route('booking.index')
            ->with('success', 'Booking Added Successfully');
    }

    public function edit($id)
    {
        $booking = Booking::findOrFail($id);

        $developer_name = Developer::all();
        $project_name   = Project::all();
        $salesManagers  = User::all();   // <-- FIXED

        // People who can be picked as TL / Sr. TL / CH on this booking
        $teamOptions = [];
        foreach (['TL' => 'TL', 'Sr. TL' => 'Sr. TL', 'CH' => 'CH'] as $key => $role) {
            $teamOptions[$key] = User::role($role)->orderBy('name')->get(['id', 'name', 'status']);
        }

        return view('booking.edit', compact(
            'booking',
            'developer_name',
            'project_name',
            'salesManagers',
            'teamOptions'
        ));
    }
    public function update(
        BookingRequest $request,
        $id,
        BrokerageCalculationService $service
        ) {
        $booking = Booking::findOrFail($id);
    
        // Store old values before updating
        $oldProjectId   = $booking->project_id;
        $oldDeveloperId = $booking->developer_id;
    
        $booking->update([
            'project_id'         => $request->project_id,
            'developer_id'       => $request->developer_id,
            'client_name'        => $request->client_name,
            'booking_date'       => $request->booking_date,
            'client_contact'     => $request->client_contact,
            'lead_source'        => $request->lead_source,
            'tower'              => $request->tower ?? '',
            'wing'               => $request->wing ?? '',
            'flat_no'            => $request->flat_no ?? '',
            'configuration'      => $request->configuration ?? '',
            'booking_amount'     => $request->booking_amount,
            'agreement_value'    => $request->agreement_value,
            'passback'           => $request->passback,
            'additional_kicker'  => $request->additional_kicker,
            'registration_date'  => $request->registration_date,
            'sales_user_id'      => $request->sales_user_id,
            'remark'             => $request->remark,
        ]);

        // Team at the time of booking: refill from the reporting chain, or keep what was picked by hand.
        if ($request->boolean('team_auto')) {
            $booking->team_source = null; // the model refills it on save
            $booking->save();
        } elseif ($request->hasAny(['tl_user_id', 'sr_tl_user_id', 'ch_user_id'])) {
            $picked = [
                'tl_user_id' => $request->input('tl_user_id') ?: null,
                'sr_tl_user_id' => $request->input('sr_tl_user_id') ?: null,
                'ch_user_id' => $request->input('ch_user_id') ?: null,
            ];
            $current = [
                'tl_user_id' => $booking->tl_user_id,
                'sr_tl_user_id' => $booking->sr_tl_user_id,
                'ch_user_id' => $booking->ch_user_id,
            ];
            if (array_map('intval', $picked) != array_map('intval', $current)) {
                $booking->fill($picked);
                $booking->team_source = 'manual';
                $booking->save();
            }
        }

    
        /*
        |--------------------------------------------------------------------------
        | Recalculate OLD project
        |--------------------------------------------------------------------------
        */
    
        if ($oldProjectId != $booking->project_id) {
            $service->recalculateAll($oldProjectId);
        }
    
        /*
        |--------------------------------------------------------------------------
        | Recalculate NEW project
        |--------------------------------------------------------------------------
        */
    
        $service->recalculateAll($booking->project_id);
    
        /*
        |--------------------------------------------------------------------------
        | Recalculate OLD developer AOP
        |--------------------------------------------------------------------------
        */
    
        if ($oldDeveloperId != $booking->developer_id) {
            $service->recalculateDeveloperAop($oldDeveloperId);
        }
    
        /*
        |--------------------------------------------------------------------------
        | Recalculate NEW developer AOP
        |--------------------------------------------------------------------------
        */
    
        $service->recalculateDeveloperAop($booking->developer_id);
    
        return redirect()
            ->route('booking.index')
            ->with('success', 'Booking Updated Successfully');
    }

    public function downloadPdf($id)
    {
        $booking = Booking::with([
            'project',
            'developer',
            'user.reportingManager.reportingManager.reportingManager',
            'brokeragePayments'
        ])->findOrFail($id);

        // Same rule as the list: sales people only open their own team's bookings.
        $viewer = auth()->user();
        if (! $viewer->hasAnyRole(['Superadmin', 'Super Admin', 'Admin', 'CRM', 'Accounts'])
            && ! in_array($booking->sales_user_id, $this->getAccessibleUserIds($viewer))) {
            abort(403, 'This booking belongs to another team.');
        }

        $pdf = Pdf::loadView('booking.pdf', compact('booking'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('booking-'.$booking->id.'.pdf');
    }
    public function destroy($id, BrokerageCalculationService $service)
    {
        $booking = Booking::findOrFail($id);

        // Same access rule as the list: only bookings this user can see
        $user = auth()->user();
        if (!$user->hasAnyRole(['Super Admin', 'Admin', 'CRM', 'Accounts'])
            && !in_array($booking->sales_user_id, $this->getAccessibleUserIds($user))) {
            abort(403);
        }

        $booking->delete();

        // One booking fewer changes the project's site ladder and the developer's AOP
        if ($booking->project_id) {
            $service->recalculateAll($booking->project_id);
        }
        if ($booking->developer_id) {
            $service->recalculateDeveloperAop($booking->developer_id);
        }

        return redirect()->back()->with('success', 'Booking #' . $booking->id . ' deleted');
    }

    public function show($id)
    {
        $booking = Booking::with([
            'project',
            'developer',
            'user.reportingManager.reportingManager.reportingManager',
            'brokeragePayments'
        ])->findOrFail($id);
        $timeline = BookingBrokeragePayment::where('booking_id', $booking->id)
            ->orderBy('invoice_date')
            ->get();
        $payments = $booking->brokeragePayments;
        return view('booking.show', compact('booking', 'timeline', 'payments'));
    }

    public function sendBookingMail($id)
    {
        // The old version mailed the whole booking page to a fixed test address. Not linked
        // from any screen; switched off until booking emails get a proper template.
        return redirect()->route('booking.index')->with('error', 'Booking emails are not set up yet.');
    }

    public function updateStatus(Request $request)
    {
        $bookingId = $request->id;
        $registration_confirm = $request->registration_confirm;

        Booking::where('id', $bookingId)->update(['registration_confirm' => $registration_confirm]);

        return response()->json(['message' => 'The booking status updated successfully']);
    }
    public function updateIStatus(Request $request)
    {
        $bookingId = $request->id;
        $invoice_raised = $request->invoice_raised;

        Booking::where('id', $bookingId)->update(['invoice_raised' => $invoice_raised]);

        return response()->json(['message' => 'The invoice status updated successfully']);
    }
    public function updateBStatus(Request $request)
    {
        $booking = Booking::findOrFail($request->id);

        $booking->booking_confirm = $request->booking_confirm;
        $booking->save();

        if ($request->booking_confirm === 'approved') {
        
            // Recalculate Site Ladder
            app(\App\Services\BrokerageCalculationService::class)
                ->recalculateAll($booking->project_id);
        
            // Recalculate Developer AOP
            app(\App\Services\BrokerageCalculationService::class)
                ->recalculateDeveloperAop($booking->developer_id);
        
        } else {
        
            $this->resetBrokerage($booking);
        
            // Recalculate Site Ladder
            app(\App\Services\BrokerageCalculationService::class)
                ->recalculateAll($booking->project_id);
        
            // Recalculate Developer AOP
            app(\App\Services\BrokerageCalculationService::class)
                ->recalculateDeveloperAop($booking->developer_id);
        }

        return response()->json([
            'message' => 'Booking status updated successfully'
        ]);
    }
    private function resetBrokerage($booking)
    {
        $booking->base_brokerage_percent = 0;
        $booking->site_ladder_percent = 0;
        $booking->aop_ladder_percent = 0;
        $booking->total_brokerage_percent = 0;
        $booking->current_effective_amount = 0;
        $booking->final_revenue = 0;
        $booking->amount_receivable = 0;
        $booking->tds_amount = 0;

        $booking->save();
    }

    public function projects()
    {
        return Project::select('id','name')
            ->orderBy('name')
            ->get();
    }

    public function developers()
    {
        return Developer::select('id','name')
            ->orderBy('name')
            ->get();
    }

    public function usersByRole(Request $request)
    {
        $roleNameMap = [
            'fos'  => 'FOS',
            'tl'   => 'TL',
            'srtl' => 'Sr. TL',
            'ch'   => 'CH',
        ];

        $roleName = $roleNameMap[$request->role] ?? null;

        if (!$roleName) {
            return response()->json([]);
        }

        return User::role($roleName)
            ->select('id','name')
            ->orderBy('name')
            ->get();
    }
    public function usersByHierarchy(Request $request)
    {
        $query = User::query();

        /*
        |-----------------------------------------
        | BASE FILTER BY ROLE
        |-----------------------------------------
        */
        if ($request->role_id) {
            $query->where('role_id', $request->role_id);
        }

        /*
        |-----------------------------------------
        | CASCADING FILTER
        |-----------------------------------------
        */

        if ($request->ch_id) {

            $query->where('reporting_manager_id', $request->ch_id);
        }

        if ($request->srtl_id) {

            $query->where('reporting_manager_id', $request->srtl_id);
        }

        if ($request->tl_id) {

            $query->where('reporting_manager_id', $request->tl_id);
        }

        return $query->select('id','name','role_id')->orderBy('name')->get();
    }
    /**
     * Bookings this user may see, with the list filters applied.
     * Used by the list and by Export Excel so both show the same bookings.
     */
    private function bookingListQuery(Request $request)
    {
        $user = auth()->user();

        // Deleted bookings are left out of the list and the export
        $query = Booking::query()
            ->with([
                'project',
                'developer',
                'user.reportingManager.reportingManager.reportingManager'
            ])
            ->select('bookings.*');

        // ✅ FULL ACCESS ROLES
        if (!$user->hasAnyRole(['Super Admin', 'Admin', 'CRM', 'Accounts'])) {

            $accessibleUserIds = $this->getAccessibleUserIds($user);

            $query->whereIn('sales_user_id', $accessibleUserIds);
        }


        /*
        |--------------------------------------------------------------------------
        | Filters
        |--------------------------------------------------------------------------
        */

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        if ($request->filled('developer_id')) {
            $query->where('developer_id', $request->developer_id);
        }
        /*
        |--------------------------------------------------------------------------
        | Team Filters
        |--------------------------------------------------------------------------
        */

        if ($request->filled('fos_id')) {

            $query->where('sales_user_id', $request->fos_id);
        }

        if ($request->filled('tl_id')) {

            $query->whereHas('user', function ($q) use ($request) {

                $q->where('reporting_manager_id', $request->tl_id);
            });
        }

        if ($request->filled('srtl_id')) {

            $query->whereHas('user.reportingManager', function ($q) use ($request) {

                $q->where('reporting_manager_id', $request->srtl_id);
            });
        }

        if ($request->filled('ch_id')) {

            $query->whereHas(
                'user.reportingManager.reportingManager',
                function ($q) use ($request) {

                    $q->where('reporting_manager_id', $request->ch_id);
                }
            );
        }
        if ($request->filled('lead_source')) {

            $query->where(
                'lead_source',
                'like',
                '%'.$request->lead_source.'%'
            );
        }
        if ($request->filled('booking_status')) {
            $query->where('booking_confirm', $request->booking_status);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('booking_from')) {
            $query->whereDate(
                'booking_date',
                '>=',
                $request->booking_from
            );
        }

        if ($request->filled('booking_to')) {
            $query->whereDate(
                'booking_date',
                '<=',
                $request->booking_to
            );
        }
        // Financial year (April to March), e.g. 2025 = FY 2025-26
        if ($request->filled('financial_year')
            && preg_match('/^\d{4}$/', (string) $request->financial_year)) {
            $fyStart = (int) $request->financial_year;
            $query->whereDate('booking_date', '>=', $fyStart . '-04-01')
                ->whereDate('booking_date', '<=', ($fyStart + 1) . '-03-31');
        }

        if ($request->filled('agreement_min')) {

            $query->where(
                'agreement_value',
                '>=',
                $request->agreement_min
            );
        }

        if ($request->filled('agreement_max')) {

            $query->where(
                'agreement_value',
                '<=',
                $request->agreement_max
            );
        }

        return $query;
    }

    /**
     * Search box on the bookings list. Projects and developers are looked
     * up once by name instead of per booking, which keeps search fast.
     */
    private function applyBookingSearch($query, $search)
    {
        $search = trim((string) $search);
        if ($search === '') {
            return;
        }
        $like = '%' . $search . '%';

        $projectIds = Project::where('name', 'like', $like)->pluck('id');
        $developerIds = Developer::where('name', 'like', $like)->pluck('id');

        $query->where(function ($q) use ($search, $like, $projectIds, $developerIds) {
            $q->where('bookings.client_name', 'like', $like)
                ->orWhere('bookings.client_contact', 'like', $like)
                ->orWhere('bookings.lead_source', 'like', $like);

            if (ctype_digit($search)) {
                $q->orWhere('bookings.id', (int) $search);
            }
            if ($projectIds->isNotEmpty()) {
                $q->orWhereIn('bookings.project_id', $projectIds);
            }
            if ($developerIds->isNotEmpty()) {
                $q->orWhereIn('bookings.developer_id', $developerIds);
            }
        });
    }

    /**
     * Export Excel: the bookings matching the list's filters and search.
     * "All years" gives a summary sheet plus one sheet per financial year.
     */
    public function export(Request $request)
    {
        $query = $this->bookingListQuery($request)
            ->with(['project', 'developer', 'user.reportingManager.reportingManager.reportingManager']);
        $this->applyBookingSearch($query, $request->input('search'));

        $bookings = $query->orderBy('booking_date')->orderBy('bookings.id')->get();

        $fy = $request->filled('financial_year') && preg_match('/^\d{4}$/', (string) $request->financial_year)
            ? (int) $request->financial_year
            : null;
        $name = $fy ? 'bookings-FY-' . $fy . '-' . substr((string) ($fy + 1), -2) : 'bookings-all-years';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\BookingsExport($bookings),
            $name . '-' . now()->format('Y-m-d') . '.xlsx'
        );
    }
} 
