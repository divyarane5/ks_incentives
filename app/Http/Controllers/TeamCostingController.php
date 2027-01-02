<?php

namespace App\Http\Controllers;

use App\Services\TeamCostingService as T;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** KeyEarn > Incentives > Team costing: each team's cost against what it collected. Admin and Super Admin only. */
class TeamCostingController extends Controller
{
    public function __construct(private T $service)
    {
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->can('team-costing-view'), 403);
        [$fy, $period, $team] = $this->filters($request);

        return view('incentives.team-costing', [
            'years' => $this->financialYears(),
            'data' => $this->service->build($fy, $period, $team),
        ]);
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->can('team-costing-view'), 403);
        [$fy, $period, $team] = $this->filters($request);
        $data = $this->service->build($fy, $period, $team);

        $ids = [];
        $walk = function ($id) use (&$walk, &$ids, $data) {
            $ids[] = $id;
            foreach ($data['children'][$id] ?? [] as $c) {
                $walk($c);
            }
        };
        foreach ($data['roots'] as $r) {
            $walk($r);
        }

        return response()->streamDownload(function () use ($ids, $data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee code', 'Name', 'Role', 'Status', 'TL', 'Sr. TL', 'CH', 'Own cost', 'Own collection',
                'Team cost', 'Team collection', 'Times (team)', 'Bookings (team)']);
            foreach ($ids as $id) {
                $p = $data['people'][$id];
                fputcsv($out, [$p['employee_code'], $p['name'], $p['role'], $p['status'], $p['tl_user_id_name'], $p['sr_tl_user_id_name'],
                    $p['ch_user_id_name'], $p['cost'], $p['collection'], $p['team_cost'], $p['team_collection'], $p['times'], $p['team_bookings']]);
            }
            fclose($out);
        }, "team-costing-{$fy}-{$period}.csv", ['Content-Type' => 'text/csv']);
    }

    private function filters(Request $request): array
    {
        $years = $this->financialYears();
        $fy = $request->input('fy', $this->currentFy());
        if (! in_array($fy, $years, true)) {
            $fy = $years[0];
        }
        $period = $request->input('period', $this->currentPeriod($fy));
        if (! isset(T::PERIODS[$period])) {
            $period = 'year';
        }
        $team = $request->integer('team') ?: null;

        return [$fy, $period, $team];
    }

    private function currentFy(): string
    {
        $y = (int) now()->format('Y') - ((int) now()->format('n') < 4 ? 1 : 0);

        return sprintf('%d-%02d', $y, ($y + 1) % 100);
    }

    private function currentPeriod(string $fy): string
    {
        if ($fy !== $this->currentFy()) {
            return 'year';
        }
        $m = (int) now()->format('n');

        return $m >= 4 && $m <= 6 ? 'q1' : ($m >= 7 && $m <= 9 ? 'q2' : ($m >= 10 ? 'q3' : 'q4'));
    }

    /** Years with salaries or bookings, plus the current one, newest first. */
    private function financialYears(): array
    {
        return DB::table('user_salaries')->distinct()->pluck('financial_year')
            ->push($this->currentFy())
            ->filter(fn ($y) => preg_match('/^\d{4}-\d{2}$/', (string) $y))
            ->unique()->sortDesc()->values()->all();
    }
}
