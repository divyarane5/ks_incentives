<?php

namespace App\Services;

use App\Models\IncentivePayout;
use App\Models\IncentiveSlab;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quarterly incentives worked out on the financial year so far.
 *
 * FOS:      times = collection so far / salary so far; the FOS slab for that "times" gives a %;
 *           incentive so far = (collection - salary x justification multiplier) x slab %.
 * Managers: team = bookings saved with them as TL / Sr. TL / CH at the time of booking;
 *           team salary = the manager's own salary + the salary of every sales person (FOS, TL, Sr. TL, CH)
 *           who sat under them in each month, whether or not that person collected anything;
 *           times = team collection / team salary; the highest role slab whose multiplier is
 *           reached gives a %; incentive so far = team FOS incentive x that %.
 * Payable this quarter = incentive so far - what earlier quarters of the year already froze.
 * People marked Exited are shown but get nothing. Admin and Super Admin are not included.
 *
 * Collection = brokerage received from the developer, before GST: bank amount + TDS,
 * dated by the bank receipt date (the invoice date when no receipt date was entered).
 */
class QuarterlyIncentiveService
{
    /** user id|date => team, kept for the life of this object (a page works out several quarters). */
    private array $teamCache = [];

    public const ROLES = ['FOS', 'TL', 'Sr. TL', 'CH'];

    public const MANAGER_COLUMNS = [
        'TL' => 'tl_user_id',
        'Sr. TL' => 'sr_tl_user_id',
        'CH' => 'ch_user_id',
    ];

    /**
     * FY 2026-27 onwards: quarterly pool scheme (each quarter on its own, no salary rule).
     * Each FOS's revenue in the quarter picks a rate for the WHOLE revenue; the pool is shared
     * by that FOS and the TL / Sr. TL / CH saved on the bookings. Fixed in code for now (not editable).
     */
    public const POOL_SCHEME_FROM_FY = '2026-27';

    /** [revenue from, rate %], highest first: below 4L 5%, 4L to below 8L 7.5%, 8L and above 10%. */
    public const POOL_RATES = [[800000, 10.0], [400000, 7.5], [0, 5.0]];

    public const POOL_SHARES = ['FOS' => 50.0, 'TL' => 25.0, 'Sr. TL' => 15.0, 'CH' => 10.0];

    /**
     * Decided by the owner (2 Jan 2027): a level with nobody in it (e.g. no TL or no Sr. TL on the
     * booking) is not paid to anyone; the company keeps that share. Shown as a note on the ledger.
     *
     * Confirmed by the owner (2 Jan 2027): these rules apply to every quarter of 2026-27 (Apr-Sep 2026
     * and Jan-Mar 2027 too), until they say otherwise.
     */

    /**
     * Rules for one quarter that differ from the ones above. Empty for now. Example, to change only
     * Q4 2026-27: '2026-27|4' => ['rates' => [[1000000, 12.0], [500000, 8.0], [0, 5.0]], 'shares' => [...]].
     * Leave out 'rates' or 'shares' to keep the usual ones.
     */
    public const POOL_QUARTER_RULES = [];

    /** @return array{rates: array, shares: array<string, float>} */
    public static function poolRules(string $fy, int $quarter): array
    {
        $o = self::POOL_QUARTER_RULES[$fy.'|'.$quarter] ?? [];

        return ['rates' => $o['rates'] ?? self::POOL_RATES, 'shares' => $o['shares'] ?? self::POOL_SHARES];
    }

    public static function usesPoolScheme(string $fy): bool
    {
        return strcmp($fy, self::POOL_SCHEME_FROM_FY) >= 0;
    }

    public static function poolRate(float $revenue, ?array $rates = null): float
    {
        foreach ($rates ?? self::POOL_RATES as [$from, $rate]) {
            if ($revenue >= $from) {
                return $rate;
            }
        }

        return 0.0;
    }

    /** @return array{0: string, 1: string} first and last date of the quarter alone */
    public static function quarterOnly(string $fy, int $quarter): array
    {
        [, $end] = self::period($fy, $quarter);
        $start = \Carbon\Carbon::parse($end)->startOfMonth()->subMonths(2)->toDateString();

        return [$start, $end];
    }

