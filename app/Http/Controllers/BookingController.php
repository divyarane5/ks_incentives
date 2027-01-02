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
                    $increment = $row->site_ladder_percent ?? 0; // stored as the increment over base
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

                    return '<span data-bs-toggle="tooltip" data-bs-html="true" title="'.e($tooltip).'">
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
                    // The team saved on the booking (at the time of booking); else today's reporting line.
                    $fos = $row->user;
                    $saved = $row->tl_user_id || $row->sr_tl_user_id || $row->ch_user_id;
                    $tl = $saved ? $row->teamLeader : optional($fos)->reportingManager;
                    $srTl = $saved ? $row->seniorTeamLeader : optional(optional($fos)->reportingManager)->reportingManager;
                    $ch = $saved ? $row->clusterHead : optional(optional(optional($fos)->reportingManager)->reportingManager)->reportingManager;
                    $name = fn ($u) => e(optional($u)->name ?? '-');

                    $fullHierarchy = e('<strong>FOS:</strong> ' . $name($fos) . '<br><strong>TL:</strong> ' . $name($tl)
                        . '<br><strong>Sr TL:</strong> ' . $name($srTl) . '<br><strong>CH:</strong> ' . $name($ch));

                    return '<span class="badge bg-label-primary team-hover" data-bs-toggle="tooltip" data-bs-html="true" title="' . $fullHierarchy . '">'
                        . $name($fos) . ' <i class="bx bx-group"></i></span>';
                })
                ->addColumn('booking_confirm', function ($row) {
                    $labels = ['pending' => 'Pending', 'approved' => 'Approved', 'cancelled' => 'Cancelled'];
                    if (! auth()->user()->can('booking-status-update')) {
                        $colour = ['approved' => 'success', 'pending' => 'warning', 'cancelled' => 'danger'][$row->booking_confirm] ?? 'secondary';

                        return '<span class="badge bg-' . $colour . '">' . ($labels[$row->booking_confirm] ?? '-') . '</span>';
                    }
                    $html = '<select onchange="updateBStatus(this, ' . (int) $row->id . ')" data-old="' . e($row->booking_confirm) . '" aria-label="Booking status">';
                    foreach ($labels as $value => $label) {
                        $html .= '<option value="' . $value . '"' . ($row->booking_confirm == $value ? ' selected' : '') . '>' . $label . '</option>';
                    }

                    return $html . '</select>';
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
                    $user = auth()->user();
                    $items = '<a class="dropdown-item" href="' . route('booking.show', $row->id) . '"><i class="bx bx-show me-1"></i> View Booking</a>';
                    if ($user->can('booking-edit')) {
                        $items .= '<a class="dropdown-item" href="' . route('booking.edit', $row->id) . '"><i class="bx bx-edit-alt me-1"></i> Edit</a>';
                    }
                    if ($user->can('payment-create') || $user->can('payment-view')) {
                        $items .= '<a class="dropdown-item add-payment" href="javascript:void(0)"
                                data-id="' . $row->id . '"
                                data-developer="' . (int) $row->developer_id . '"
                                data-agreement="' . $row->agreement_value . '"
                                data-percent="' . $row->total_brokerage_percent . '"
                                data-brokerage="' . $row->final_revenue . '"
                                data-status="' . e($row->payment_status) . '">
                                <i class="bx bx-money me-1"></i> ' . ($user->can('payment-create') ? 'Invoices &amp; payments' : 'View invoices') . '</a>';
                    }
                    if ($user->can('booking-delete')) {
                        $items .= '<div class="dropdown-divider"></div>
                            <a class="dropdown-item text-danger rs-delete-booking" href="javascript:void(0)"
                                data-url="' . route('booking.destroy', $row->id) . '"
                                data-id="' . $row->id . '"
                                data-client="' . e($row->client_name) . '"
                                data-invoiced="' . ((float) $row->total_invoice_amount > 0 ? 1 : 0) . '">
                                <i class="bx bx-trash me-1"></i> Delete
                            </a>';
                    }

                    return '<div class="dropdown">
                        <button class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown" aria-label="Actions">
                            <i class="bx bx-dots-vertical-rounded"></i>
                        </button>
                        <div class="dropdown-menu">' . $items . '</div>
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
        $companyBanks = CompanyBankAccount::query()
        ->orderBy('bank_name')
        ->get();
        $developerBillingEntities =
            DeveloperBillingEntity::where('status',1)
            ->orderBy('entity_name')
            ->get();
        // Financial years (April to March) that have at least one booking, newest first
        // (same as Brokerage payments: years with nothing are not shown).
        $financialYears = Booking::whereNotNull('booking_date')
            ->where('booking_date', '>=', '2000-01-01')
            ->selectRaw('DISTINCT IF(MONTH(booking_date) >= 4, YEAR(booking_date), YEAR(booking_date) - 1) AS fy')
            ->pluck('fy')
            ->map(fn ($y) => (int) $y)
            ->sortDesc()
            ->values()
            ->all();
        // Opens on the current year when it has bookings, else the latest year that has some
        $currentFy = now()->month >= 4 ? now()->year : now()->year - 1;
        $defaultFy = in_array($currentFy, $financialYears, true) ? $currentFy : ($financialYears[0] ?? '');

         return view('booking.index', compact('companyBanks','developerBillingEntities','financialYears','defaultFy'));
    }

    /** Lists the booking form needs: developers, projects (with their developer) and sales people. */
    private function formData(?Booking $booking = null): array
    {
        $developers = Developer::orderBy('name')->get(['id', 'name']);
        $projects = Project::orderBy('name')->get(['id', 'name', 'developer_id', 'base_brokerage_percent']);

        // Sales people: active first, then people who have left (old bookings may still be theirs).
        $salesManagers = User::orderByRaw("CASE WHEN status = 'Exited' THEN 1 ELSE 0 END")
            ->orderBy('name')
            ->get(['id', 'name', 'status']);

        return [
            'developer_name' => $developers,
            'project_name' => $projects,
            'salesManagers' => $salesManagers,
        ];
    }

    public function create()
    {
        return view('booking.create', $this->formData());
    }

    public function store(BookingRequest $request)
    {
        $booking = DB::transaction(function () use ($request) {
            [$developerId, $projectId] = $this->resolveDeveloperAndProject($request);

            $booking = new Booking();
            $booking->fill($this->bookingFields($request));
            $booking->developer_id = $developerId;
            $booking->project_id = $projectId;
            $booking->created_by = auth()->id();
            $booking->save(); // the model re-runs the site ladder and AOP

            return $booking;
        });

        return redirect()
            ->route('booking.index')
            ->with('success', 'Booking #' . $booking->id . ' added');
    }

    /**
     * Developer and project for a new booking: picked from the lists, or typed in as new ones.
     * A new developer is saved to developers, a new project (with its developer and base %) to projects.
     */
    private function resolveDeveloperAndProject(BookingRequest $request): array
    {
        $developerId = $request->input('developer_id') ?: null;
        $projectId = $request->input('project_id') ?: null;

        $newDeveloper = $request->input('new_developer_name');
        if (! $developerId && $newDeveloper) {
            // Same name already there (any case): use it instead of making a copy.
            $developer = Developer::whereRaw('LOWER(name) = ?', [mb_strtolower($newDeveloper)])->first()
                ?: Developer::create(['name' => $newDeveloper]);
            $developerId = $developer->id;
        }

        $newProject = $request->input('new_project_name');
        if (! $projectId && $newProject) {
            if (! $developerId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'developer_id' => 'Pick or add the developer of the new project.',
                ]);
            }
            $existing = Project::withTrashed()->whereRaw('LOWER(name) = ?', [mb_strtolower($newProject)])->first();
            if ($existing && ! $existing->trashed() && (int) $existing->developer_id === (int) $developerId) {
                $projectId = $existing->id;
            } elseif ($existing) {
                $owner = optional(Developer::withTrashed()->find($existing->developer_id))->name ?? 'another developer';
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'new_project_name' => $existing->trashed()
                        ? 'A deleted project is already called "' . $existing->name . '". Use another name, or ask an admin to bring it back.'
                        : 'A project called "' . $existing->name . '" already exists under ' . $owner . '. Pick it from the Project list.',
                ]);
            } else {
                $projectId = Project::create([
                    'name' => $newProject,
                    'developer_id' => $developerId,
                    'base_brokerage_percent' => $request->input('new_project_base_percent') ?? 0,
                    'rera_number' => $request->input('new_project_rera'),
                ])->id;
            }
        }

        $this->checkProjectDeveloper($projectId, $developerId);

        return [$developerId, $projectId];
    }

    /** A project belongs to one developer; stop a booking pairing it with another. */
    private function checkProjectDeveloper($projectId, $developerId): void
    {
        $project = Project::find($projectId);
        if ($project && $project->developer_id && (int) $project->developer_id !== (int) $developerId) {
            $owner = optional(Developer::find($project->developer_id))->name ?? 'another developer';
            throw \Illuminate\Validation\ValidationException::withMessages([
                'project_id' => $project->name . ' belongs to ' . $owner . '. Pick that developer, or another project.',
            ]);
        }
    }

    /** Booking fields from the form (empty money fields count as 0). */
    private function bookingFields(BookingRequest $request): array
    {
        return [
            'booking_date' => $request->booking_date,
            'client_name' => trim($request->client_name),
            'client_contact' => $request->client_contact,
            'lead_source' => $request->lead_source,
            'tower' => $request->tower ?? '',
            'wing' => $request->wing ?? '',
            'flat_no' => $request->flat_no ?? '',
            'configuration' => $request->configuration ?? '',
            'booking_amount' => $request->booking_amount ?? 0,
            'agreement_value' => $request->agreement_value ?? 0,
            'additional_kicker' => $request->additional_kicker ?? 0,
            'passback' => $request->passback ?? 0,
            'registration_date' => $request->registration_date,
            'sales_user_id' => $request->sales_user_id,
            'remark' => $request->remark,
        ];
    }

    public function edit($id)
    {
        $booking = Booking::findOrFail($id);
        $this->authorizeBookingAccess($booking);

        // People who can be picked as TL / Sr. TL / CH on this booking
        $teamOptions = [];
        foreach (['TL' => 'TL', 'Sr. TL' => 'Sr. TL', 'CH' => 'CH'] as $key => $role) {
            $teamOptions[$key] = User::whereHas('roles', fn ($q) => $q->where('name', $role))->orderBy('name')->get(['id', 'name', 'status']);
        }

        return view('booking.edit', array_merge($this->formData($booking), compact('booking', 'teamOptions')));
    }

    public function update(BookingRequest $request, $id)
    {
        $booking = Booking::findOrFail($id);
        $this->authorizeBookingAccess($booking);

        // Old bookings may pair a project with another developer; only check when either is changed.
        if ((int) $request->project_id !== (int) $booking->project_id
            || (int) $request->developer_id !== (int) $booking->developer_id) {
            $this->checkProjectDeveloper($request->project_id, $request->developer_id);
        }

        $fields = $this->bookingFields($request);
        $fields['project_id'] = $request->project_id;
        $fields['developer_id'] = $request->developer_id;
        $booking->update($fields); // the model re-runs brokerage when value, date, project, kicker or passback change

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

        // Brokerage may have changed: refresh what is pending and the Completed / Partial status.
        app(\App\Services\BookingPaymentSummary::class)->refresh($booking->id);

        return redirect()
            ->route('booking.index')
            ->with('success', 'Booking #' . $booking->id . ' updated');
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
        $this->authorizeBookingAccess($booking);

        $pdf = Pdf::loadView('booking.pdf', compact('booking'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('booking-'.$booking->id.'.pdf');
    }

    public function destroy($id)
    {
        $booking = Booking::findOrFail($id);

        // Same access rule as the list: only bookings this user can see
        $this->authorizeBookingAccess($booking);

        $booking->delete(); // the model re-runs the project's site ladder and the developer's AOP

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
        $this->authorizeBookingAccess($booking);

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
        $request->validate(['id' => 'required|integer', 'registration_confirm' => 'required|boolean']);
        $booking = Booking::findOrFail($request->id);
        $this->authorizeBookingAccess($booking);
        $booking->update(['registration_confirm' => $request->boolean('registration_confirm')]);

        return response()->json(['message' => 'The booking status updated successfully']);
    }
    public function updateIStatus(Request $request)
    {
        $request->validate(['id' => 'required|integer', 'invoice_raised' => 'required|boolean']);
        $booking = Booking::findOrFail($request->id);
        $this->authorizeBookingAccess($booking);
        $booking->update(['invoice_raised' => $request->boolean('invoice_raised')]);

        return response()->json(['message' => 'The invoice status updated successfully']);
    }
    public function updateBStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'booking_confirm' => 'required|in:pending,approved,cancelled',
        ]);
        $booking = Booking::findOrFail($request->id);
        $this->authorizeBookingAccess($booking);

        if ($booking->booking_confirm === $request->booking_confirm) {
            return response()->json(['message' => 'No change']);
        }

        // Only approved bookings earn brokerage: clear it first when a booking is set to pending or cancelled.
        if ($request->booking_confirm !== 'approved') {
            $this->resetBrokerage($booking);
        }

        $booking->booking_confirm = $request->booking_confirm;
        $booking->save(); // the model re-runs the site ladder and AOP for the project and developer

        app(\App\Services\BookingPaymentSummary::class)->refresh($booking->id);

        return response()->json([
            'message' => 'Booking #' . $booking->id . ' is now ' . ucfirst($request->booking_confirm)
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

        $booking->saveQuietly();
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

        return User::whereHas('roles', fn ($q) => $q->where('name', $roleName))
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
                'user.reportingManager.reportingManager.reportingManager',
                'teamLeader', 'seniorTeamLeader', 'clusterHead',
            ])
            ->select('bookings.*');

        // ✅ FULL ACCESS ROLES
        if (!$user->hasAnyRole(self::bookingFullAccessRoles())) {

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

        // TL / Sr TL / CH: the team saved on the booking; bookings with no saved team use today's reporting line.
        $noSavedTeam = fn ($q) => $q->whereNull('bookings.tl_user_id')->whereNull('bookings.sr_tl_user_id')->whereNull('bookings.ch_user_id');

        if ($request->filled('tl_id')) {
            $id = (int) $request->tl_id;
            $query->where(function ($q) use ($id, $noSavedTeam) {
                $q->where('bookings.tl_user_id', $id)
                    ->orWhere(fn ($w) => $noSavedTeam($w)->whereHas('user', fn ($u) => $u->where('reporting_manager_id', $id)));
            });
        }

        if ($request->filled('srtl_id')) {
            $id = (int) $request->srtl_id;
            $query->where(function ($q) use ($id, $noSavedTeam) {
                $q->where('bookings.sr_tl_user_id', $id)
                    ->orWhere(fn ($w) => $noSavedTeam($w)->whereHas('user.reportingManager', fn ($u) => $u->where('reporting_manager_id', $id)));
            });
        }

        if ($request->filled('ch_id')) {
            $id = (int) $request->ch_id;
            $query->where(function ($q) use ($id, $noSavedTeam) {
                $q->where('bookings.ch_user_id', $id)
                    ->orWhere(fn ($w) => $noSavedTeam($w)->whereHas('user.reportingManager.reportingManager', fn ($u) => $u->where('reporting_manager_id', $id)));
            });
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
