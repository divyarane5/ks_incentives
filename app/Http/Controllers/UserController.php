<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserProfileRequest;
use App\Http\Requests\UserRequest;
use App\Imports\ImportUser;
use App\Imports\UpdateUserReporting;
use App\Interfaces\UserRepositoryInterface;
use App\Models\Department;
use App\Models\BusinessUnit;
use App\Models\Designation;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;
use DB;
use DataTables;
use App\Helpers\ExcelSanitizer;

class UserController extends Controller
{
    private $userRepository;

    public function __construct(UserRepositoryInterface $userRepository)
    {
        $this->middleware('permission:user-view', ['only' => ['index']]);
        $this->middleware('permission:user-create', ['only' => ['create','store']]);
        $this->middleware('permission:user-edit', ['only' => ['edit','update','resetPassword']]);
        $this->middleware('permission:user-delete', ['only' => ['destroy']]);
        $this->middleware('permission:user-org-tree-view')->only(['orgTree']);
        $this->middleware('permission:user-import')->only(['importUser','showImportForm']);
        $this->userRepository = $userRepository;
    }

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $filters = array_filter($request->only([
                'department_id',
                'designation_id',
                'role_id',
                'status',
                'employment_status',
                'business_unit_id',
                'reporting_manager_id',
                'joined_recent'
            ]));

            $users = $this->userRepository->getUsers($filters);