    /** Months of the financial year in order, April first. */
    public const FY_MONTHS = [4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3];

    public static function quarterLabel(int $quarter): string
    {
        return ['', 'Q1 (Apr-Jun)', 'Q2 (Jul-Sep)', 'Q3 (Oct-Dec)', 'Q4 (Jan-Mar)'][$quarter] ?? '';
    }

    /** @return array{0: string, 1: string} first and last date of the year so far, up to the quarter's end */
    public static function period(string $fy, int $quarter): array
    {
        $startYear = (int) substr($fy, 0, 4);
        $start = sprintf('%d-04-01', $startYear);
        $end = [
            1 => sprintf('%d-06-30', $startYear),
            2 => sprintf('%d-09-30', $startYear),
            3 => sprintf('%d-12-31', $startYear),
            4 => sprintf('%d-03-31', $startYear + 1),
        ][$quarter];

        return [$start, $end];
    }

    /**
     * Leavers get nothing (user rule). Only Active people are paid: Exited, Inactive or any other status
     * counts as left, and so does a leaving date on or before today even if the status still says Active.
     * Frozen quarters are read from incentive_payouts as saved, so this never changes them.
     */
    public static function hasLeft(array $row): bool
    {
        if (strcasecmp(trim((string) ($row['status'] ?? '')), 'Active') !== 0) {
            return true;
        }
        return ! empty($row['leaving_date']) && \Carbon\Carbon::parse($row['leaving_date'])->startOfDay()->lte(now()->startOfDay());
    }

    private static function leftNote(array $row): string
    {
        $status = trim((string) ($row['status'] ?? ''));
        $when = ! empty($row['leaving_date']) ? ' on '.\Carbon\Carbon::parse($row['leaving_date'])->format('j M Y') : '';
        return 'Has left'.$when.($status && strcasecmp($status, 'Active') !== 0 ? " ({$status})" : '').', not paid';
    }

    public function isFrozen(string $fy, int $quarter): bool
    {
        return IncentivePayout::where('financial_year', $fy)->where('quarter', $quarter)->whereNotNull('frozen_at')->exists();
    }

