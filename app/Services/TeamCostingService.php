<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * KeyEarn > Team costing: what each sales team costs against the brokerage it brings in.
 *
 * Cost (owner, 2 Jan 2027; CTC is for this page only, incentives don't use it)
 * - Up to December 2026: the salary register (user_salaries.total_employee_cost), the same
 *   figure the 2025-26 incentive calculation uses.
 * - From January 2027: Annual CTC / 12 per month, using the CTC in force that month
 *   (employee_salary_histories by effective date, users.annual_ctc when there is no history),
 *   counted only for the days worked between the joining and leaving dates.
 * Only sales people (FOS, TL, Sr. TL, CH) count. A leader's team cost = the leader's own cost +
 * everyone who sat under them that month, even people who collected nothing. A month belongs to
 * the manager someone reported to on the 1st of it: a move during the month counts from the next
 * month, a move dated the 1st counts from that month.
 *
 * Collected = brokerage received before GST (bank amount + TDS), dated by the bank receipt date
 * (invoice date when missing), credited to the FOS and to the leaders saved on the booking.
 *
 * Times = collected / cost. Nothing is saved.
 */
class TeamCostingService
{
    public const ROLES = ['FOS', 'TL', 'Sr. TL', 'CH'];

    public const LEADER_COLUMNS = ['TL' => 'tl_user_id', 'Sr. TL' => 'sr_tl_user_id', 'CH' => 'ch_user_id'];

    /** From this month (yyyymm) the cost comes from CTC instead of the salary register. */
    public const CTC_FROM_MONTH = 202701;

    /** Teams collecting less than this many times their cost are shown in red (the 2025-26 incentive limit). */
    public const RED_BELOW_TIMES = 4;

    public const FY_MONTHS = [4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3];

    public const PERIODS = [
        'q1' => 'Q1 (Apr-Jun)',
        'q2' => 'Q2 (Jul-Sep)',
        'q3' => 'Q3 (Oct-Dec)',
        'q4' => 'Q4 (Jan-Mar)',
        'ytd2' => 'April to September',
        'ytd3' => 'April to December',
        'year' => 'Full year (April to March)',
    ];

    private array $teamCache = [];

    public function __construct(private BookingTeamResolver $resolver)
    {
    }

    public static function isCtcMonth(int $year, int $month): bool
    {
        return $year * 100 + $month >= self::CTC_FROM_MONTH;
    }

    /** register, ctc or mixed: where the cost of the period comes from */
    public static function source(string $fy, string $period): string
    {
        $kinds = array_unique(array_map(fn ($m) => self::isCtcMonth($m[0], $m[1]) ? 'ctc' : 'register', self::months($fy, $period)));

        return count($kinds) > 1 ? 'mixed' : $kinds[0];
    }

    /** @return array<int, array{0: int, 1: int}> [year, month] for each month in the period */
    public static function months(string $fy, string $period): array
    {
        $startYear = (int) substr($fy, 0, 4);
        [$from, $count] = match ($period) {
            'q1' => [0, 3], 'q2' => [3, 3], 'q3' => [6, 3], 'q4' => [9, 3],
            'ytd2' => [0, 6], 'ytd3' => [0, 9], default => [0, 12],
        };

        return array_map(fn ($m) => [$m >= 4 ? $startYear : $startYear + 1, $m], array_slice(self::FY_MONTHS, $from, $count));
    }

    /** @return array{0: string, 1: string} first and last date of the period */
    public static function dates(string $fy, string $period): array
    {
        $months = self::months($fy, $period);
        [$y1, $m1] = $months[0];
        [$y2, $m2] = end($months);

        return [Carbon::create($y1, $m1, 1)->toDateString(), Carbon::create($y2, $m2, 1)->endOfMonth()->toDateString()];
    }

    public function build(string $fy, string $period, ?int $teamId = null): array
    {
        $months = self::months($fy, $period);
        [$start, $end] = self::dates($fy, $period);
        $source = self::source($fy, $period);

        $users = DB::table('users')->whereNull('deleted_at')
            ->select('id', 'name', 'employee_code', 'status', 'joining_date', 'leaving_date', 'annual_ctc')
            ->get()->keyBy('id');
        $roleOf = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->whereIn('roles.name', self::ROLES)
            ->select('model_has_roles.model_id as id', 'roles.name')
            ->get()->groupBy('id')
            // someone with two sales roles shows the higher one
            ->map(fn ($g) => collect(array_reverse(self::ROLES))->first(fn ($r) => $g->pluck('name')->contains($r)))
            ->all();

        $flags = ['no_ctc' => [], 'no_salary' => [], 'no_joining' => [], 'exited_no_leaving' => []];
        $registerMonths = array_values(array_filter($months, fn ($m) => ! self::isCtcMonth($m[0], $m[1])));
        $ctcMonths = array_values(array_filter($months, fn ($m) => self::isCtcMonth($m[0], $m[1])));
        $costRows = array_merge(
            $registerMonths ? $this->registerCosts($fy, $registerMonths, $users, $roleOf, $flags) : [],
            $ctcMonths ? $this->ctcCosts($ctcMonths, $users, $roleOf, $flags) : [],
        );

        // ---------- Cost, month by month, with the team at that month's end ----------
        $people = [];
        $leaders = [];
        $latest = [];
        foreach ($costRows as [$uid, $year, $month, $amount]) {
            // The month goes to whoever they reported to on its 1st: a change during the month
            // counts from the next month (a change dated the 1st counts from that month).
            $team = $this->teamCache[$uid.'|'.$year.'|'.$month] ??= $this->resolver->teamFor($uid, Carbon::create($year, $month, 1)->toDateString());

            $p = $people[$uid] ??= $this->personRow($uid, $users[$uid] ?? null, $roleOf[$uid]);
            $p['cost'] += $amount;
            $key = $year * 100 + $month;
            if ($key >= ($latest[$uid] ?? 0)) {
                $latest[$uid] = $key;
                foreach (self::LEADER_COLUMNS as $col) {
                    $p[$col] = $team[$col] && (int) $team[$col] !== $uid ? (int) $team[$col] : null;
                }
            }
            $people[$uid] = $p;

            foreach (self::LEADER_COLUMNS as $col) {
                $lid = $team[$col] ? (int) $team[$col] : null;
                if ($lid && $lid !== $uid) {
                    $leaders[$lid]['member_cost'] = ($leaders[$lid]['member_cost'] ?? 0.0) + $amount;
                }
            }
        }

        // ---------- Collections ----------
        $collections = DB::table('booking_brokerage_payments as p')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->whereNull('p.deleted_at')
            ->whereNull('b.deleted_at')
            ->whereNotNull('b.sales_user_id')
            ->whereRaw('(COALESCE(p.bank_received_amount, 0) + COALESCE(p.tds_amount, 0)) > 0')
            ->whereRaw('COALESCE(p.bank_received_date, p.invoice_date) BETWEEN ? AND ?', [$start, $end])
            ->groupBy('b.id', 'b.sales_user_id', 'b.tl_user_id', 'b.sr_tl_user_id', 'b.ch_user_id')
            ->selectRaw('b.id as booking_id, b.sales_user_id as fos_id, b.tl_user_id, b.sr_tl_user_id, b.ch_user_id,
                SUM(COALESCE(p.bank_received_amount, 0) + COALESCE(p.tds_amount, 0)) as amount')
            ->get();

        foreach ($collections as $c) {
            $fid = (int) $c->fos_id;
            $p = $people[$fid] ??= $this->personRow($fid, $users[$fid] ?? null, $roleOf[$fid] ?? 'FOS');
            if (! isset($latest[$fid])) {
                // no cost in the period: place them by the team saved on the booking
                foreach (self::LEADER_COLUMNS as $col) {
                    $p[$col] ??= $c->{$col} && (int) $c->{$col} !== $fid ? (int) $c->{$col} : null;
                }
            }
            $p['collection'] += (float) $c->amount;
            $p['bookings'][(int) $c->booking_id] = true;
            $people[$fid] = $p;

            foreach (array_unique(array_filter([$c->tl_user_id, $c->sr_tl_user_id, $c->ch_user_id])) as $lid) {
                $lid = (int) $lid;
                $leaders[$lid]['collection'] = ($leaders[$lid]['collection'] ?? 0.0) + (float) $c->amount;
                $leaders[$lid]['bookings'][(int) $c->booking_id] = true;
            }
        }

        // leaders who only appear on bookings still need a person row
        foreach (array_keys($leaders) as $lid) {
            $people[$lid] ??= $this->personRow($lid, $users[$lid] ?? null, $roleOf[$lid] ?? 'TL');
        }

        // ---------- Finish each person ----------
        foreach ($people as $id => $p) {
            $p['cost'] = round($p['cost'], 2);
            $p['collection'] = round($p['collection'], 2);
            $p['bookings'] = count($p['bookings']);
            $p['is_leader'] = isset($leaders[$id]);
            $l = $leaders[$id] ?? [];
            $p['team_cost'] = round($p['cost'] + ($l['member_cost'] ?? 0), 2);
            $p['team_collection'] = round($p['is_leader'] ? ($l['collection'] ?? 0) : $p['collection'], 2);
            $p['team_bookings'] = $p['is_leader'] ? count($l['bookings'] ?? []) : $p['bookings'];
            $p['times'] = $p['team_cost'] > 0 ? round($p['team_collection'] / $p['team_cost'], 2) : null;
            $p['parent_id'] = $p['tl_user_id'] ?? $p['sr_tl_user_id'] ?? $p['ch_user_id'];
            foreach (self::LEADER_COLUMNS as $col) {
                $p[$col.'_name'] = $p[$col] ? ($users[$p[$col]]->name ?? '') : '';
            }
            $people[$id] = $p;
        }

        // a parent must exist and must not point back down (bad data): otherwise the person sits at the top
        foreach ($people as $id => $p) {
            $seen = [$id => true];
            $cur = $p['parent_id'];
            while ($cur && isset($people[$cur]) && ! isset($seen[$cur])) {
                $seen[$cur] = true;
                $cur = $people[$cur]['parent_id'];
            }
            if (! $p['parent_id'] || ! isset($people[$p['parent_id']]) || ($cur && isset($seen[$cur]))) {
                $people[$id]['parent_id'] = null;
            }
        }

        // ---------- Tree ----------
        $children = [];
        foreach ($people as $id => $p) {
            $children[$p['parent_id'] ?? 0][] = $id;
        }
        $order = array_flip(self::ROLES);
        $sort = function (array $ids) use ($people, $order) {
            usort($ids, fn ($a, $b) => [$order[$people[$b]['role']] ?? 0, $people[$b]['team_cost'], $people[$b]['team_collection']]
                <=> [$order[$people[$a]['role']] ?? 0, $people[$a]['team_cost'], $people[$a]['team_collection']]);

            return $ids;
        };
        foreach ($children as $k => $ids) {
            $children[$k] = $sort($ids);
        }

        // Dropdown: every leader, CH first
        $teamOptions = collect($people)->filter(fn ($p) => $p['is_leader'])
            ->sortBy([fn ($a, $b) => ($order[$b['role']] ?? 0) <=> ($order[$a['role']] ?? 0), fn ($a, $b) => strcmp($a['name'], $b['name'])])
            ->map(fn ($p) => ['id' => $p['user_id'], 'label' => $p['name'].' ('.$p['role'].')'])->values()->all();

        if ($teamId && isset($people[$teamId])) {
            $roots = [$teamId];
            $summary = [
                'cost' => $people[$teamId]['team_cost'],
                'collection' => $people[$teamId]['team_collection'],
                'people' => $this->countBelow($teamId, $children) + 1,
            ];
        } else {
            $teamId = null;
            $roots = $children[0] ?? [];
            $summary = [
                'cost' => round(array_sum(array_column($people, 'cost')), 2),
                'collection' => round($collections->sum(fn ($c) => (float) $c->amount), 2),
                'people' => count($people),
            ];
        }
        $summary['times'] = $summary['cost'] > 0 ? round($summary['collection'] / $summary['cost'], 2) : null;

        $undated = DB::table('booking_brokerage_payments')->whereNull('deleted_at')
            ->where('bank_received_amount', '>', 0)->whereNull('bank_received_date')
            ->whereBetween('invoice_date', [$start, $end])->count();

        return [
            'fy' => $fy,
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'source' => $source,
            'team_id' => $teamId,
            'team_options' => $teamOptions,
            'summary' => $summary,
            'people' => $people,
            'children' => $children,
            'roots' => $roots,
            'flags' => array_map(fn ($list) => array_values(array_unique($list)), $flags),
            'undated_payments' => $undated,
        ];
    }

    /** @return array<int, array{0: int, 1: int, 2: int, 3: float}> [user, year, month, amount] */
    /**
     * Salary register rows for the months, as entered (the same figure the incentive uses).
     * Flags sales people who worked in a month (joining to leaving date) but have no row for it.
     */
    private function registerCosts(string $fy, array $months, $users, array $roleOf, array &$flags): array
    {
        $monthNumbers = array_map(fn ($m) => $m[1], $months);
        $startYear = (int) substr($fy, 0, 4);

        $rows = DB::table('user_salaries')
            ->where('financial_year', $fy)
            ->whereIn(DB::raw('CAST(month AS UNSIGNED)'), $monthNumbers)
            ->selectRaw('user_id, CAST(month AS UNSIGNED) as m, SUM(total_employee_cost) as total')
            ->groupBy('user_id', DB::raw('CAST(month AS UNSIGNED)'))
            ->get()
            ->filter(fn ($r) => isset($roleOf[(int) $r->user_id]) && (float) $r->total != 0)
            ->map(fn ($r) => [(int) $r->user_id, $r->m >= 4 ? $startYear : $startYear + 1, (int) $r->m, (float) $r->total])
            ->values()->all();

        $has = [];
        foreach ($rows as [$uid, , $m]) {
            $has[$uid][$m] = true;
        }
        foreach ($roleOf as $uid => $role) {
            $u = $users[$uid] ?? null;
            if (! $u || in_array($u->status, ['Exited', 'Inactive', 'Onboarding'], true) && ! $u->leaving_date && ! isset($has[$uid])) {
                continue; // left (or not started) with no dates: nothing to check against
            }
            foreach ($months as [$year, $month]) {
                $mStart = Carbon::create($year, $month, 1);
                $worked = (! $u->joining_date || Carbon::parse($u->joining_date)->lte($mStart->copy()->endOfMonth()))
                    && (! $u->leaving_date || Carbon::parse($u->leaving_date)->gte($mStart));
                if ($worked && ! isset($has[$uid][$month])) {
                    $flags['no_salary'][$uid] = $u->name;
                    break;
                }
            }
        }

        return $rows;
    }

    /** Annual CTC / 12 for the days worked in each month, with the CTC in force that month. */
    private function ctcCosts(array $months, $users, array $roleOf, array &$flags): array
    {
        $history = DB::table('employee_salary_histories')
            ->whereIn('user_id', array_keys($roleOf))
            ->orderBy('effective_from')->orderBy('id')
            ->get(['user_id', 'annual_ctc', 'effective_from'])
            ->groupBy('user_id');

        [$y1, $m1] = $months[0];
        [$y2, $m2] = end($months);
        $periodStart = Carbon::create($y1, $m1, 1);
        $periodEnd = Carbon::create($y2, $m2, 1)->endOfMonth();

        $rows = [];
        foreach ($roleOf as $uid => $role) {
            $u = $users[$uid] ?? null;
            if (! $u) {
                continue;
            }
            $joined = $u->joining_date ? Carbon::parse($u->joining_date) : null;
            $left = $u->leaving_date ? Carbon::parse($u->leaving_date) : null;
            if (($joined && $joined->gt($periodEnd)) || ($left && $left->lt($periodStart))) {
                continue; // not with us in this period
            }
            if (in_array($u->status, ['Exited', 'Inactive'], true) && ! $left) {
                $flags['exited_no_leaving'][$uid] = $u->name;
                continue; // cannot tell until when they cost us
            }
            if (! $joined) {
                $flags['no_joining'][$uid] = $u->name; // counted from the start of the period
            }

            foreach ($months as [$year, $month]) {
                $mStart = Carbon::create($year, $month, 1);
                $mEnd = $mStart->copy()->endOfMonth()->startOfDay();
                $from = $joined && $joined->gt($mStart) ? $joined : $mStart;
                $to = $left && $left->lt($mEnd) ? $left : $mEnd;
                if ($from->gt($to)) {
                    continue;
                }
                $annual = $this->ctcOn($history[$uid] ?? collect(), $to->toDateString(), (float) $u->annual_ctc);
                if ($annual <= 0) {
                    $flags['no_ctc'][$uid] = $u->name;
                    continue;
                }
                $days = (int) round(abs($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()))) + 1;
                $rows[] = [(int) $uid, $year, $month, round($annual / 12 * $days / $mStart->daysInMonth, 2)];
            }
        }

        return $rows;
    }

    /** CTC in force on a date: the latest history row from on or before it, else the first row, else the profile CTC. */
    private function ctcOn($rows, string $date, float $fallback): float
    {
        $row = $rows->filter(fn ($r) => substr((string) $r->effective_from, 0, 10) <= $date)->last() ?? $rows->first();

        return $row && (float) $row->annual_ctc > 0 ? (float) $row->annual_ctc : $fallback;
    }

    private function countBelow(int $id, array $children): int
    {
        $n = 0;
        foreach ($children[$id] ?? [] as $c) {
            $n += 1 + $this->countBelow($c, $children);
        }

        return $n;
    }

    private function personRow(int $id, $user, string $role): array
    {
        return [
            'user_id' => $id,
            'name' => $user->name ?? ('User #'.$id),
            'employee_code' => $user->employee_code ?? '',
            'status' => $user->status ?? '',
            'role' => $role,
            'cost' => 0.0,
            'collection' => 0.0,
            'bookings' => [],
            'tl_user_id' => null,
            'sr_tl_user_id' => null,
            'ch_user_id' => null,
        ];
    }
}
