<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Developer;
use App\Models\Project;
use App\Models\User;
use App\Traits\UserHierarchyTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * KeyBookings home: the booking numbers and lists people look at every day, on one page.
 *
 * Same rules as the Bookings page, so the figures match it:
 * - Superadmin, Super Admin, Admin, CRM and Accounts see every booking; everyone else sees
 *   their own and their team's (UserHierarchyTrait).
 * - Deleted bookings are left out; agreement value and revenue leave out cancelled bookings.
 * - Financial year = April to March; only years that have bookings are offered.
 * - Invoiced totals already count credit notes as minus (BookingPaymentSummary).
 */
class BookingDashboardController extends Controller
{
    use UserHierarchyTrait;

    public function __construct()
    {
        $this->middleware('permission:booking-view');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $seesAll = $user->hasAnyRole(self::bookingFullAccessRoles());
        $teamIds = $seesAll ? null : $this->getAccessibleUserIds($user);
        $today = now()->startOfDay();

        $base = fn () => Booking::query()->when($teamIds !== null, fn ($q) => $q->whereIn('bookings.sales_user_id', $teamIds));
        $live = fn ($q) => $q->where('bookings.booking_confirm', '<>', 'cancelled');

        // Financial years that have bookings (same list as the Bookings page), newest first
        $years = Booking::whereNotNull('booking_date')->where('booking_date', '>=', '2000-01-01')
            ->selectRaw('DISTINCT IF(MONTH(booking_date) >= 4, YEAR(booking_date), YEAR(booking_date) - 1) AS fy')
            ->pluck('fy')->map(fn ($y) => (int) $y)->sortDesc()->values()->all();
        $currentFy = $today->month >= 4 ? $today->year : $today->year - 1;
        $defaultFy = in_array($currentFy, $years, true) ? $currentFy : ($years[0] ?? $currentFy);

        $asked = $request->query('fy');
        $fy = $asked === 'all' ? null : (in_array((int) $asked, $years, true) ? (int) $asked : $defaultFy);
        $start = $fy ? Carbon::create($fy, 4, 1)->startOfDay() : null;
        $end = $fy ? Carbon::create($fy + 1, 3, 31)->endOfDay() : null;
        $inPeriod = fn () => $base()->when($fy, fn ($q) => $q->whereBetween('bookings.booking_date', [$start->toDateString(), $end->toDateString()]));

        // Headline totals: the same sums as the tiles on the Bookings page
        $t = $inPeriod()->toBase()->selectRaw("
                COUNT(*) AS bookings,
                SUM(booking_confirm = 'approved') AS approved,
                SUM(booking_confirm = 'pending' OR booking_confirm IS NULL) AS pending,
                SUM(booking_confirm = 'cancelled') AS cancelled,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN agreement_value ELSE 0 END) AS agreement,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN final_revenue ELSE 0 END) AS revenue,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN total_invoice_amount ELSE 0 END) AS invoiced,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN total_grand_invoice_amount ELSE 0 END) AS invoiced_gst,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN total_received_amount ELSE 0 END) AS received,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN tds_amount ELSE 0 END) AS tds,
                SUM(CASE WHEN booking_confirm <> 'cancelled' THEN pending_collection_amount ELSE 0 END) AS pending_collection,
                SUM(booking_confirm = 'approved' AND (invoice_raised = 0 OR invoice_raised IS NULL)) AS not_invoiced,
                SUM(booking_confirm = 'approved' AND payment_status = 'completed') AS paid_completed,
                SUM(booking_confirm = 'approved' AND payment_status = 'partial') AS paid_partial,
                SUM(booking_confirm = 'approved' AND (payment_status = 'pending' OR payment_status IS NULL)) AS paid_pending
            ")->first();
        $totals = collect((array) $t)->map(fn ($v) => (float) $v)->all();
        $totals['live'] = $totals['bookings'] - $totals['cancelled'];

        // This month (always the calendar month, whatever year is picked)
        $month = $base()->where(fn ($q) => $live($q))
            ->whereBetween('booking_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
            ->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(agreement_value), 0) AS agreement, COALESCE(SUM(final_revenue), 0) AS revenue')->first();

        // Same point of last year, for the current year only (e.g. 1 Apr – 2 Jan vs 1 Apr – 2 Jan last year)
        $vsLast = null;
        if ($fy === $currentFy) {
            // Count = every booking (as on the Bookings page); money leaves out cancelled
            $row = fn ($from, $to) => $base()->whereBetween('booking_date', [$from->toDateString(), $to->toDateString()])
                ->toBase()->selectRaw("COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN booking_confirm <> 'cancelled' THEN agreement_value ELSE 0 END), 0) AS agreement,
                    COALESCE(SUM(CASE WHEN booking_confirm <> 'cancelled' THEN final_revenue ELSE 0 END), 0) AS revenue")->first();
            $now = $row($start, $today);
            $then = $row($start->copy()->subYear(), $today->copy()->subYear());
            $vsLast = ['now' => $now, 'then' => $then, 'to' => $today];
        }

        // Month by month (one FY) or year by year (all years); cancelled left out
        if ($fy) {
            $rows = $inPeriod()->where(fn ($q) => $live($q))->toBase()
                ->selectRaw('YEAR(booking_date) AS y, MONTH(booking_date) AS m, COUNT(*) AS n, SUM(agreement_value) AS agreement, SUM(final_revenue) AS revenue')
                ->groupBy('y', 'm')->get()->keyBy(fn ($r) => $r->y.'-'.$r->m);
            $trend = collect(range(0, 11))->map(function ($i) use ($start, $rows, $today) {
                $d = $start->copy()->addMonthsNoOverflow($i);
                $r = $rows->get($d->year.'-'.$d->month);

                return [
                    'label' => $d->format('M'), 'sub' => $d->format('M Y'), 'future' => $d->gt($today),
                    'from' => $d->toDateString(), 'to' => $d->copy()->endOfMonth()->toDateString(),
                    'n' => (int) ($r->n ?? 0), 'agreement' => (float) ($r->agreement ?? 0), 'revenue' => (float) ($r->revenue ?? 0),
                ];
            });
            $quarters = $trend->chunk(3)->values()->map(fn ($c, $i) => [
                'label' => 'Q'.($i + 1), 'sub' => $c->first()['label'].' – '.$c->last()['label'],
                'n' => $c->sum('n'), 'agreement' => $c->sum('agreement'), 'revenue' => $c->sum('revenue'),
            ]);
        } else {
            $rows = $base()->where(fn ($q) => $live($q))->whereNotNull('booking_date')->where('booking_date', '>=', '2000-01-01')->toBase()
                ->selectRaw('IF(MONTH(booking_date) >= 4, YEAR(booking_date), YEAR(booking_date) - 1) AS fy, COUNT(*) AS n, SUM(agreement_value) AS agreement, SUM(final_revenue) AS revenue')
                ->groupBy('fy')->get()->keyBy('fy');
            $trend = collect($years)->sort()->values()->map(fn ($y) => [
                'label' => 'FY '.substr($y, -2).'-'.substr($y + 1, -2), 'sub' => 'FY '.$y.'-'.substr($y + 1, -2), 'future' => false, 'fy' => $y,
                'n' => (int) ($rows->get($y)->n ?? 0), 'agreement' => (float) ($rows->get($y)->agreement ?? 0), 'revenue' => (float) ($rows->get($y)->revenue ?? 0),
            ]);
            $quarters = collect();
        }

        // Leaderboards (cancelled left out)
        $top = function (string $col) use ($inPeriod, $live) {
            return $inPeriod()->where(fn ($q) => $live($q))->toBase()
                ->selectRaw("{$col} AS k, COUNT(*) AS n, SUM(agreement_value) AS agreement, SUM(final_revenue) AS revenue")
                ->groupBy($col)->orderByDesc('revenue')->orderByDesc('n')->get();
        };
        $names = function ($rows, $model) {
            $map = $model::withoutGlobalScopes()->whereIn('id', $rows->pluck('k')->filter())->pluck('name', 'id');

            return $rows->map(function ($r) use ($map) {
                $r->name = $r->k ? ($map[$r->k] ?? 'Unknown #'.$r->k) : 'Not set';

                return $r;
            });
        };
        $board = [
            'project' => ['label' => 'Projects', 'rows' => $names($top('project_id'), Project::class), 'link' => 'project'],
            'developer' => ['label' => 'Developers', 'rows' => $names($top('developer_id'), Developer::class), 'link' => 'developer'],
            'fos' => ['label' => 'Sales people', 'rows' => $names($top('sales_user_id'), User::class), 'link' => 'fos'],
            'ch' => ['label' => 'Cluster heads', 'rows' => $names($top('ch_user_id'), User::class), 'link' => 'ch'],
            'source' => ['label' => 'Lead sources', 'rows' => $inPeriod()->where(fn ($q) => $live($q))->toBase()
                ->selectRaw("COALESCE(NULLIF(TRIM(lead_source), ''), 'Not set') AS name, COUNT(*) AS n, SUM(agreement_value) AS agreement, SUM(final_revenue) AS revenue")
                ->groupBy('name')->orderByDesc('n')->get()
                ->map(function ($r) { $r->k = $r->name === 'Not set' ? null : $r->name; return $r; }), 'link' => 'source'],
            'config' => ['label' => 'Flat type', 'rows' => $inPeriod()->where(fn ($q) => $live($q))->toBase()
                ->selectRaw("COALESCE(NULLIF(TRIM(configuration), ''), 'Not set') AS name, COUNT(*) AS n, SUM(agreement_value) AS agreement, SUM(final_revenue) AS revenue")
                ->groupBy('name')->orderByDesc('n')->get()
                ->map(function ($r) { $r->k = null; return $r; }), 'link' => null],
        ];
        // A sales person with no team has nothing to compare: hide the people boards
        if (! $seesAll && count($teamIds) <= 1) {
            unset($board['fos'], $board['ch']);
        }
        $board = array_filter($board, fn ($b) => $b['rows']->count());

        // To act on
        $waiting = $base()->with(['project', 'user'])->where(fn ($q) => $q->where('booking_confirm', 'pending')->orWhereNull('booking_confirm'))
            ->orderByDesc('booking_date')->orderByDesc('id')->limit(8)->get();
        $waitingCount = $base()->where(fn ($q) => $q->where('booking_confirm', 'pending')->orWhereNull('booking_confirm'))->count();
        $recent = $inPeriod()->with(['project', 'developer', 'user'])->orderByDesc('booking_date')->orderByDesc('id')->limit(8)->get();

        // Projects, developers and missing ladders (company-wide masters, for people who manage them)
        $masters = null;
        if ($user->can('project-view') || $user->can('developer-view')) {
            $from = $fy ? $start->toDateString() : null;
            $to = $fy ? $end->toDateString() : null;
            // A ladder counts when it is active and its dates overlap the period picked
            $overlaps = fn ($q, $s, $e) => $q->where('status', 1)->when($from, fn ($w) => $w->whereDate($s, '<=', $to)->whereDate($e, '>=', $from));
            $booked = fn ($col) => $inPeriod()->where(fn ($q) => $live($q))->whereNotNull($col)->distinct()->pluck($col)->map(fn ($v) => (int) $v)->flip();
            $bookedProjects = $booked('project_id');
            $bookedDevelopers = $booked('developer_id');

            $projects = Project::with('developer:id,name')->get(['id', 'name', 'status', 'developer_id']);
            $withSite = \App\Models\ProjectLadder::query()->where(fn ($q) => $overlaps($q, 'project_s_date', 'project_e_date'))
                ->distinct()->pluck('project_id')->map(fn ($v) => (int) $v)->flip();
            $developers = Developer::get(['id', 'name', 'status']);
            $withAop = \App\Models\DeveloperLadder::query()->where(fn ($q) => $overlaps($q, 'aop_s_date', 'aop_e_date'))
                ->distinct()->pluck('developer_id')->map(fn ($v) => (int) $v)->flip();

            // Missing = active (or booked in the period) and no ladder for the period; booked ones first
            $missing = function ($rows, $has, $booked) {
                return $rows->filter(fn ($r) => ((int) $r->status === 1 || $booked->has($r->id)) && ! $has->has($r->id))
                    ->sortBy(fn ($r) => ($booked->has($r->id) ? '0' : '1').strtolower($r->name))
                    ->map(function ($r) use ($booked) { $r->booked = $booked->has($r->id); return $r; })->values();
            };
            $masters = [
                'projects' => $projects->count(),
                'projects_active' => $projects->where('status', 1)->count(),
                'projects_booked' => $bookedProjects->count(),
                'developers' => $developers->count(),
                'developers_active' => $developers->where('status', 1)->count(),
                'developers_booked' => $bookedDevelopers->count(),
                'no_site' => $missing($projects, $withSite, $bookedProjects),
                'no_aop' => $missing($developers, $withAop, $bookedDevelopers),
            ];
        }

        $scope = $seesAll ? 'All bookings' : ($teamIds && count($teamIds) > 1 ? 'You and your team' : 'Your bookings');

        return view('booking.dashboard', compact('years', 'fy', 'start', 'end', 'today', 'totals', 'month', 'vsLast',
            'trend', 'quarters', 'board', 'waiting', 'waitingCount', 'recent', 'scope', 'seesAll', 'currentFy', 'masters'));
    }
}