    /**
     * Works out every row for the quarter. Nothing is saved.
     *
     * @return array{rows: Collection, warnings: array<string>}
     */
    public function calculate(string $fy, int $quarter): array
    {
        if (self::usesPoolScheme($fy)) {
            return $this->calculatePool($fy, $quarter);
        }

        [$start, $end] = self::period($fy, $quarter);
        $warnings = [];

        $slabs = IncentiveSlab::where('financial_year', $fy)->get()->groupBy('role');
        if (! isset($slabs['FOS'])) {
            $warnings[] = "No FOS slabs are set for {$fy}, so nobody can be calculated. Add them under Incentives > Slabs.";
        }

        $salaries = $this->salariesSoFar($fy, $quarter);
        $teamSalaries = $this->teamSalariesSoFar($fy, $quarter);
        $collections = $this->collectionsSoFar($start, $end); // one row per booking
        $users = DB::table('users')->select('id', 'name', 'employee_code', 'status', 'leaving_date')->get()->keyBy('id');
        $frozenBefore = IncentivePayout::where('financial_year', $fy)->where('quarter', '<', $quarter)
            ->whereNotNull('frozen_at')
            ->selectRaw('user_id, role, SUM(payable) as total')->groupBy('user_id', 'role')->get()
            ->mapWithKeys(fn ($r) => [$r->user_id.'|'.$r->role => (float) $r->total]);

        $undated = DB::table('booking_brokerage_payments')->whereNull('deleted_at')
            ->where('bank_received_amount', '>', 0)->whereNull('bank_received_date')->count();
        if ($undated) {
            $warnings[] = "{$undated} payment entries have no bank receipt date, so their invoice date was used instead.";
        }

        $rows = collect();

        // ---------- FOS ----------
        $fosIncentive = []; // user_id => calculated incentive so far (before leaver rule)
        foreach ($collections->groupBy('fos_id') as $fosId => $items) {
            $collection = round($items->sum('amount'), 2);
            $salary = $salaries[$fosId] ?? 0.0;
            $row = $this->baseRow($users[$fosId] ?? null, (int) $fosId, 'FOS', $salary, $collection);
            $row['details'] = ['bookings' => $items->pluck('booking_id')->unique()->values()->all()];

            if ($salary <= 0) {
                $row['note'] = 'No salary entered for this year so far';
            } else {
                $times = $collection / $salary;
                $slab = ($slabs['FOS'] ?? collect())
                    ->first(fn ($s) => $times >= (float) $s->from_times && ($s->to_times === null || $times < (float) $s->to_times));
                $multiplier = (float) ($slab->justification_multiplier ?? 4);
                $justification = $salary * $multiplier;
                $above = max(0, $collection - $justification);
                $percent = (float) ($slab->incentive_percent ?? 0);

                $row['performance_times'] = round($times, 2);
                $row['justification_multiplier'] = $multiplier;
                $row['justification_amount'] = round($justification, 2);
                $row['incentive_base'] = round($above, 2);
                $row['slab_percent'] = $percent;
                $row['ytd_incentive'] = round($above * $percent / 100, 2);
            }
            $fosIncentive[$fosId] = $row['ytd_incentive'];
            $rows->push($row);
        }

        // ---------- Managers ----------
        foreach (self::MANAGER_COLUMNS as $role => $column) {
            $roleSlabs = ($slabs[$role] ?? collect())->sortByDesc('justification_multiplier');
            if ($roleSlabs->isEmpty()) {
                $warnings[] = "No {$role} slabs are set for {$fy}.";
            }

            foreach ($collections->whereNotNull($column)->groupBy($column) as $managerId => $items) {
                // Team members: the manager plus everyone who sat under them in the months so far,
                // including people with no collection.
                $team = $teamSalaries[$column][(int) $managerId] ?? ['total' => 0.0, 'members' => []];
                $members = collect([(int) $managerId])->merge($team['members'])->filter()->unique()->values();
                $teamSalary = round(($salaries[$managerId] ?? 0) + $team['total'], 2);
                $teamCollection = round($items->sum('amount'), 2);

                // Team FOS incentive: each FOS's incentive, split by the share of their collection on this team's bookings.
                $teamFosIncentive = 0.0;
                foreach ($items->groupBy('fos_id') as $fosId => $fosItems) {
                    $fosTotal = $collections->where('fos_id', $fosId)->sum('amount');
                    if ($fosTotal > 0) {
                        $teamFosIncentive += ($fosIncentive[$fosId] ?? 0) * $fosItems->sum('amount') / $fosTotal;
                    }
                }

                $row = $this->baseRow($users[$managerId] ?? null, (int) $managerId, $role, $teamSalary, $teamCollection);
                $row['incentive_base'] = round($teamFosIncentive, 2);
                $row['details'] = [
                    'team_members' => $members->values()->all(),
                    'bookings' => $items->pluck('booking_id')->unique()->values()->all(),
                ];

                if ($teamSalary <= 0) {
                    $row['note'] = 'No salary entered for the team this year so far';
                } else {
                    $times = $teamCollection / $teamSalary;
                    $slab = $roleSlabs->first(fn ($s) => $times >= (float) $s->justification_multiplier);
                    $row['performance_times'] = round($times, 2);
                    if ($slab) {
                        $row['justification_multiplier'] = (float) $slab->justification_multiplier;
                        $row['justification_amount'] = round($teamSalary * (float) $slab->justification_multiplier, 2);
                        $row['slab_percent'] = (float) $slab->incentive_percent;
                        $row['ytd_incentive'] = round($teamFosIncentive * (float) $slab->incentive_percent / 100, 2);
                    } else {
                        $row['note'] = 'Team has not reached the first slab yet';
                    }
                }
                $rows->push($row);
            }
        }

        // ---------- Leavers, earlier quarters, payable ----------
        $rows = $rows->map(function ($row) use ($frozenBefore) {
            $row['previously_frozen'] = $frozenBefore[$row['user_id'].'|'.$row['role']] ?? 0.0;
            if (self::hasLeft($row)) {
                $row['payable'] = 0.0;
                $row['note'] = trim(($row['note'] ? $row['note'].'. ' : '').self::leftNote($row));
            } else {
                $row['payable'] = round(max(0, $row['ytd_incentive'] - $row['previously_frozen']), 2);
            }

            return $row;
        });

        $order = array_flip(self::ROLES);
        $rows = $rows->sortBy([fn ($a, $b) => $order[$a['role']] <=> $order[$b['role']], fn ($a, $b) => $b['payable'] <=> $a['payable'], fn ($a, $b) => strcmp($a['name'], $b['name'])])->values();

        return ['rows' => $rows, 'warnings' => $warnings];
    }

