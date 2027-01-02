@extends('layouts.app')

@section('content')
@php
    use App\Services\TeamCostingService as T;
    // Indian grouping: 12,34,567
    $inr = function ($v) {
        $n = (string) round(abs((float) $v));
        $last3 = substr($n, -3);
        $rest = substr($n, 0, -3);
        $out = $rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3 : $last3;
        return ((float) $v < 0 ? '-' : '').$out;
    };
    $children = $data['children'];
    $countBelow = function ($id) use (&$countBelow, $children) {
        $n = 0;
        foreach ($children[$id] ?? [] as $c) { $n += 1 + $countBelow($c); }
        return $n;
    };
    $s = $data['summary'];
    $red = T::RED_BELOW_TIMES;
    $fmtDate = fn ($d) => \Carbon\Carbon::parse($d)->format('d M Y');
    $flagLabels = [
        'no_ctc' => 'No CTC entered (cost counted as ₹0)',
        'no_salary' => 'Worked but no salary in the salary register for one or more months (those months counted as ₹0)',
        'no_joining' => 'No joining date (counted from the start of the period)',
        'exited_no_leaving' => 'Marked left but no leaving date (no CTC cost counted from January 2027)',
    ];
@endphp
<style>
    .tc-tiles { display: grid; grid-template-columns: repeat(2, 1fr); gap: .75rem; }
    @media (min-width: 768px) { .tc-tiles { grid-template-columns: repeat(4, 1fr); } }
    .tc-tile { background: #fff; border-radius: .5rem; padding: .85rem 1rem; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
    .tc-tile .l { color: #8592a3; font-size: .78rem; }
    .tc-tile .v { font-size: 1.25rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .tc-node, .tc-leaf { background: #fff; border-radius: .5rem; margin-bottom: .5rem; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
    .tc-node > summary { list-style: none; cursor: pointer; padding: .75rem 1rem; display: flex; flex-wrap: wrap; gap: .5rem 1rem; justify-content: space-between; align-items: center; }
    .tc-node > summary::-webkit-details-marker { display: none; }
    .tc-node > summary::before { content: '▸'; color: #8592a3; margin-right: -.5rem; }
    .tc-node[open] > summary::before { content: '▾'; }
    .tc-leaf { padding: .6rem 1rem; display: flex; flex-wrap: wrap; gap: .5rem 1rem; justify-content: space-between; align-items: center; }
    .tc-body { padding: 0 .5rem .5rem 1.25rem; border-top: 1px solid #f0f1f3; padding-top: .5rem; }
    .tc-body .tc-node, .tc-body .tc-leaf { box-shadow: none; border: 1px solid #eceef1; }
    .tc-who { flex: 1 1 14rem; min-width: 0; }
    .tc-name { font-weight: 600; margin-right: .35rem; }
    .tc-sub { display: block; color: #8592a3; font-size: .78rem; }
    .tc-own { color: #8592a3; font-size: .78rem; margin: 0 0 .5rem .25rem; }
    .tc-nums { display: flex; gap: 1rem; font-variant-numeric: tabular-nums; font-size: .9rem; }
    .tc-nums > div { min-width: 5.5rem; text-align: right; }
    .tc-nums .l { display: block; color: #8592a3; font-size: .72rem; }
    .tc-times { font-weight: 600; padding: .05rem .45rem; border-radius: .35rem; }
    .tc-red { background: #ffe0db; color: #d9381e; }
    .tc-ok { background: #dff5e3; color: #1f8a3b; }
    .tc-none { color: #8592a3; font-weight: 400; }
    @media (max-width: 575px) { .tc-nums { width: 100%; justify-content: space-between; } .tc-nums > div { min-width: 0; text-align: left; } }
</style>
<div class="container-xxl container-p-y">
    <h4 class="fw-bold mb-1"><span class="text-muted fw-light">KeyEarn /</span> Team costing</h4>
    <p class="text-muted mb-3">
        What each team cost and what it collected, {{ $fmtDate($data['start']) }} to {{ $fmtDate($data['end']) }}.
        Times = collected ÷ cost.
    </p>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('team-costing.index') }}" class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label">Financial year</label>
                    <select name="fy" class="form-select" onchange="this.form.submit()">
                        @foreach ($years as $y)<option value="{{ $y }}" @selected($y === $data['fy'])>{{ $y }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Period</label>
                    <select name="period" class="form-select" onchange="this.form.submit()">
                        @foreach (T::PERIODS as $k => $label)<option value="{{ $k }}" @selected($k === $data['period'])>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label">Team</label>
                    <select name="team" class="form-select" onchange="this.form.submit()">
                        <option value="">All teams</option>
                        @foreach ($data['team_options'] as $o)<option value="{{ $o['id'] }}" @selected($o['id'] === $data['team_id'])>{{ $o['label'] }}</option>@endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 text-md-end">
                    <a class="btn btn-outline-secondary w-100 w-md-auto" href="{{ route('team-costing.export', request()->only('fy', 'period', 'team')) }}">Download CSV</a>
                </div>
            </form>
        </div>
    </div>

    @php $pool = strcmp($data['fy'], '2026-27') >= 0; @endphp
    <div class="alert alert-secondary py-2 small">
        @if ($data['source'] === 'register')
            <strong>Cost: the salary register</strong> (monthly employee cost), the same figure the incentive calculation uses.
        @elseif ($data['source'] === 'ctc')
            <strong>Cost: Annual CTC ÷ 12</strong> per month, using the CTC in force that month and only the days worked (joining to leaving date).
        @else
            <strong>Cost: salary register up to December 2026, then Annual CTC ÷ 12 from January 2027</strong>
            (CTC in force that month, only the days worked). This period mixes both.
        @endif
        @if ($pool)
            The {{ $data['fy'] }} incentive scheme is paid on revenue slabs and doesn't use salary or CTC, so the colours are for information only.
        @else
            Red means the team collected less than {{ $red }} times its cost, the incentive limit.
            The incentive counts from April, so pick an "April to" period to compare with it.
        @endif
    </div>

    <div class="tc-tiles mb-3">
        <div class="tc-tile"><div class="l">{{ $data['team_id'] ? 'Team cost' : 'Sales team cost' }}</div><div class="v">₹{{ $inr($s['cost']) }}</div></div>
        <div class="tc-tile"><div class="l">Collected</div><div class="v">₹{{ $inr($s['collection']) }}</div></div>
        <div class="tc-tile"><div class="l">Times</div><div class="v">
            @if ($s['times'] === null) — @else
            <span class="tc-times {{ $s['times'] < $red ? 'tc-red' : 'tc-ok' }}">{{ rtrim(rtrim(number_format($s['times'], 2), '0'), '.') }}x</span>
            @endif
        </div></div>
        <div class="tc-tile"><div class="l">People</div><div class="v">{{ $s['people'] }}</div></div>
    </div>

    @php $flagged = array_filter($data['flags']); @endphp
    @if ($flagged || $data['undated_payments'])
        <details class="card mb-3">
            <summary class="card-body py-2 text-warning" style="cursor:pointer">
                Check these ({{ array_sum(array_map('count', $flagged)) + ($data['undated_payments'] ? 1 : 0) }})
            </summary>
            <div class="card-body pt-0 small">
                @foreach ($flagged as $key => $names)
                    <div class="mb-2"><strong>{{ $flagLabels[$key] }}:</strong> {{ implode(', ', $names) }}</div>
                @endforeach
                @if ($data['undated_payments'])
                    <div>{{ $data['undated_payments'] }} payments in this period have no bank receipt date, so the invoice date was used.</div>
                @endif
            </div>
        </details>
    @endif

    @forelse ($data['roots'] as $root)
        @include('incentives.partials.team-costing-node', ['id' => $root, 'depth' => 0, 'open' => (bool) $data['team_id']])
    @empty
        <div class="card"><div class="card-body text-muted">No cost or collection in this period.</div></div>
    @endforelse

    <p class="text-muted small mt-3">
        A leader's cost is their own plus everyone who reported to them that month, even people who collected nothing. When someone changes manager during a month, that month stays with the old manager and the new manager takes them from the next month (a change dated the 1st counts from that month).
        Collected is brokerage received before GST (bank amount + TDS) by receipt date, credited to the seller and the leaders saved on the booking.
        People are listed under the leader they reported to in the last month of the period.
    </p>
</div>
@endsection
