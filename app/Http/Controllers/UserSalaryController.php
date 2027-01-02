<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserSalary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class UserSalaryController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:user-salary-view', ['only' => ['index']]);
        $this->middleware('permission:user-salary-create|user-salary-edit', ['only' => ['store']]);
    }

    // 1️⃣ SHOW SALARY PAGE
    public function index(User $user, Request $request)
    {
        $fy = $request->get('fy', $this->previousFY()); // Example: 2025-26
        if (! preg_match('/^\d{4}-\d{2}$/', (string) $fy)) {
            $fy = $this->previousFY();
        }
        [$startYear, $shortEndYear] = explode('-', $fy);

        $startYear = (int) $startYear;

        $fyStart = Carbon::create($startYear, 4, 1);
        $fyEnd   = Carbon::create($startYear + 1, 3, 31);

        $joining = Carbon::parse($user->joining_date)->startOfMonth();
        $salaryStart = $joining->greaterThan($fyStart) ? $joining : $fyStart;

        // ✅ Fetch salary records for this FY
        $existing = UserSalary::where('user_id', $user->id)
            ->where('financial_year', $fy)
            ->get()
            ->keyBy('month'); // key by month only (1–12)

        $months = [];
        $cursor = $fyStart->copy();

        while ($cursor <= $fyEnd) {

            $monthNumber = $cursor->month;

            $record = $existing[$monthNumber] ?? null;

            $months[] = [
                'label'            => $cursor->format('M Y'),
                'month'            => $monthNumber,
                'year'             => $cursor->year,
                'enabled'          => $cursor >= $salaryStart,
                'gross_salary'     => $record->gross_salary ?? null,
                'salary_credited'  => $record->salary_credited ?? 0,
                'professional_tax' => $record->professional_tax ?? null,
                'pf_amount'        => $record->pf_amount ?? null,
                'tds' => $record->tds ?? 0, 
                'remarks'          => $record->remarks ?? null,
                'status'           => $record->status ?? 'Pending',
                'extra_deduction'  => $record->extra_deduction ?? 0,
            ];

            $cursor->addMonth();
        }

        $total = $existing->sum('salary_credited');

        // Financial years to pick from: joining year (or 2022) up to the current year.
        [$curStart] = explode('-', $this->currentFY());
        $firstStart = $user->joining_date ? Carbon::parse($user->joining_date) : Carbon::create(2022, 4, 1);
        $firstStart = $firstStart->month >= 4 ? $firstStart->year : $firstStart->year - 1;
        $firstStart = min($firstStart, (int) $curStart, $startYear);
        $fyOptions = [];
        for ($y = max((int) $curStart, $startYear); $y >= $firstStart; $y--) {
            $fyOptions[] = $y.'-'.substr((string) ($y + 1), 2);
        }

        // Approved unpaid leave per month (from KeyPeople leave), shown as a hint next to loss of pay.
        $unpaidLeave = \Illuminate\Support\Facades\Schema::hasTable('leave_requests')
            ? \App\Services\LeaveService::unpaidDaysByMonth($user, $fy) : [];

        return view('users.salary.index', compact(
            'user', 'fy', 'months', 'total', 'fyOptions', 'unpaidLeave'
        ));
    }




    private function currentFY()
    {
        $today = now();

        if ($today->month >= 4) {
            return $today->year . '-' . substr($today->year + 1, 2);
        }

        return ($today->year - 1) . '-' . substr($today->year, 2);
    }
    private function previousFY()
    {
        $currentFY = $this->currentFY();

        [$startYear, $endYear] = explode('-', $currentFY);

        $previousStartYear = $startYear - 1;
        $previousEndYear = substr($startYear, 2);

        return $previousStartYear . '-' . $previousEndYear;
    }
    public function store(Request $request, $userId)
    {
        $user = User::findOrFail($userId);
        $request->validate([
            'financial_year' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'salary' => 'required|array',
            'salary.*.*.salary_credited' => 'nullable|numeric|min:0|max:10000000',
            'salary.*.*.pt' => 'nullable|numeric|min:0|max:100000',
            'salary.*.*.pf' => 'nullable|numeric|min:0|max:1000000',
            'salary.*.*.tds' => 'nullable|numeric|min:0|max:10000000',
            'salary.*.*.extra_deduction' => 'nullable|numeric|min:0|max:10000000',
            'salary.*.*.remarks' => 'nullable|string|max:500',
        ], [
            'salary.*.*.*.numeric' => 'Amounts must be numbers.',
            'salary.*.*.*.min' => 'Amounts can\'t be negative.',
        ]);

        foreach ($request->salary as $year => $months) {

            foreach ((array) $months as $month => $data) {
                $month = (int) $month;
                if ($month < 1 || $month > 12) {
                    continue;
                }

                $credited = $data['salary_credited'] ?? 0;

                if (
                    $credited <= 0 &&
                    empty($data['gross']) &&
                    empty($data['extra_deduction'])
                ) {
                    continue;
                }

                $monthDate = \Carbon\Carbon::create($year, $month, 1);

                $confirmationDate = $user->confirm_date
                    ? \Carbon\Carbon::parse($user->confirm_date)
                    : null;

                // PF Logic
                $pt = (float) ($data['pt'] ?? 0);
                $pf = (float) ($data['pf'] ?? 0);

                // $standardNet = $user->net_salary ?? 0;

                // $deduction = max($standardNet - $credited, 0);

                // $gross = $credited + $pt + $pf;
                $standardNet = $user->net_salary ?? 0;

                $credited = (float) ($data['salary_credited'] ?? 0);

                $tds = (float) ($data['tds'] ?? 0);

                $lop = (float) ($data['extra_deduction'] ?? 0);

                $totalCost = $credited + $tds + $pt + $pf;

                $gross = $totalCost + $lop;

                UserSalary::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'financial_year' => $request->financial_year,
                        'month' => $month
                    ],
                    [
                        'gross_salary' => $gross,
                        'professional_tax' => $pt,
                        'pf_amount' => $pf,
                        'extra_deduction' => $lop,
                        'tds' => $tds,
                        'system_net_salary' => $standardNet,
                        'salary_credited' => $credited,
                        'total_employee_cost' => $totalCost,
                        'status' => 'Credited',
                        'remarks' => $data['remarks'] ?? null,
                    ]
                );
            }
        }

        return back()->with('success', 'Salary saved successfully.');
    }

}