    /**
     * FY 2026-27 pool scheme for one quarter on its own. Nothing is saved.
     *
     * @return array{rows: Collection, warnings: array<string>}
     */
    public function calculatePool(string $fy, int $quarter): array
    {
        [$start, $end] = self::quarterOnly($fy, $quarter);
        $warnings = [];
        $rules = self::poolRules($fy, $quarter);
        $shares = $rules['shares'];

        $collections = $this->collectionsSoFar($start, $end); // one row per booking
        $users = DB::table('users')->select('id', 'name', 'employee_code', 'status', 'leaving_date')->get()->keyBy('id');

        $undated = DB::table('booking_brokerage_payments')->whereNull('deleted_at')
            ->where('bank_received_amount', '>', 0)->whereNull('bank_received_date')->count();
        if ($undated) {
            $warnings[] = "{$undated} payment entries have no bank receipt date, so their invoice date was used instead.";
        }

        $rows = collect();
        $managers = []; // column => manager id => ['revenue', 'pool', 'bookings', 'fos']
        $unassigned = ['TL' => 0.0, 'Sr. TL' => 0.0, 'CH' => 0.0];

        foreach ($collections->groupBy('fos_id') as $fosId => $items) {
            $revenue = round($items->sum('amount'), 2);
            $rate = self::poolRate($revenue, $rules['rates']);
            $pool = $revenue * $rate / 100;

            $row = $this->baseRow($users[$fosId] ?? null, (int) $fosId, 'FOS', 0.0, $revenue);
            $row['incentive_base'] = round($pool, 2);
            $row['slab_percent'] = $shares['FOS'];
            $row['ytd_incentive'] = round($pool * $shares['FOS'] / 100, 2);
            $row['note'] = 'Rate '.rtrim(rtrim(number_format($rate, 2), '0'), '.').'% on the whole revenue';
            $row['details'] = ['scheme' => 'pool', 'rate_percent' => $rate, 'bookings' => $items->pluck('booking_id')->unique()->values()->all()];
            $rows->push($row);

            // Each booking's part of this FOS's pool goes to the managers saved on that booking.
            foreach ($items as $item) {
                $bookingPool = $revenue > 0 ? $pool * $item->amount / $revenue : 0;
                foreach (self::MANAGER_COLUMNS as $role => $column) {
                    $managerId = $item->{$column};
                    if (! $managerId) {
                        $unassigned[$role] += $bookingPool * $shares[$role] / 100;
                        continue;
                    }
                    $m = &$managers[$role][$managerId];
                    $m['revenue'] = ($m['revenue'] ?? 0) + $item->amount;
                    $m['pool'] = ($m['pool'] ?? 0) + $bookingPool;
                    $m['bookings'][] = $item->booking_id;
                    $m['fos'][(int) $fosId] = (int) $fosId;
                    unset($m);
                }
            }
        }

        foreach ($managers as $role => $byManager) {
            foreach ($byManager as $managerId => $m) {
                $row = $this->baseRow($users[$managerId] ?? null, (int) $managerId, $role, 0.0, round($m['revenue'], 2));
                $row['incentive_base'] = round($m['pool'], 2);
                $row['slab_percent'] = $shares[$role];
                $row['ytd_incentive'] = round($m['pool'] * $shares[$role] / 100, 2);
                $row['details'] = ['scheme' => 'pool', 'team_members' => array_values($m['fos']), 'bookings' => array_values(array_unique($m['bookings']))];
                $rows->push($row);
            }
        }

        $notes = [];
        foreach ($unassigned as $role => $amount) {
            if ($amount >= 1) {
                $notes[] = 'Company keeps ₹'.number_format($amount, 0)." of the {$role} share: bookings with no {$role} (the FOS reports to someone higher). Nobody is paid it.";
            }
        }
        if (count($notes) > 1) {
            $notes[] = 'Company keeps ₹'.number_format(array_sum($unassigned), 0).' in all from missing levels this quarter.';
        }

        // Leavers get nothing. Each quarter stands alone, so nothing earlier is taken off.
        $rows = $rows->map(function ($row) {
            if (self::hasLeft($row)) {
                $row['payable'] = 0.0;
                $row['note'] = trim(($row['note'] ? $row['note'].'. ' : '').self::leftNote($row));
            } else {
                $row['payable'] = $row['ytd_incentive'];
            }

            return $row;
        });

        $order = array_flip(self::ROLES);
        $rows = $rows->sortBy([fn ($a, $b) => $order[$a['role']] <=> $order[$b['role']], fn ($a, $b) => $b['payable'] <=> $a['payable'], fn ($a, $b) => strcmp($a['name'], $b['name'])])->values();

        return ['rows' => $rows, 'warnings' => $warnings, 'notes' => $notes];
    }