            return DataTables::of($users)
                // One "person" cell: photo, name, designation, code and a tap-to-call number (used on phones too).
                ->addColumn('person', function ($row) {
                    $fmt = \App\Support\PeopleFormat::class;
                    $name = trim($row->first_name.' '.$row->last_name) ?: $row->name;
                    $avatar = $row->photo
                        ? '<img class="ul-av" src="'.e(asset('storage/'.$row->photo)).'" alt="">'
                        : '<span class="ul-av ul-ini">'.e($fmt::initials($name)).'</span>';
                    $phone = $row->official_contact ?: $row->personal_contact;
                    $intl = $fmt::intlPhone($phone);
                    $sub = e($row->designation->name ?? 'No designation').($row->employee_code ? ' · '.e($row->employee_code) : '');
                    $meta = e(trim(($row->department->name ?? '').(($row->department->name ?? null) && ($row->location->name ?? null) ? ' · ' : '').($row->location->name ?? '')));
                    $cls = ['Active' => 'ok', 'Exited' => 'bad'][$row->status] ?? 'warn';
                    $chips = '<span class="kp-chip '.$cls.'">'.e($row->status ?: '—').'</span>';
                    if (strtolower((string) $row->employment_status) === 'probation') {
                        $chips .= ' <span class="kp-chip warn">Probation</span>';
                    }

                    return '<div class="ul-person">'.$avatar.'<div class="ul-txt">'
                        .'<a class="ul-name" href="'.route('users.show', $row->id).'">'.e($name).'</a>'
                        .'<div class="ul-sub">'.$sub.'</div>'
                        .($meta !== '' ? '<div class="ul-meta">'.$meta.'</div>' : '')
                        .'<div class="ul-chips">'.$chips.'</div>'
                        .'</div>'
                        .($intl ? '<a class="ul-call" href="tel:+'.$intl.'" title="Call '.e($phone).'"><i class="bx bx-phone"></i></a>' : '')
                        .'</div>';
                })
                ->addColumn('status_badge', function ($row) {
                    $cls = ['Active' => 'bg-label-success', 'Exited' => 'bg-label-secondary', 'Inactive' => 'bg-label-warning'][$row->status] ?? 'bg-label-secondary';
                    return '<span class="badge '.$cls.'">'.e($row->status ?: '-').'</span>';
                })
                ->addColumn('role', function ($row) {
                        // If Spatie roles exist, display them
                        if ($row->roles && $row->roles->count()) {
                            return $row->roles->pluck('name')->join(', ');
                        }

                        // Else fallback to role_id column (for legacy data)
                        if ($row->role_id) {
                            return \Spatie\Permission\Models\Role::find($row->role_id)->name ?? '';
                        }

                        return '';
                    })
                ->addColumn('designation', function($row) {
                    return $row->designation->name ?? '';
                })
                ->addColumn('department', function($row) {
                    return $row->department->name ?? '';
                })
                ->addColumn('location', function($row) {
                    return $row->location->name ?? '';
                })
                ->addColumn('action', function ($row) {
                    $slug = Str::slug(trim($row->first_name.' '.$row->last_name));
                    $actions = '<a class="dropdown-item" href="'.route('users.show', $row->id).'">
                                    <i class="bx bx-show me-1"></i> View
                                </a>';
                    if ($slug !== '') {
                        $actions .= '<a class="dropdown-item" target="_blank" href="'.route('users.card', $slug).'">
                                    <i class="bx bx-show me-1"></i> Card
                                </a>';
                    }
                    if (auth()->user()->can('user-edit')) {
                        $actions .= '<a class="dropdown-item" href="'.route('users.edit', $row->id).'">
                                        <i class="bx bx-edit-alt me-1"></i> Edit
                                    </a>';
                    }

                    if (auth()->user()->can('user-delete')) {
                        $actions .= '<button class="dropdown-item" type="button" onclick="deleteUser('.$row->id.')">
                                        <i class="bx bx-trash me-1"></i> Delete
                                    </button>
                                    <form id="delete-form-'.$row->id.'" action="'.route('users.destroy', $row->id).'" method="POST" class="d-none">'
                                    .csrf_field()
                                    .method_field('DELETE').'
                                    </form>';
                    }

                    // if (auth()->user()->can('configuration-view')) {
                    //     $actions .= '<a class="dropdown-item" href="'.route('indent_configuration.index').'?user_id='.$row->id.'">
                    //                     <i class="bx bx-list-ul me-1"></i> Indent Configuration
                    //                 </a>';
                    // }
                    // ✅ NEW: Add Salary / View Salary
                    if(auth()->user()->can('user-salary-view')) {
                        $actions .= '<a class="dropdown-item" href="'.route('users.salary.index', $row->id).'">
                            <i class="bx bx-wallet me-1"></i> Salary
                        </a>';
                    }
                    return '<div class="dropdown">
                                <button type="button" class="btn p-0 dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                                    <i class="bx bx-dots-vertical-rounded"></i>
                                </button>
                                <div class="dropdown-menu">'.$actions.'</div>
                            </div>';
                })
                ->rawColumns(['action', 'status_badge', 'person'])
                ->make(true);
        }
        // Only people who actually have someone reporting to them.
        $reportingUsers = User::whereIn('id', User::whereNotNull('reporting_manager_id')->select('reporting_manager_id'))
            ->orderByRaw("status = 'Active' desc")->orderBy('name')
            ->get(['id', 'name', 'employee_code', 'status']);
        $locations = Location::select(['id', 'name'])->orderBy('name')->get();
        $departments = Department::select(['id', 'name'])->orderBy('name')->get();
        $designations = Designation::select(['id', 'name'])->orderBy('name')->get();
        $roles = Role::select(['id', 'name'])->orderBy('name')->get();
        $businessUnits = BusinessUnit::where('status', 1)->pluck('name', 'id');
        // Head-count tiles at the top of the list.
        $counts = [
            'all' => User::count(),
            'active' => User::where('status', 'Active')->count(),
            'probation' => User::where('status', 'Active')->where('employment_status', 'probation')->count(),
            'joined' => User::where('status', 'Active')->where('joining_date', '>=', now()->startOfMonth()->subMonths(2))->count(),
            'exited' => User::where('status', 'Exited')->count(),
            'inactive' => User::where('status', 'Inactive')->count(),
        ];
        return view('users.index', compact('locations', 'departments', 'designations', 'roles','businessUnits','reportingUsers','counts'));
    }



    public function create()
    {
        $locations = Location::select(['id', 'name'])->orderBy('name')->get();
        $departments = Department::select(['id', 'name'])->orderBy('name')->get();
        $designations = Designation::select(['id', 'name'])->orderBy('name')->get();
        $reportingUsers = User::select(['id', 'name'])->where('status', 'Active')->orderBy('name')->get();
        $roles = Role::select(['id', 'name'])->orderBy('name')->get();
        $businessUnits = BusinessUnit::where('status', 1)->pluck('name', 'id');
        // Next free employee code in the most common pattern (e.g. KRE123 -> KRE124), as a suggestion.
        $suggestedCode = null;
        $parsed = User::whereNotNull('employee_code')->pluck('employee_code')
            ->map(fn ($c) => preg_match('/^([A-Z]+)(\d+)$/', strtoupper(trim($c)), $m) ? ['p' => $m[1], 'd' => $m[2]] : null)->filter();
        if ($parsed->count()) {
            $prefix = $parsed->countBy('p')->sortDesc()->keys()->first();
            $same = $parsed->where('p', $prefix);
            $suggestedCode = $prefix.str_pad((string) ($same->max(fn ($x) => (int) $x['d']) + 1), $same->max(fn ($x) => strlen($x['d'])), '0', STR_PAD_LEFT);
        }
        // "Make employee" from an approved candidate: fill the form from their joining form.
        [$prefill, $candidate] = $this->prefillFromCandidate(request('candidate'), $designations);
        if ($suggestedCode && empty($prefill['employee_code'])) {
            $prefill['employee_code'] = $suggestedCode;
        }

        return view('users.create', compact('locations', 'departments', 'designations', 'reportingUsers', 'roles', 'businessUnits', 'suggestedCode', 'prefill', 'candidate'));
    }

    /** Joining-form answers mapped to the employee form. */
    private function prefillFromCandidate($candidateId, $designations): array
    {
        if (! $candidateId) {
            return [[], null];
        }
        $candidate = \App\Models\Candidate::find((int) $candidateId);
        if (! $candidate) {
            return [[], null];
        }
        $f = \App\Models\JoiningForm::where('candidate_id', $candidate->id)->latest()->first();
        $designation = $designations->first(fn ($d) => strcasecmp(trim($d->name), trim((string) ($f->designation ?? $candidate->designation))) === 0);
        $gender = $f?->gender ? ucfirst(strtolower($f->gender)) : null;

        $prefill = array_filter([
            'first_name' => $f->first_name ?? $candidate->name,
            'middle_name' => $f->middle_name ?? null,
            'last_name' => $f->last_name ?? null,
            'gender' => in_array($gender, ['Male', 'Female'], true) ? $gender : null,
            'dob' => $f->dob ?? null,
            'entity' => $candidate->entity,
            'personal_contact' => $f->mobile ?? $candidate->phone,
            'personal_email' => $f->email ?? $candidate->email,
            'designation_id' => $designation?->id,
            'joining_date' => $f->joining_date ?? $candidate->joining_date,
            'pan_no' => $f ? strtoupper((string) $f->pan_number) : null,
            'aadhar_no' => $f->aadhar_number ?? null,
            'bank_name' => $f->bank_name ?? null,
            'bank_branch_name' => $f->branch_name ?? null,
            'bank_account_number' => $f->account_number ?? null,
            'ifsc_code' => $f ? strtoupper((string) $f->ifsc) : null,
            'blood_group' => $f->blood_group ?? null,
            'marital_status' => $f->marital_status ?? null,
            'communication_address' => $f->present_address ?? null,
            'permanent_address' => $f->permanent_address ?? null,
            'emergency_contact_name' => $f->emergency_contact_name ?? null,
            'emergency_contact_relationship' => $f->emergency_contact_relation ?? null,
            'emergency_contact_number' => $f->emergency_contact_number ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        return [$prefill, $candidate];
    }

   public function store(Request $request)
    {
        // ✅ Validate using custom helper
        $errors = validateUserForm($request);
        if ($roleProblem = $this->roleProblem($request->input('role_id'))) {
            $errors['role_id'] = $roleProblem;
        }
        if (!empty($errors)) {
            return redirect()->back()->withErrors($errors)->withInput();
        }
        $request->validate(self::uploadRules(), self::uploadMessages());
        $tempPassword = \App\Support\AccountAccess::newEmployeePassword();

        $newUser = DB::transaction(function() use ($request, $tempPassword) {

            // -------------------------
            // Handle file uploads
            // -------------------------
            $photoPath = $request->hasFile('photo') ? $request->file('photo')->store('user_photos', 'public') : null;
            $offerLetterPath = $request->hasFile('offer_letter_file') ? $request->file('offer_letter_file')->store('user_documents', 'public') : null;
            $joiningLetterPath = $request->hasFile('joining_letter_file') ? $request->file('joining_letter_file')->store('user_documents', 'public') : null;

            $previousDocs = [];
            if ($request->hasFile('previous_documents')) {
                foreach ($request->file('previous_documents') as $file) {
                    $previousDocs[] = $file->store('user_documents', 'public');
                }
            }

            // -------------------------
            // Calculate salary components
            // -------------------------
            $pay = \App\Support\SalaryBreakup::make((float) ($request->annual_ctc ?? 0), (int) $request->pf_status === 1, $request->gender);

            // -------------------------
            // Create User
            // -------------------------
            $user = new \App\Models\User();
            $user->employee_code = $request->employee_code;
            $user->entity = $request->entity;
            $user->title = $request->title;
            $user->first_name = $request->first_name;
            $user->middle_name = $request->middle_name;
            $user->last_name = $request->last_name;
            $user->name = trim($request->title.' '.$request->first_name.' '.$request->middle_name.' '.$request->last_name);
            $user->gender = $request->gender;
            $user->photo = $photoPath;
            $user->status = $request->status ?? 'Active';

            // Business unit
            $user->business_unit_id = $request->business_unit_id ?: null;

            // Contact info
            $user->official_contact = $request->official_contact;
            $user->personal_contact = $request->personal_contact;
            $user->official_email = $request->official_email;
            $user->personal_email = $request->personal_email;
            $user->email = $request->official_email; // login email

            // Employment details
            $user->department_id = $request->department_id;
            $user->designation_id = $request->designation_id;
            $user->role_id = $request->role_id;
            $user->reporting_manager_id = $request->reporting_manager_id;
            $user->location_handled = $request->location_handled;
            $user->work_location_id = $request->work_location_id;
            $user->joining_date = $request->joining_date;
            $user->probation_period_days = $request->probation_period_days ?? null;

            // ✅ Calculate confirmation date from joining + probation
            $user->confirm_date = $request->probation_period_days 
                ? \Carbon\Carbon::parse($request->joining_date)->addDays((int) $request->probation_period_days)
                : $request->confirm_date;

            // Employment status (default probation)
            $user->employment_status = $request->employment_status ?? 'probation';
            $user->leaving_date = $request->leaving_date;
            $user->notice_period_days = $request->notice_period_days ?? null;
            $user->exit_status = $request->exit_status;
            $user->reason_for_leaving = $request->reason_for_leaving;
            $user->fnf_status = $request->fnf_status;

            // Salary & Compensation
            $user->annual_ctc = $request->annual_ctc;
            foreach ($pay as $field => $value) {
                $user->$field = $value;
            }

            // Statutory & Banking
            $user->pf_status = (int) $request->pf_status;
            $user->pf_joining_date = $request->pf_joining_date;
            $user->uan_number = $request->uan_number;
            $user->bank_name = $request->bank_name;
            $user->bank_account_name = $request->bank_account_name;
            $user->bank_branch_name = $request->bank_branch_name;
            $user->bank_account_type = $request->bank_account_type;
            $user->ifsc_code = $request->ifsc_code;
            $user->bank_account_number = $request->bank_account_number;

            // Documents
            $user->offer_letter_sent = $request->offer_letter_sent ?? 0;
            $user->offer_letter_acknowledged = $request->offer_letter_acknowledged ?? 0;
            $user->offer_letter_file = $offerLetterPath;

            $user->joining_letter_sent = $request->joining_letter_sent ?? 0;
            $user->joining_letter_acknowledged = $request->joining_letter_acknowledged ?? 0;
            $user->joining_letter_file = $joiningLetterPath;

            // Personal & Emergency
            $personal_fields = [
                'dob','blood_group','communication_address','permanent_address',
                'languages_known','education_qualification','marital_status','marriage_date',
                'spouse_name','parents_contact','emergency_contact_name','emergency_contact_relationship',
                'emergency_contact_number','pan_no','aadhar_no'
            ];
            foreach($personal_fields as $field){
                $user->$field = $request->$field;
            }

            // Assets & Misc
            $user->work_off = $request->work_off;
            $user->additional_comments = $request->additional_comments;
            $user->laptop_desktop = $request->laptop_desktop;
            $user->company_phone = $request->company_phone;
            $user->company_sim = $request->company_sim;

            // A one-off starting password (shown to HR once); they must change it after signing in.
            $user->password = \Hash::make($tempPassword);
            if (\Schema::hasColumn('users', 'must_change_password')) {
                $user->must_change_password = true;
            }

            $user->save();

            // Give the chosen role (permissions and modules come from it).
            if ($request->filled('role_id')) {
                $user->syncRoles([Role::findById((int) $request->role_id, 'web')]);
            }

            // -------------------------
            // Previous Employment Documents
            // -------------------------
            if(!empty($previousDocs)){
                foreach($previousDocs as $path){
                    \App\Models\EmployeeDocument::create([
                        'user_id' => $user->id,
                        'file_path' => $path,
                        'document_type' => 'previous_employment',
                    ]);
                }
            }

            // -------------------------
            // Salary History
            // -------------------------
            \App\Models\EmployeeSalaryHistory::create([
                'user_id' => $user->id,
                'annual_ctc' => $user->annual_ctc,
                'monthly_basic' => $user->monthly_basic,
                'monthly_hra' => $user->monthly_hra,
                'special_allowance' => $user->special_allowance,
                'conveyance_allowance' => $user->conveyance_allowance,
                'medical_reimbursement' => $user->medical_reimbursement,
                'professional_tax' => $user->professional_tax,
                'pf_employer' => $user->pf_employer,
                'pf_employee' => $user->pf_employee,
                'net_deductions' => $user->net_deductions,
                'net_salary' => $user->net_salary,
                'effective_from' => now(),
                'changed_by' => auth()->id(),
            ]);

            // -------------------------
            // Reporting Manager History
            // -------------------------
            if($user->reporting_manager_id){
                // New joiner: their first manager applies from the joining date.
                \App\Models\EmployeeReportingManagerHistory::record(
                    $user, (int) $user->reporting_manager_id, $user->joining_date ?: now(), 'On joining'
                );
            }

            // -------------------------
            // Exit History
            // -------------------------
            if($user->leaving_date){
                \App\Models\EmployeeExitHistory::create([
                    'user_id' => $user->id,
                    'exit_date' => $user->leaving_date,
                    'exit_type' => $user->exit_status,
                    'exit_reason' => $user->reason_for_leaving,
                    'remarks' => $user->notice_period_days ? 'Notice Period: '.$user->notice_period_days.' days' : null,
                    'approved_by' => auth()->id(),
                    'is_rehirable' => 1,
                ]);
            }

            // Onboarding checklist for the new joiner.
            \App\Services\ChecklistService::start($user, 'onboarding', auth()->id());

            // Made from a candidate: link them, mark the candidate closed (hired), reuse their joining-form photo.
            if ($request->filled('candidate_id') && ($candidate = \App\Models\Candidate::find((int) $request->candidate_id))) {
                $form = \App\Models\JoiningForm::where('candidate_id', $candidate->id)->latest()->first();
                if (! $user->photo && $form?->photo && is_file(storage_path('app/'.$form->photo))) {
                    $ext = pathinfo($form->photo, PATHINFO_EXTENSION) ?: 'jpg';
                    $to = 'user_photos/'.Str::random(40).'.'.$ext;
                    Storage::disk('public')->put($to, file_get_contents(storage_path('app/'.$form->photo)));
                    $user->photo = $to;
                    $user->save();
                }
                if (\Schema::hasColumn('candidates', 'user_id')) {
                    $candidate->user_id = $user->id;
                }
                $candidate->status = 'closed';
                $candidate->save();
            }

            return $user;
        }); // End Transaction

        return redirect()->route('users.show', $newUser->id)
            ->with('success', e($newUser->name).' added.')
            ->with('temp_password', ['name' => $newUser->name, 'login' => $newUser->employee_code ?: $newUser->email, 'password' => $tempPassword]);
    }


    public function edit($id)
    {
        $user = User::with([
            'latestSalaryHistory',
            'latestReportingManagerHistory',
            'latestExitHistory',
        ])->findOrFail($id);
         // $user = User::findOrFail($id);
        $departments = Department::all();
       // $designations = Designation::all();
        $designations = Designation::select(['id', 'name'])->orderBy('name')->get();
        $roles = Role::all();
        // Active people (plus the current manager, even if they have left), A-Z.
        $reportingUsers = User::where(fn ($q) => $q->where('status', 'Active')->orWhere('id', $user->reporting_manager_id))
            ->where('id', '!=', $user->id)->orderBy('name')->get();
        $locations = Location::all();
        $businessUnits = BusinessUnit::where('status', 1)->pluck('name', 'id');
        $users = User::where('id', '!=', $id)->get(); // for reporting user dropdown
        return view('users.edit', compact(
            'user',
            'departments',
            'designations',
            'roles',
            'locations',
            'reportingUsers',
            'businessUnits'
        ));
    }

    public function update(UserRequest $request, $id)
    {
        // echo "<pre>"; 
        // print_r($request->all()); exit;
        $user = User::findOrFail($id);
        if ($roleProblem = $this->roleProblem($request->input('role_id'), $user)) {
            return back()->withErrors(['role_id' => $roleProblem])->withInput();
        }
        $request->validate(self::uploadRules(), self::uploadMessages());

        DB::transaction(function () use ($request, $user) {

            /* =========================
            | FILE UPLOADS
            ========================= */

            // Photo
            if ($request->hasFile('photo')) {
                if ($user->photo && file_exists(storage_path('app/public/' . $user->photo))) {
                    unlink(storage_path('app/public/' . $user->photo));
                }
                $user->photo = $request->file('photo')->store('user_photos', 'public');
            }

            // Offer Letter
            if ($request->hasFile('offer_letter_file')) {
                if ($user->offer_letter_file && file_exists(storage_path('app/public/' . $user->offer_letter_file))) {
                    unlink(storage_path('app/public/' . $user->offer_letter_file));
                }
                $user->offer_letter_file = $request->file('offer_letter_file')->store('user_documents', 'public');
            }

            // Joining Letter
            if ($request->hasFile('joining_letter_file')) {
                if ($user->joining_letter_file && file_exists(storage_path('app/public/' . $user->joining_letter_file))) {
                    unlink(storage_path('app/public/' . $user->joining_letter_file));
                }
                $user->joining_letter_file = $request->file('joining_letter_file')->store('user_documents', 'public');
            }

            /* =========================
            | BASIC DATA UPDATE
            ========================= */
            $user->fill($request->except([
                'photo',
                'offer_letter_file',
                'joining_letter_file',
                'previous_documents',
                'salary_effective_from',
                'salary_change_reason',
                'manager_effective_from',
                'manager_change_note',
                // Never from this form: sign-in details and record keeping.
                'password', 'email', 'remember_token', 'created_by', 'last_login', 'must_change_password',
                // Worked out below from the CTC, PF and gender.
                'current_ctc', 'monthly_basic', 'monthly_hra', 'special_allowance', 'conveyance_allowance',
                'medical_reimbursement', 'professional_tax', 'pf_employer', 'pf_employee', 'net_deductions', 'net_salary',
            ]));

            // Full Name
            $user->name = trim(
                $request->title . ' ' .
                $request->first_name . ' ' .
                $request->middle_name . ' ' .
                $request->last_name
            );

            /* =========================
            | EMPLOYMENT LOGIC
            ========================= */

            // Official email is also the login email: keep them together when it changes.
            if ($user->isDirty('official_email') && $user->official_email
                && ! User::where('email', $user->official_email)->where('id', '!=', $user->id)->exists()) {
                $user->email = $user->official_email;
            }

            // Normalize employment status
            if ($request->filled('employment_status')) {
                $user->employment_status = strtolower($request->employment_status);
            }

            // Confirmation date
            if (
                $user->isDirty('probation_period_days') ||
                $user->isDirty('joining_date')
            ) {
                $user->confirm_date = \Carbon\Carbon::parse($user->joining_date)
                    ->addDays((int) $user->probation_period_days);
            }

            // PF status
            // PF status
            $user->pf_status = (int) $request->pf_status;

            // Salary structure from the CTC (same rules as the form), when CTC, PF or gender changes.
            if ($user->isDirty('annual_ctc') || $user->isDirty('pf_status') || $user->isDirty('gender') || ! (float) $user->current_ctc) {
                if ((float) $user->annual_ctc > 0) {
                    foreach (\App\Support\SalaryBreakup::make((float) $user->annual_ctc, $user->pf_status === 1, $user->gender) as $field => $value) {
                        $user->$field = $value;
                    }
                }
            }

            // 🔐 SAVE FIRST (important for wasChanged)
            $user->save();

            /* =========================
            | PREVIOUS EMPLOYMENT DOCS
            ========================= */
            if ($request->hasFile('previous_documents')) {
                foreach ($request->file('previous_documents') as $file) {
                    \App\Models\EmployeeDocument::create([
                        'user_id' => $user->id,
                        'file_path' => $file->store('user_documents', 'public'),
                        'document_type' => 'previous_employment',
                    ]);
                }
            }

            /* =========================
            | SALARY HISTORY
            ========================= */
            if ($user->wasChanged('annual_ctc') || $user->wasChanged('pf_status')) {
                // HR can say from when the new CTC applies and why (defaults: today, "Revision").
                $salaryFrom = $request->input('salary_effective_from') ?: now()->toDateString();
                $salaryReason = trim((string) $request->input('salary_change_reason')) ?: 'Revision';
                \App\Models\EmployeeSalaryHistory::create([
                    'user_id' => $user->id,
                    'annual_ctc' => $user->annual_ctc,
                    'monthly_basic' => $user->monthly_basic,
                    'monthly_hra' => $user->monthly_hra,
                    'special_allowance' => $user->special_allowance,
                    'conveyance_allowance' => $user->conveyance_allowance,
                    'medical_reimbursement' => $user->medical_reimbursement,
                    'professional_tax' => $user->professional_tax,
                    'pf_employer' => $user->pf_employer,
                    'pf_employee' => $user->pf_employee,
                    'net_deductions' => $user->net_deductions,
                    'net_salary' => $user->net_salary,
                    'change_reason' => mb_substr($salaryReason, 0, 190),
                    'effective_from' => $salaryFrom,
                    'changed_by' => auth()->id(),
                ]);
            }

            /* =========================
            | REPORTING MANAGER HISTORY
            ========================= */
            if ($user->wasChanged('reporting_manager_id')) {
                // HR can say from which date the new manager applies (defaults to today).
                // Going through the timeline keeps it free of gaps and overlaps, even when back-dated.
                $from = $request->input('manager_effective_from') ?: now()->toDateString();
                $problems = $user->reporting_manager_id
                    ? \App\Services\ManagerHistoryService::move($user, (int) $user->reporting_manager_id, $from, $request->input('manager_change_note'), auth()->id())
                    : ['no manager'];
                if ($problems) {
                    \App\Models\EmployeeReportingManagerHistory::record(
                        $user,
                        $user->reporting_manager_id ? (int) $user->reporting_manager_id : null,
                        $from,
                        $request->input('manager_change_note')
                    );
                }
            }


            /* =========================
            | EXIT HISTORY
            ========================= */
            if (
                $user->wasChanged('leaving_date') ||
                $user->wasChanged('exit_status') ||
                $user->wasChanged('notice_period_days')
            ) {

                \App\Models\EmployeeExitHistory::create([
                    'user_id'      => $user->id,
                    'exit_date'    => $user->leaving_date,
                    'exit_type'    => $user->exit_status,
                    'exit_reason'  => $user->reason_for_leaving,
                    'remarks'      => 'Notice Period: '.$user->notice_period_days.' days',
                    'approved_by'  => auth()->id(),
                    'is_rehirable' => 1,
                ]);
            }

            // A leaving date (or Exited) starts the exit checklist.
            if (($user->wasChanged('leaving_date') && $user->leaving_date) || ($user->wasChanged('status') && $user->status === 'Exited')) {
                \App\Services\ChecklistService::start($user, 'exit', auth()->id());
            }

            /* =========================
            | ROLE SYNC
            ========================= */
            if ($request->filled('role_id')) {
                // role_id is a number: look the role up by id (a plain "4" is read as a role name).
                $role = Role::findById((int) $request->role_id, 'web');
                $user->syncRoles([$role]);
            }
        });

        return redirect()
            ->route('users.show', $user->id)
            ->with('success', e($user->name).' updated.');
    }

    /** Admin / Superadmin accounts can only be reset by an Admin or Superadmin. */
    public static function canResetPasswordOf(User $user): bool
    {
        $high = [config('roles.SUPER_ADMIN'), config('roles.ADMIN')];

        return isSuperAdmin() || isAdmin() || ! $user->hasAnyRole($high);
    }

    /** HR gives someone a new one-off starting password (shown once), e.g. when they forgot theirs and email doesn't work. */
    public function resetPassword(User $user)
    {
        abort_if((int) $user->id === (int) auth()->id(), 403, 'Use Change password for your own account.');
        abort_unless(self::canResetPasswordOf($user), 403, 'Only an Admin can reset an Admin\'s password.');

        $temp = \App\Support\AccountAccess::temporaryPassword();
        $user->password = \Hash::make($temp);
        if (\Schema::hasColumn('users', 'must_change_password')) {
            $user->must_change_password = true;
        }
        $user->setRememberToken(Str::random(60)); // signs them out of "remember me" devices
        $user->save();

        $note = '';
        if (! \App\Support\AccountAccess::canSignIn($user)) {
            $note = ' Note: their status is '.e($user->status).', so they still can\'t sign in until it is Active.';
        }

        return redirect()->route('users.show', $user->id)
            ->with('success', 'New starting password created for '.e($user->name).'.'.$note)
            ->with('temp_password', ['name' => $user->name, 'login' => $user->employee_code ?: $user->email, 'password' => $temp]);
    }

    /** Only Admin / Superadmin can give (or take away) the Admin and Superadmin roles, and nobody changes their own role. */
    private function roleProblem($roleId, ?User $user = null): ?string
    {
        if (! $roleId) {
            return null;
        }
        $role = Role::find((int) $roleId);
        if (! $role) {
            return 'Please choose a system role from the list.';
        }
        $me = auth()->user();
        $isTop = isSuperAdmin() || isAdmin();
        $high = [config('roles.SUPER_ADMIN'), config('roles.ADMIN')];
        $current = $user ? $user->getRoleNames()->all() : [];
        $changing = ! $user || ! in_array($role->name, $current, true) || count($current) > 1;

        if ($user && $changing && (int) $user->id === (int) $me->id) {
            return 'You can\'t change your own system role. Ask an Admin.';
        }
        if ($changing && ! $isTop && (in_array($role->name, $high, true) || array_intersect($current, $high))) {
            return 'Only an Admin or Superadmin can give or remove the '.(in_array($role->name, $high, true) ? $role->name : implode(' / ', array_intersect($current, $high))).' role.';
        }
        if ($changing && $role->name === config('roles.SUPER_ADMIN') && ! isSuperAdmin()) {
            return 'Only a Superadmin can make someone Superadmin.';
        }

        return null;
    }

    /** Files on the employee form: photos must be pictures, documents PDF / Word / pictures. */
    public static function uploadRules(): array
    {
        $doc = 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png,webp|max:10240';

        return [
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'offer_letter_file' => $doc,
            'joining_letter_file' => $doc,
            'previous_documents' => 'nullable|array|max:10',
            'previous_documents.*' => $doc,
        ];
    }

    public static function uploadMessages(): array
    {
        return [
            'photo.image' => 'The photo must be a picture (JPG, PNG or WebP).',
            'photo.mimes' => 'The photo must be a picture (JPG, PNG or WebP).',
            'photo.max' => 'The photo must be under 5 MB.',
            '*.mimes' => 'Documents must be PDF, Word or a picture.',
            'previous_documents.*.mimes' => 'Documents must be PDF, Word or a picture.',
            '*.max' => 'Each document must be under 10 MB.',
        ];
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        if ((int) $user->id === (int) auth()->id()) {
            return back()->with('error', 'You can\'t delete your own account.');
        }
        if (! self::canResetPasswordOf($user)) {
            return back()->with('error', 'Only an Admin can delete an Admin or Superadmin.');
        }
        $user->delete(); // soft delete: bookings and history keep their names
        return redirect()->route('users.index')->with('success', 'User Deleted Successfully');
    }

    public function account()
    {
        $user = auth()->user()->load([
            'location',
            'department',
            'designation',
            'businessUnit',
            'latestReportingManagerHistory.manager'
        ]);
        

        return view('users.account', compact('user'));
    }
    /** KeyMe > My details: people keep their own contact, personal and emergency details up to date. */
    public function updateProfile(UserProfileRequest $request)
    {
        $user = auth()->user();
        foreach (UserProfileRequest::SELF_FIELDS as $field) {
            $value = $request->input($field);
            $user->$field = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        if ($user->marital_status !== null) {
            $user->marital_status = strtolower($user->marital_status);
        }

        if ($request->hasFile('photo')) {
            $old = $user->photo;
            $user->photo = $request->file('photo')->store('user_photos', 'public');
            if ($old && $old !== $user->photo) {
                Storage::disk('public')->delete($old);
            }
        }
        $user->save();

        return redirect()->route('account')->with('success', 'Your details are saved.');
    }

        public function show($id)
    {
        // HR (user-view) can open anyone; everyone else only their own profile.
        $me = auth()->user();
        abort_unless($me && ($me->can('user-view') || (int) $me->id === (int) $id), 403);

        $user = User::with([
            'department',
            'designation',
            'location',
            'businessUnit',
            'roles',
            'salaryHistories',
            'latestExitHistory',
            'exitHistories',
            'previousEmploymentDocuments',
            'reportingManager.designation',
            'teamMembers.designation',
            'reportingManagerHistories.manager',
            'reportingManagerHistories.changedBy',
            'reporteeHistories.employee',
            'currentReportingManagerHistory.manager.designation',
        ])->findOrFail($id);

        $checklists = $me->can('user-edit') ? \App\Services\ChecklistService::forUser($user) : [];

        return view('users.view', compact('user', 'checklists'));
    }



    /** Public digital visiting card: /card/first-last (e.g. /card/jagruti-patil). */
    public function card($slug)
    {
        $user = $this->findCardUser($slug);

        if (! $user) {
            abort(404);
        }

        // People who have left (Exited, or Inactive after the exit steps): no contact details, only a short note.
        if (strcasecmp(trim((string) $user->status), 'Active') !== 0) {
            return response()->view('users.card-inactive', compact('user'), 410);
        }

        $user->loadMissing(['designation', 'businessUnit', 'location']);
        $slug = Str::slug($slug);

        return view('users.card', compact('user', 'slug'));
    }

    /**
     * Find the person for a card link. Exact "first last" (or "first middle last") wins,
     * then the old loose match; active people come before people who have left.
     */
    private function findCardUser(string $slug): ?User
    {
        $slug = Str::slug($slug);
        if ($slug === '') {
            return null;
        }
        $words = explode('-', $slug);
        $activeFirst = fn ($q) => $q->orderByRaw("CASE WHEN status = 'Active' THEN 0 ELSE 1 END")->orderBy('id');

        $exact = $activeFirst(User::query()->where(function ($q) use ($slug) {
            $q->whereRaw("LOWER(REPLACE(TRIM(CONCAT_WS(' ', first_name, last_name)), ' ', '-')) = ?", [$slug])
              ->orWhereRaw("LOWER(REPLACE(TRIM(CONCAT_WS(' ', first_name, middle_name, last_name)), ' ', '-')) = ?", [$slug]);
        }))->first();
        if ($exact) {
            return $exact;
        }

        // Loose match only for a real-looking name (2+ words of 3+ letters) that fits exactly one person,
        // so the card page can't be used to list staff by trying single letters.
        if (count($words) < 2 || collect($words)->contains(fn ($w) => mb_strlen($w) < 3)) {
            return null;
        }
        $query = User::query();
        foreach ($words as $part) {
            $query->whereRaw("LOWER(CONCAT_WS(' ', first_name, middle_name, last_name)) LIKE ?", ["%{$part}%"]);
        }
        $found = $activeFirst($query)->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    /** Save-contact file, reached from the card (by the same name link, never by a user number). */
    public function downloadVcf($slug)
    {
        $user = $this->findCardUser((string) $slug);

        // No public contact file for people who have left.
        abort_if(! $user || strcasecmp(trim((string) $user->status), 'Active') !== 0, 404);
        $user->loadMissing(['designation', 'businessUnit']);

        $esc = fn ($v) => str_replace(["\\", ',', ';', "\n"], ["\\\\", '\\,', '\\;', '\\n'], (string) $v);
        $first = trim((string) $user->first_name);
        $last = trim((string) $user->last_name);
        $phone = \App\Support\PeopleFormat::intlPhone($user->official_contact ?: $user->personal_contact);
        $email = $user->official_email ?: $user->email;

        $vcf = "BEGIN:VCARD\r\n";
        $vcf .= "VERSION:3.0\r\n";
        $vcf .= 'N:'.$esc($last).';'.$esc($first).";;;\r\n";
        $vcf .= 'FN:'.$esc(trim($first.' '.$last))."\r\n";
        if ($user->businessUnit) {
            $vcf .= 'ORG:'.$esc($user->businessUnit->name)."\r\n";
        }
        if ($user->designation) {
            $vcf .= 'TITLE:'.$esc($user->designation->name)."\r\n";
        }
        if ($phone) {
            $vcf .= "TEL;TYPE=CELL,WORK:+{$phone}\r\n";
        }
        if ($email) {
            $vcf .= 'EMAIL;TYPE=INTERNET,WORK:'.$esc($email)."\r\n";
        }
        if ($user->businessUnit && $user->businessUnit->domain) {
            $vcf .= 'URL:'.$esc($user->businessUnit->domain)."\r\n";
        }
        $vcf .= 'NOTE:'.$esc('Digital card: '.route('users.card', Str::slug(trim($first.' '.$last))))."\r\n";
        $vcf .= "END:VCARD\r\n";

        return response($vcf)
            ->header('Content-Type', 'text/vcard; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="'.Str::slug($first.'-'.$last).'.vcf"');
    }

    // ✅ Show the import page (upload form)
    // public function showprocess()
    // {
    //     return view('users.import');
    // }

    // // ✅ Handle the import upload
    // public function import(Request $request)
    // {
    //     $request->validate([
    //         'file' => 'required|mimes:xlsx,csv'
    //     ]);

    //     $file = $request->file('file');

    //     // Sanitize headers first (optional, just for logging/debug)
    //     $cleanHeaders = ExcelSanitizer::sanitizeHeaders($file->getRealPath());
    //     logger('Sanitized Headers: ' . implode(', ', $cleanHeaders));

    //     $import = new ImportUser();
    //     Excel::import($import, $file);

    //     // Get skipped rows including duplicates
    //     $skipped = $import->failures(); 

    //     $messages = [];
    //     foreach ($skipped as $failure) {
    //         $messages[] = "Row {$failure->row()}: " . implode(', ', $failure->errors());
    //     }

    //     // You can also log duplicates separately
    //     logger('Skipped duplicates during import');

    //     return redirect()->back()->with('success', 'Users imported successfully!')
    //                             ->with('skipped', $messages);
    // }

    // // ✅ Download import template
    // public function downloadTemplate()
    // {
    //     $headers = [
    //         'employee_code', 'entity', 'title', 'first_name', 'middle_name', 'last_name', 'gender', 'status',
    //         'official_contact', 'personal_contact', 'official_email', 'personal_email',
    //         'department', 'designation', 'role', 'reporting_manager', 'location_handled', 'work_location',
    //         'joining_date', 'confirm_date', 'leaving_date', 'exit_status', 'reason_for_leaving', 'fnf_status',
    //         'current_ctc', 'monthly_basic', 'monthly_hra', 'special_allowance', 'conveyance_allowance',
    //         'medical_reimbursement', 'professional_tax', 'pf_employer', 'pf_employee', 'net_deductions', 'net_salary',
    //         'pf_status', 'uan_number', 'bank_name', 'ifsc_code', 'bank_account_number',
    //         'dob', 'blood_group', 'communication_address', 'permanent_address', 'languages_known', 'education_qualification',
    //         'marital_status', 'marriage_date', 'spouse_name', 'parents_contact', 'emergency_contact_name',
    //         'emergency_contact_relationship', 'emergency_contact_number', 'pan_no', 'aadhar_no',
    //         'work_off', 'additional_comments'
    //     ];

    //     $filePath = storage_path('app/public/user_import_template.csv');
    //     $file = fopen($filePath, 'w');
    //     fputcsv($file, $headers);
    //     fclose($file);

    //     return response()->download($filePath, 'user_import_template.csv');
    // }
    /**
     * Org chart: who reports to whom, today or on any past date (from the manager history).
     * Built here as a tree; the page shows it as an expandable list that works on phones.
     */
    public function orgTree(Request $request)
    {
        $today = now()->toDateString();
        try {
            $date = $request->filled('date') ? \Carbon\Carbon::parse($request->date)->toDateString() : $today;
        } catch (\Throwable $e) {
            $date = $today;
        }
        if ($date > $today) {
            $date = $today;
        }
        $isToday = $date === $today;

        // People employed on that date.
        $people = User::with('designation:id,name')
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhere('joining_date', '<=', $date))
            ->when($isToday,
                fn ($q) => $q->where('status', 'Active'),
                // Past date: had not left yet. People who left without a leaving date can't be placed.
                fn ($q) => $q->where(fn ($w) => $w->where('leaving_date', '>', $date)
                    ->orWhere(fn ($x) => $x->whereNull('leaving_date')->where('status', 'Active'))))
            ->get(['id', 'name', 'employee_code', 'designation_id', 'reporting_manager_id', 'status', 'photo']);

        // Manager on that date: from the history; today (or no history) falls back to the profile.
        $histManager = [];
        if (! $isToday) {
            $histManager = \App\Models\EmployeeReportingManagerHistory::where('effective_from', '<=', $date)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
                ->orderBy('effective_from')->get(['user_id', 'reporting_manager_id'])
                ->pluck('reporting_manager_id', 'user_id')->all();
        }

        $ids = $people->pluck('id')->flip();
        $managerOf = [];
        $children = [];
        foreach ($people as $p) {
            $m = $histManager[$p->id] ?? $p->reporting_manager_id;
            $managerOf[$p->id] = $m;
            if ($m && isset($ids[$m]) && $m !== $p->id) {
                $children[$m][] = $p->id;
            }
        }

        $byId = $people->keyBy('id');
        $sortByName = fn ($list) => collect($list)->sortBy(fn ($id) => $byId[$id]->name)->values()->all();
        foreach ($children as $m => $list) {
            $children[$m] = $sortByName($list);
        }

        // Team size (everyone below), with a guard against loops in bad data.
        $total = [];
        $count = function ($id, $seen = []) use (&$count, &$total, $children) {
            if (isset($total[$id])) return $total[$id];
            if (isset($seen[$id])) return 0;
            $seen[$id] = true;
            $n = 0;
            foreach ($children[$id] ?? [] as $c) { $n += 1 + $count($c, $seen); }
            return $total[$id] = $n;
        };

        // Tops of the tree: no manager, or a manager who is not employed on that date.
        $roots = [];
        $orphans = [];
        foreach ($people as $p) {
            $m = $managerOf[$p->id];
            if (! $m) {
                $roots[] = $p->id;
            } elseif (! isset($ids[$m])) {
                $orphans[] = $p->id;
            }
        }
        // People in a reporting loop never reach a top: list them with the orphans.
        $reached = [];
        $walk = function ($id) use (&$walk, &$reached, $children) {
            if (isset($reached[$id])) return;
            $reached[$id] = true;
            foreach ($children[$id] ?? [] as $c) $walk($c);
        };
        foreach (array_merge($roots, $orphans) as $r) $walk($r);
        foreach ($people as $p) {
            if (! isset($reached[$p->id])) { $orphans[] = $p->id; $walk($p->id); }
        }
        foreach ($people as $p) $count($p->id);

        // Big teams first at the top level.
        usort($roots, fn ($a, $b) => ($total[$b] ?? 0) <=> ($total[$a] ?? 0) ?: strcmp($byId[$a]->name, $byId[$b]->name));
        $orphans = $sortByName(array_unique($orphans));
        $formerManagers = User::whereIn('id', collect($orphans)->map(fn ($id) => $managerOf[$id])->filter()->unique())
            ->get(['id', 'name', 'employee_code', 'status'])->keyBy('id');

        return view('users.org-tree', [
            'date' => $date,
            'isToday' => $isToday,
            'byId' => $byId,
            'children' => $children,
            'total' => $total,
            'roots' => $roots,
            'orphans' => $orphans,
            'managerOf' => $managerOf,
            'formerManagers' => $formerManagers,
            'headcount' => $people->count(),
        ]);
    }

    public function showImportForm()
    {
        return view('users.import'); // the blade above
    }
    /**
     * Employee Excel upload in two steps.
     * 1) "Check file": the upload runs inside a transaction that is rolled back, and the page lists
     *    who is new, what changes for people already here (old -> new) and the problems.
     * 2) "Save these changes": the same file runs for real. The old values of every changed person are
     *    written to storage/app/imports/ (not web-reachable, not in git) so they can be put back.
     */
    public function importUser(Request $request)
    {
        @set_time_limit(600);
        @ini_set('memory_limit', '512M');
        $dir = 'imports';

        if ($request->input('step') === 'confirm') {
            $token = (string) $request->input('token');
            $pending = session('import_pending');
            if (! $pending || ! hash_equals($pending['token'], $token) || ! Storage::disk('local')->exists($pending['path'])) {
                return redirect()->route('user.import.form')->with('error', 'That check has expired. Please upload the file again.');
            }
            $apply = array_values(array_intersect((array) $request->input('apply_keys', []), array_keys(ImportUser::KEY_GROUPS)));
            $picks = [];
            foreach ((array) $request->input('manager_raw', []) as $i => $raw) {
                $id = (int) ($request->input('manager_pick')[$i] ?? 0);
                if ($id && User::whereKey($id)->exists()) {
                    $picks[mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $raw)))] = $id;
                }
            }
            $import = new ImportUser(false, $apply, $picks);
            try {
                DB::beginTransaction();
                Excel::import($import, Storage::disk('local')->path($pending['path']));
                $backup = $import->getBackup();
                if ($backup) {
                    Storage::disk('local')->put($dir.'/before-upload-'.now()->format('Y-m-d-His').'-by-'.auth()->id().'.json',
                        json_encode(['saved_at' => now()->toDateTimeString(), 'by' => auth()->id(), 'file' => $pending['name'], 'old_values' => $backup], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                }
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                \Log::error('User import failed', ['error' => $e->getMessage()]);
                return redirect()->route('user.import.form')->with('error', 'Import failed, nothing was saved: '.$e->getMessage());
            }
            Storage::disk('local')->delete($pending['path']);
            session()->forget('import_pending');
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

            $changes = collect($import->getChanges());
            $newCount = $changes->where('kind', 'new')->count();
            $updCount = $changes->where('kind', 'updated')->count();
            return redirect()->route('user.import.form')
                ->with('import_done', "Saved: {$newCount} new, {$updCount} updated".($backup ? ' (old values kept on the server)' : '').'.')
                ->with('import_errors', $import->getErrors())
                ->with('new_logins', $import->getNewLogins());
        }

        $request->validate(['file' => 'required|file|mimes:xlsx,xls|max:20480']);
        $file = $request->file('file');
        if (! $file->isValid()) {
            return redirect()->back()->with('error', 'Invalid file upload.');
        }

        // Only one pending check per person: remove an older file.
        if (($old = session('import_pending')) && Storage::disk('local')->exists($old['path'])) {
            Storage::disk('local')->delete($old['path']);
        }
        $token = Str::random(40);
        $path = $file->storeAs($dir, 'pending-'.$token.'.'.$file->getClientOriginalExtension(), 'local');

        $import = new ImportUser(true);
        $started = microtime(true);
        try {
            DB::beginTransaction();
            Excel::import($import, Storage::disk('local')->path($path));
        } catch (\Throwable $e) {
            DB::rollBack();
            Storage::disk('local')->delete($path);
            return redirect()->back()->with('error', 'Could not read the file: '.$e->getMessage());
        }
        DB::rollBack();   // a check only: nothing is saved
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        session(['import_pending' => ['token' => $token, 'path' => $path, 'name' => $file->getClientOriginalName()]]);

        return view('users.import', [
            'preview' => [
                'token' => $token,
                'file' => $file->getClientOriginalName(),
                'changes' => $import->getChanges(),
                'errors' => $import->getErrors(),
                'missing_managers' => $import->getMissingManagers(),
                'inactive_managers' => $import->getInactiveManagers(),
                'seconds' => round(microtime(true) - $started, 1),
            ],
        ]);
    }
}