    /** Saves and locks the quarter. Returns how many rows were frozen. */
    public function freeze(string $fy, int $quarter, int $byUserId): int
    {
        if ($this->isFrozen($fy, $quarter)) {
            throw new \RuntimeException(self::quarterLabel($quarter)." {$fy} is already frozen.");
        }
        $result = $this->calculate($fy, $quarter);

        return DB::transaction(function () use ($result, $fy, $quarter, $byUserId) {
            IncentivePayout::where('financial_year', $fy)->where('quarter', $quarter)->whereNull('frozen_at')->delete();
            $now = now();
            foreach ($result['rows'] as $row) {
                IncentivePayout::create([
                    'user_id' => $row['user_id'],
                    'financial_year' => $fy,
                    'quarter' => $quarter,
                    'role' => $row['role'],
                    'ytd_salary' => $row['ytd_salary'],
                    'ytd_collection' => $row['ytd_collection'],
                    'performance_times' => $row['performance_times'],
                    'justification_multiplier' => $row['justification_multiplier'],
                    'justification_amount' => $row['justification_amount'],
                    'incentive_base' => $row['incentive_base'],
                    'slab_percent' => $row['slab_percent'],
                    'ytd_incentive' => $row['ytd_incentive'],
                    'previously_frozen' => $row['previously_frozen'],
                    'payable' => $row['payable'],
                    'note' => $row['note'],
                    'details' => $row['details'],
                    'frozen_by' => $byUserId,
                    'frozen_at' => $now,
                ]);
            }

            return $result['rows']->count();
        });
    }

    /** Unlocks a quarter so it can be worked out again. Later quarters must be unlocked first. */
    public function unfreeze(string $fy, int $quarter): int
    {
        if (IncentivePayout::where('financial_year', $fy)->where('quarter', '>', $quarter)->whereNotNull('frozen_at')->exists()) {
            throw new \RuntimeException('A later quarter of this year is frozen. Unfreeze that one first.');
        }

        return IncentivePayout::where('financial_year', $fy)->where('quarter', $quarter)->delete();
    }

    private function baseRow($user, int $userId, string $role, float $salary, float $collection): array
    {
        return [
            'user_id' => $userId,
            'name' => $user->name ?? ('User #'.$userId),
            'employee_code' => $user->employee_code ?? '',
            'status' => $user->status ?? '',
            'leaving_date' => $user->leaving_date ?? null,
            'role' => $role,
            'ytd_salary' => round($salary, 2),
            'ytd_collection' => round($collection, 2),
            'performance_times' => 0.0,
            'justification_multiplier' => 0.0,
            'justification_amount' => 0.0,
            'incentive_base' => 0.0,
            'slab_percent' => 0.0,
            'ytd_incentive' => 0.0,
            'previously_frozen' => 0.0,
            'payable' => 0.0,
            'note' => null,
            'details' => [],
        ];
    }

    /** @return array<int, float> user_id => salary cost from April to the end of the quarter */
    private function salariesSoFar(string $fy, int $quarter): array
    {
        $months = array_slice(self::FY_MONTHS, 0, $quarter * 3);

        return DB::table('user_salaries')
            ->where('financial_year', $fy)
            ->whereIn(DB::raw('CAST(month AS UNSIGNED)'), $months)
            ->selectRaw('user_id, SUM(total_employee_cost) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /**
     * Salary of everyone under each TL / Sr. TL / CH, month by month, using the reporting chain
     * as it stood at the end of that month. Only sales people (FOS, TL, Sr. TL, CH) count.
     *
     * @return array<string, array<int, array{total: float, members: array<int>}>> column => manager id => team
     */
    private function teamSalariesSoFar(string $fy, int $quarter): array
    {
        $startYear = (int) substr($fy, 0, 4);
        $months = array_slice(self::FY_MONTHS, 0, $quarter * 3);

        $salesPeople = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->whereIn('roles.name', self::ROLES)
            ->pluck('model_has_roles.model_id')
            ->flip();

        $rows = DB::table('user_salaries')
            ->where('financial_year', $fy)
            ->whereIn(DB::raw('CAST(month AS UNSIGNED)'), $months)
            ->selectRaw('user_id, CAST(month AS UNSIGNED) as m, SUM(total_employee_cost) as total')
            ->groupBy('user_id', DB::raw('CAST(month AS UNSIGNED)'))
            ->get();

        $resolver = app(BookingTeamResolver::class);
        $teams = [];
        foreach ($rows as $row) {
            if (! isset($salesPeople[$row->user_id])) {
                continue;
            }
            $year = $row->m >= 4 ? $startYear : $startYear + 1;
            $date = \Carbon\Carbon::create($year, (int) $row->m, 1)->endOfMonth()->toDateString();
            $team = $this->teamCache[$row->user_id.'|'.$date] ??= $resolver->teamFor((int) $row->user_id, $date);
            foreach (self::MANAGER_COLUMNS as $column) {
                $managerId = $team[$column];
                if ($managerId && (int) $managerId !== (int) $row->user_id) {
                    $teams[$column][$managerId]['total'] = ($teams[$column][$managerId]['total'] ?? 0.0) + (float) $row->total;
                    $teams[$column][$managerId]['members'][(int) $row->user_id] = (int) $row->user_id;
                }
            }
        }
        foreach ($teams as $column => $byManager) {
            foreach ($byManager as $managerId => $team) {
                $teams[$column][$managerId]['members'] = array_values($team['members']);
            }
        }

        return $teams;
    }

    /** One row per booking: brokerage received (bank + TDS) between the dates, with the booking's team. */
    private function collectionsSoFar(string $start, string $end): Collection
    {
        return DB::table('booking_brokerage_payments as p')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->whereNull('p.deleted_at')
            ->whereNull('b.deleted_at')
            ->whereNotNull('b.sales_user_id')
            ->whereRaw('(COALESCE(p.bank_received_amount, 0) + COALESCE(p.tds_amount, 0)) > 0')
            ->whereRaw('COALESCE(p.bank_received_date, p.invoice_date) BETWEEN ? AND ?', [$start, $end])
            ->groupBy('b.id', 'b.sales_user_id', 'b.tl_user_id', 'b.sr_tl_user_id', 'b.ch_user_id')
            ->selectRaw('b.id as booking_id, b.sales_user_id as fos_id, b.tl_user_id, b.sr_tl_user_id, b.ch_user_id,
                SUM(COALESCE(p.bank_received_amount, 0) + COALESCE(p.tds_amount, 0)) as amount')
            ->get()
            ->map(function ($r) {
                $r->amount = (float) $r->amount;

                return $r;
            });
    }
}
