@extends('layouts.app')

@php
    use App\Support\PeopleFormat as F;
    // Same short money as the Bookings page: ₹1.25 Cr, ₹45.0 L, ₹85,000
    $money = function ($n) {
        $n = (float) $n; $a = abs($n); $s = $n < 0 ? '-' : '';
        if ($a >= 1e7) return $s.'₹'.number_format($a / 1e7, $a >= 1e9 ? 0 : 2).' Cr';
        if ($a >= 1e5) return $s.'₹'.number_format($a / 1e5, 1).' L';
        return F::inr($n);
    };
    $fyLabel = fn ($y) => 'FY '.$y.'-'.substr($y + 1, -2);
    // Opens the Bookings list with these filters on (the list reads them from the address)
    $list = fn (array $f = []) => route('booking.index', array_merge(['fy' => $fy ?: 'all'], array_filter($f, fn ($v) => $v !== null && $v !== '')));
    $pct = fn ($a, $b) => $b > 0 ? min(100, round($a * 100 / $b)) : 0;
    $change = function ($now, $then) {
        if ($then <= 0) return $now > 0 ? ['new', 'up'] : null;
        $p = round(($now - $then) * 100 / $then);
        return [($p >= 0 ? '+' : '').$p.'%', $p >= 0 ? 'up' : 'down'];
    };
    $periodText = $fy ? $fyLabel($fy) : 'All years';
    $canPay = auth()->user()->can('payment-view') && auth()->user()->can('module-keyaccounts') && \Illuminate\Support\Facades\Route::has('brokerage-payments.aging');
@endphp

@section('content')
@include('hr.partials.hr-styles')
<style>
    .bd-fy { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; margin: 0 0 12px; padding-bottom: 2px; }
    .bd-fy::-webkit-scrollbar { display: none; }
    .bd-fy a { white-space: nowrap; border: 1px solid var(--kp-line); background: #fff; border-radius: 999px; font-size: .8rem; font-weight: 600; color: var(--kp-muted); padding: 6px 13px; text-decoration: none; }
    .bd-fy a.on { background: var(--kp-navy); border-color: var(--kp-navy); color: #fff; }
    .bd-actions { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; margin-bottom: 14px; }
    .bd-actions::-webkit-scrollbar { display: none; }
    .bd-actions a { white-space: nowrap; display: inline-flex; align-items: center; gap: 6px; padding: 9px 13px; border-radius: 12px; background: #fff; border: 1px solid var(--kp-line); color: var(--kp-navy); font-weight: 600; font-size: .85rem; text-decoration: none; }
    .bd-actions a i { color: var(--kp-gold); font-size: 1.1rem; }
    .bd-actions a.main { background: var(--kp-navy); color: #fff; border-color: var(--kp-navy); }
    .bd-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
    .bd-stat { background: #fff; border: 1px solid var(--kp-line); border-radius: 14px; padding: 12px 14px; text-decoration: none; display: block; position: relative; overflow: hidden; min-width: 0; }
    .bd-stat .l { font-size: .74rem; color: var(--kp-muted); font-weight: 600; }
    .bd-stat .v { font-size: 1.45rem; font-weight: 800; color: var(--kp-navy); line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-stat .s { font-size: .72rem; color: var(--kp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-stat::after { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--c, var(--kp-gold)); }
    .bd-chg { font-size: .7rem; font-weight: 700; padding: 1px 7px; border-radius: 999px; margin-left: 4px; }
    .bd-chg.up { background: #e7f6ec; color: #1a7f3c; } .bd-chg.down { background: #fde8e8; color: #b42318; }
    .bd-grid { display: grid; gap: 14px; margin-bottom: 14px; }
    .bd-grid .kp-panel { margin-bottom: 0; min-width: 0; }
    .bd-row { display: flex; align-items: center; gap: 10px; padding: 9px 0; border-bottom: 1px solid var(--kp-line); text-decoration: none; color: inherit; }
    .bd-row:last-child { border-bottom: 0; }
    .bd-row .bd { flex: 1; min-width: 0; }
    .bd-row .t { font-weight: 700; color: var(--kp-navy); font-size: .9rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-row .m { font-size: .76rem; color: var(--kp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-row .r { text-align: right; flex-shrink: 0; }
    .bd-row .r b { display: block; color: var(--kp-navy); font-size: .88rem; }
    .bd-row .r span { font-size: .72rem; color: var(--kp-muted); }
    .bd-ic { width: 34px; height: 34px; border-radius: 10px; background: #eef1f6; color: var(--kp-navy); display: inline-flex; align-items: center; justify-content: center; font-size: 1.1rem; flex-shrink: 0; }
    .bd-tag { font-size: .7rem; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #eef1f6; color: var(--kp-muted); white-space: nowrap; }
    .bd-tag.gold { background: var(--kp-gold); color: var(--kp-navy); }
    .bd-tag.red { background: #fde8e8; color: #b42318; }
    .bd-tag.green { background: #e7f6ec; color: #1a7f3c; }
    .bd-tabs { display: flex; gap: 6px; margin: 0 0 8px; overflow-x: auto; scrollbar-width: none; }
    .bd-tabs::-webkit-scrollbar { display: none; }
    .bd-tabs button { white-space: nowrap; border: 1px solid var(--kp-line); background: #fff; border-radius: 999px; font-size: .75rem; font-weight: 600; color: var(--kp-muted); padding: 4px 10px; }
    .bd-tabs button.on { background: var(--kp-navy); border-color: var(--kp-navy); color: #fff; }
    .bd-pane { display: none; } .bd-pane.on { display: block; }
    /* month chart */
    .bd-chart { display: flex; align-items: flex-end; gap: 4px; height: 150px; padding-top: 18px; }
    .bd-col { flex: 1; min-width: 0; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; text-decoration: none; position: relative; }
    .bd-col i { display: block; width: 100%; max-width: 34px; border-radius: 6px 6px 2px 2px; background: linear-gradient(180deg, #2c4d86, var(--kp-navy)); min-height: 2px; }
    .bd-col.zero i { background: #eef1f6; }
    .bd-col.future i { background: repeating-linear-gradient(45deg, #eef1f6, #eef1f6 4px, #f7f8fb 4px, #f7f8fb 8px); min-height: 100%; opacity: .6; }
    .bd-col.best i { background: linear-gradient(180deg, #d8c75c, var(--kp-gold)); }
    .bd-col .n { font-size: .66rem; font-weight: 700; color: var(--kp-navy); margin-bottom: 2px; white-space: nowrap; }
    .bd-axis { display: flex; gap: 4px; margin-top: 5px; }
    .bd-axis span { flex: 1; min-width: 0; text-align: center; font-size: .66rem; color: var(--kp-muted); font-weight: 600; overflow: hidden; }
    .bd-q { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 14px; }
    .bd-q div { background: #f6f8fb; border-radius: 10px; padding: 8px 10px; min-width: 0; }
    .bd-q .l { font-size: .7rem; color: var(--kp-muted); font-weight: 600; }
    .bd-q .v { font-weight: 800; color: var(--kp-navy); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bd-q .s { font-size: .7rem; color: var(--kp-muted); }
    .bd-q div.now { outline: 2px solid var(--kp-gold); }
    /* money flow */
    .bd-flow .st { margin: 10px 0; }
    .bd-flow .st .l { display: flex; justify-content: space-between; gap: 8px; font-size: .82rem; }
    .bd-flow .st .l span { color: var(--kp-text); font-weight: 600; }
    .bd-flow .st .l b { color: var(--kp-navy); }
    .bd-flow .bar { height: 9px; border-radius: 99px; background: #eef1f6; margin-top: 4px; overflow: hidden; }
    .bd-flow .bar i { display: block; height: 100%; border-radius: 99px; background: var(--c, var(--kp-navy)); }
    .bd-flow .note { font-size: .72rem; color: var(--kp-muted); margin-top: 2px; }
    .bd-split { display: flex; height: 10px; border-radius: 99px; overflow: hidden; background: #eef1f6; margin: 8px 0 6px; }
    .bd-split i { display: block; height: 100%; }
    .bd-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: .76rem; }
    .bd-legend a { color: var(--kp-text); text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
    .bd-legend a::before { content: ""; width: 9px; height: 9px; border-radius: 3px; background: var(--c); }
    .bd-legend b { color: var(--kp-navy); }
    .bd-rank { width: 22px; font-size: .75rem; font-weight: 800; color: var(--kp-muted); text-align: center; flex-shrink: 0; }
    .bd-rank.g { color: #a8961f; }
    .bd-more { font-size: .75rem; color: var(--kp-muted); margin-top: 6px; }
    .bd-mbar { height: 4px; border-radius: 99px; background: #eef1f6; margin-top: 4px; overflow: hidden; }
    .bd-mbar i { display: block; height: 100%; background: linear-gradient(90deg, var(--kp-navy), #2c4d86); }
    .bd-count { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .bd-count.four { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .bd-count a { display: block; background: #f6f8fb; border-radius: 12px; padding: 10px 12px; text-decoration: none; border-left: 4px solid var(--c); min-width: 0; }
    .bd-count .v { font-size: 1.35rem; font-weight: 800; color: var(--kp-navy); line-height: 1.2; }
    .bd-count .l { font-size: .76rem; font-weight: 600; color: var(--kp-text); }
    .bd-count .s { font-size: .7rem; color: var(--kp-muted); }
    .bd-gaps details { border-bottom: 1px solid var(--kp-line); padding: 8px 0; }
    .bd-gaps summary { display: flex; justify-content: space-between; align-items: center; cursor: pointer; list-style: none; font-size: .88rem; font-weight: 600; color: var(--kp-text); }
    .bd-gaps summary::-webkit-details-marker { display: none; }
    .bd-gaps .names { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .bd-gaps .names a { font-size: .76rem; padding: 3px 9px; border-radius: 999px; background: #f6f8fb; color: var(--kp-navy); text-decoration: none; }
    .bd-gaps .names a.hot { background: #fde8e8; color: #b42318; }
    .bd-gaps .names a b { font-weight: 700; }
    @media (min-width: 768px) { .bd-count.four { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    @media (min-width: 768px) {
        .bd-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .bd-grid.two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .bd-q { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .bd-chart { height: 190px; gap: 8px; }
    }
    @media (min-width: 1200px) {
        .bd-stats { grid-template-columns: repeat(6, minmax(0, 1fr)); }
        .bd-grid.wide { grid-template-columns: 3fr 2fr; }
    }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:1300px">
    <div class="hr-head">
        <div><h4>KeyBookings</h4><div class="sub">{{ $scope }} · {{ $periodText }}{{ $fy ? ' (April to March)' : '' }}</div></div>
    </div>

    <div class="bd-fy" role="tablist" aria-label="Financial year">
        @foreach($years as $y)
            <a href="{{ route('booking.dashboard', ['fy' => $y]) }}" class="{{ $fy === $y ? 'on' : '' }}">{{ $fyLabel($y) }}</a>
        @endforeach
        <a href="{{ route('booking.dashboard', ['fy' => 'all']) }}" class="{{ $fy === null ? 'on' : '' }}">All years</a>
    </div>

    <div class="bd-actions">
        <a href="{{ $list() }}" class="main"><i class="bx bx-list-ul"></i> Bookings</a>
        @can('booking-create')<a href="{{ route('booking.create') }}"><i class="bx bx-plus-circle"></i> Add booking</a>@endcan
        <a href="{{ route('booking.index', ['fy' => 'all', 'status' => 'pending']) }}"><i class="bx bx-time-five"></i> Waiting for approval @if($waitingCount)<span class="bd-tag gold">{{ $waitingCount }}</span>@endif</a>
        @can('project-view')<a href="{{ route('project.index') }}"><i class="bx bx-buildings"></i> Projects</a>@endcan
        @can('developer-view')<a href="{{ route('developer.index') }}"><i class="bx bx-briefcase"></i> Developers</a>@endcan
        <a href="{{ route('booking.export', array_filter(['financial_year' => $fy])) }}"><i class="bx bx-download"></i> Export Excel</a>
    </div>

    @php
        $c1 = $vsLast ? $change($vsLast['now']->n, $vsLast['then']->n) : null;
        $c2 = $vsLast ? $change((float) $vsLast['now']->agreement, (float) $vsLast['then']->agreement) : null;
        $c3 = $vsLast ? $change((float) $vsLast['now']->revenue, (float) $vsLast['then']->revenue) : null;
    @endphp
    <div class="bd-stats">
        <a class="bd-stat" href="{{ $list() }}" style="--c:#011e48">
            <div class="l">Bookings @if($c1)<span class="bd-chg {{ $c1[1] }}">{{ $c1[0] }}</span>@endif</div>
            <div class="v">{{ number_format($totals['bookings']) }}</div>
            <div class="s">{{ number_format($totals['approved']) }} approved{{ $totals['pending'] ? ' · '.number_format($totals['pending']).' waiting' : '' }}{{ $totals['cancelled'] ? ' · '.number_format($totals['cancelled']).' cancelled' : '' }}</div>
        </a>
        <a class="bd-stat" href="{{ $list() }}" style="--c:#2c4d86">
            <div class="l">Agreement value @if($c2)<span class="bd-chg {{ $c2[1] }}">{{ $c2[0] }}</span>@endif</div>
            <div class="v">{{ $money($totals['agreement']) }}</div>
            <div class="s">not counting cancelled</div>
        </a>
        <a class="bd-stat" href="{{ $list() }}" style="--c:#c3b246">
            <div class="l">Revenue @if($c3)<span class="bd-chg {{ $c3[1] }}">{{ $c3[0] }}</span>@endif</div>
            <div class="v">{{ $money($totals['revenue']) }}</div>
            <div class="s">{{ $totals['agreement'] > 0 ? number_format($totals['revenue'] * 100 / $totals['agreement'], 2).'% of agreement' : 'final revenue' }}</div>
        </a>
        <a class="bd-stat" href="{{ $list(['status' => 'approved']) }}" style="--c:#6f42c1">
            <div class="l">Total invoiced</div>
            <div class="v">{{ $money($totals['invoiced']) }}</div>
            <div class="s">{{ $money($totals['invoiced_gst']) }} with GST · {{ $pct($totals['invoiced'], $totals['revenue']) }}% of revenue</div>
        </a>
        <{{ $canPay ? 'a' : 'div' }} class="bd-stat" @if($canPay) href="{{ route('brokerage-payments.aging') }}" @endif style="--c:#b42318">
            <div class="l">Pending collection</div>
            <div class="v">{{ $money($totals['pending_collection']) }}</div>
            <div class="s">invoiced, not yet received</div>
        </{{ $canPay ? 'a' : 'div' }}>
        <a class="bd-stat" href="{{ route('booking.index', ['fy' => 'all', 'from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $today->copy()->endOfMonth()->toDateString()]) }}" style="--c:#1a7f3c">
            <div class="l">Booked this month</div>
            <div class="v">{{ number_format($month->n) }}</div>
            <div class="s">{{ $today->format('F') }} · {{ $money($month->agreement) }}</div>
        </a>
    </div>
    @if($vsLast)
        <div class="kp-note" style="margin:-6px 0 12px;font-size:.74rem">Green/red tags compare 1 Apr – {{ $vsLast['to']->format('d M') }} with the same days last year ({{ number_format($vsLast['then']->n) }} bookings, {{ $money($vsLast['then']->agreement) }}).</div>
    @endif

    {{-- Booking status and payment status --}}
    <div class="bd-grid two">
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-check-shield"></i>Booking status</h2><span class="kp-note">{{ $periodText }}</span></div>
            <div class="kp-panel-b">
                <div class="bd-count">
                    <a href="{{ $list(['status' => 'approved']) }}" style="--c:#1a7f3c"><div class="v">{{ number_format($totals['approved']) }}</div><div class="l">Approved</div></a>
                    <a href="{{ $list(['status' => 'pending']) }}" style="--c:#e6a100"><div class="v">{{ number_format($totals['pending']) }}</div><div class="l">Pending</div></a>
                    <a href="{{ $list(['status' => 'cancelled']) }}" style="--c:#b42318"><div class="v">{{ number_format($totals['cancelled']) }}</div><div class="l">Cancelled</div></a>
                </div>
                @php $allB = max(1, $totals['bookings']); @endphp
                <div class="bd-split">
                    <i style="width:{{ $totals['approved'] * 100 / $allB }}%;background:#1a7f3c"></i>
                    <i style="width:{{ $totals['pending'] * 100 / $allB }}%;background:#e6a100"></i>
                    <i style="width:{{ $totals['cancelled'] * 100 / $allB }}%;background:#b42318"></i>
                </div>
                <div class="kp-note" style="font-size:.74rem">{{ number_format($totals['bookings']) }} booked{{ $waitingCount != $totals['pending'] ? ' · '.number_format($waitingCount).' waiting for approval across all years' : '' }}</div>
            </div>
        </div>
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-wallet"></i>Payment status</h2><span class="kp-note">approved bookings</span></div>
            <div class="kp-panel-b">
                <div class="bd-count">
                    <a href="{{ $list(['status' => 'approved', 'payment' => 'completed']) }}" style="--c:#1a7f3c"><div class="v">{{ number_format($totals['paid_completed']) }}</div><div class="l">Completed</div></a>
                    <a href="{{ $list(['status' => 'approved', 'payment' => 'partial']) }}" style="--c:#e6a100"><div class="v">{{ number_format($totals['paid_partial']) }}</div><div class="l">Partial</div></a>
                    <a href="{{ $list(['status' => 'approved', 'payment' => 'pending']) }}" style="--c:#98a2b3"><div class="v">{{ number_format($totals['paid_pending']) }}</div><div class="l">Pending</div></a>
                </div>
                @php $paidAll = max(1, $totals['paid_completed'] + $totals['paid_partial'] + $totals['paid_pending']); @endphp
                <div class="bd-split">
                    <i style="width:{{ $totals['paid_completed'] * 100 / $paidAll }}%;background:#1a7f3c"></i>
                    <i style="width:{{ $totals['paid_partial'] * 100 / $paidAll }}%;background:#e6a100"></i>
                    <i style="width:{{ $totals['paid_pending'] * 100 / $paidAll }}%;background:#d0d5dd"></i>
                </div>
                <div class="kp-note" style="font-size:.74rem">{{ number_format($totals['not_invoiced']) }} approved {{ $totals['not_invoiced'] == 1 ? 'booking has' : 'bookings have' }} no invoice yet</div>
            </div>
        </div>
    </div>

    {{-- Projects, developers and missing ladders --}}
    @if($masters)
        @php $canEditP = auth()->user()->can('project-edit'); $canEditD = auth()->user()->can('developer-edit'); @endphp
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-buildings"></i>Projects and developers</h2><span class="kp-note">ladders for {{ $periodText }}</span></div>
            <div class="kp-panel-b">
                <div class="bd-count four">
                    <a href="{{ route('project.index') }}" style="--c:#011e48"><div class="v">{{ number_format($masters['projects']) }}</div><div class="l">Projects</div><div class="s">{{ number_format($masters['projects_active']) }} active · {{ number_format($masters['projects_booked']) }} booked</div></a>
                    <a href="{{ route('developer.index') }}" style="--c:#2c4d86"><div class="v">{{ number_format($masters['developers']) }}</div><div class="l">Developers</div><div class="s">{{ number_format($masters['developers_active']) }} active · {{ number_format($masters['developers_booked']) }} booked</div></a>
                    <a href="#no-site" data-open="no-site" style="--c:{{ $masters['no_site']->count() ? '#b42318' : '#1a7f3c' }}"><div class="v">{{ number_format($masters['no_site']->count()) }}</div><div class="l">Projects without site ladder</div><div class="s">{{ number_format($masters['no_site']->where('booked', true)->count()) }} of them have bookings</div></a>
                    <a href="#no-aop" data-open="no-aop" style="--c:{{ $masters['no_aop']->count() ? '#b42318' : '#1a7f3c' }}"><div class="v">{{ number_format($masters['no_aop']->count()) }}</div><div class="l">Developers without AOP ladder</div><div class="s">{{ number_format($masters['no_aop']->where('booked', true)->count()) }} of them have bookings</div></a>
                </div>
                <div class="bd-gaps">
                    @foreach([['no-site', 'Projects without a site ladder', $masters['no_site'], $canEditP ? 'project.edit' : null, 'project.index'], ['no-aop', 'Developers without an AOP ladder', $masters['no_aop'], $canEditD ? 'developer.edit' : null, 'developer.index']] as [$id, $label, $rows, $edit, $index])
                        @if($rows->count())
                            <details id="{{ $id }}">
                                <summary><span>{{ $label }}</span><span class="bd-tag red">{{ $rows->count() }}</span></summary>
                                <div class="names">
                                    @foreach($rows->take(60) as $r)
                                        <a href="{{ $edit ? route($edit, $r->id) : route($index) }}" class="{{ $r->booked ? 'hot' : '' }}">{{ $r->name }}@if($r->booked) <b>· booked</b>@endif</a>
                                    @endforeach
                                    @if($rows->count() > 60)<span class="small text-muted">+ {{ $rows->count() - 60 }} more</span>@endif
                                </div>
                            </details>
                        @endif
                    @endforeach
                    <div class="kp-note" style="font-size:.72rem;margin-top:6px">Active ones, plus any with bookings in {{ $periodText }}, that have no active ladder {{ $fy ? 'whose dates fall in this year' : 'at all' }}. Bookings there get 0% for that ladder. {{ ($canEditP || $canEditD) ? 'Tap a name to add it.' : '' }}</div>
                </div>
            </div>
        </div>
    @endif

    <div class="bd-grid wide">
        {{-- Month by month --}}
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-bar-chart-alt-2"></i>{{ $fy ? 'Month by month' : 'Year by year' }}</h2><span class="kp-note">not counting cancelled</span></div>
            <div class="kp-panel-b">
                <div class="bd-tabs" data-tabs>
                    <button type="button" class="on" data-metric="n">Bookings</button>
                    <button type="button" data-metric="agreement">Agreement value</button>
                    <button type="button" data-metric="revenue">Revenue</button>
                </div>
                @php $best = ['n' => $trend->max('n'), 'agreement' => $trend->max('agreement'), 'revenue' => $trend->max('revenue')]; @endphp
                <div class="bd-chart" id="bdChart">
                    @foreach($trend as $m)
                        @php $href = $fy ? route('booking.index', ['fy' => $fy, 'from' => $m['from'], 'to' => $m['to']]) : route('booking.dashboard', ['fy' => $m['fy']]); @endphp
                        <a class="bd-col" href="{{ $href }}" title="{{ $m['sub'] }}: {{ $m['n'] }} bookings · {{ $money($m['agreement']) }} agreement · {{ $money($m['revenue']) }} revenue"
                           data-n="{{ $m['n'] }}" data-agreement="{{ $m['agreement'] }}" data-revenue="{{ $m['revenue'] }}" data-future="{{ $m['future'] && ! $m['n'] ? 1 : 0 }}">
                            <span class="n"></span><i></i>
                        </a>
                    @endforeach
                </div>
                <div class="bd-axis">@foreach($trend as $m)<span>{{ $m['label'] }}</span>@endforeach</div>
                @if($quarters->count())
                    <div class="bd-q">
                        @foreach($quarters as $i => $q)
                            @php $qStart = $start->copy()->addMonthsNoOverflow($i * 3); $isNow = $today->between($qStart, $qStart->copy()->addMonthsNoOverflow(3)->subDay()->endOfDay()); @endphp
                            <div class="{{ $isNow ? 'now' : '' }}">
                                <div class="l">{{ $q['label'] }} · {{ $q['sub'] }}{{ $isNow ? ' · now' : '' }}</div>
                                <div class="v">{{ number_format($q['n']) }} <small style="font-weight:600;font-size:.72rem;color:var(--kp-muted)">bookings</small></div>
                                <div class="s">{{ $money($q['agreement']) }} · rev {{ $money($q['revenue']) }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Brokerage progress --}}
        <div class="kp-panel bd-flow">
            <div class="kp-panel-h"><h2><i class="bx bx-rupee"></i>Revenue to collection</h2><span class="kp-note">{{ $periodText }} bookings</span></div>
            <div class="kp-panel-b">
                <div class="st" style="--c:var(--kp-navy)">
                    <div class="l"><span>Revenue</span><b>{{ $money($totals['revenue']) }}</b></div>
                    <div class="bar"><i style="width:100%"></i></div>
                </div>
                <div class="st" style="--c:#2c4d86">
                    <div class="l"><span>Invoiced</span><b>{{ $money($totals['invoiced']) }}</b></div>
                    <div class="bar"><i style="width:{{ $pct($totals['invoiced'], $totals['revenue']) }}%"></i></div>
                    <div class="note">{{ $pct($totals['invoiced'], $totals['revenue']) }}% of revenue · before GST, credit notes taken off</div>
                </div>
                <div class="st" style="--c:#1a7f3c">
                    <div class="l"><span>Received</span><b>{{ $money($totals['received'] + $totals['tds']) }}</b></div>
                    <div class="bar"><i style="width:{{ $pct($totals['received'] + $totals['tds'], $totals['revenue']) }}%"></i></div>
                    <div class="note">{{ $pct($totals['received'] + $totals['tds'], $totals['revenue']) }}% of revenue · {{ $money($totals['received']) }} in bank + {{ $money($totals['tds']) }} TDS</div>
                </div>
                <div class="st" style="--c:#b42318">
                    <div class="l"><span>Pending collection</span><b>{{ $money($totals['pending_collection']) }}</b></div>
                    <div class="note">invoiced with GST, not yet received or covered by TDS</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Leaderboards --}}
    @if(count($board))
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-trophy"></i>Top performers</h2><span class="kp-note">{{ $periodText }} · by revenue</span></div>
            <div class="kp-panel-b">
                <div class="bd-tabs" data-tabs>
                    @foreach($board as $key => $b)
                        <button type="button" data-pane="board-{{ $key }}" class="{{ $loop->first ? 'on' : '' }}">{{ $b['label'] }}</button>
                    @endforeach
                </div>
                @foreach($board as $key => $b)
                    @php $max = max(1, (float) $b['rows']->max('revenue'), 1); $maxN = max(1, (int) $b['rows']->max('n')); @endphp
                    <div class="bd-pane {{ $loop->first ? 'on' : '' }}" id="board-{{ $key }}">
                        <div class="bd-grid two" style="margin:0;gap:0 24px">
                            @foreach($b['rows']->take(10) as $i => $r)
                                @php
                                    $href = $b['link'] && $r->k ? $list([$b['link'] => $r->k]) : null;
                                    $w = $b['rows']->max('revenue') > 0 ? round((float) $r->revenue * 100 / $max) : round($r->n * 100 / $maxN);
                                @endphp
                                <{{ $href ? 'a' : 'div' }} class="bd-row" @if($href) href="{{ $href }}" @endif>
                                    <span class="bd-rank {{ $i < 3 ? 'g' : '' }}">{{ $i + 1 }}</span>
                                    <div class="bd">
                                        <div class="t">{{ $r->name }}</div>
                                        <div class="m">{{ number_format($r->n) }} {{ $r->n == 1 ? 'booking' : 'bookings' }} · {{ $money($r->agreement) }} agreement</div>
                                        <div class="bd-mbar"><i style="width:{{ $w }}%"></i></div>
                                    </div>
                                    <div class="r"><b>{{ $money($r->revenue) }}</b><span>revenue</span></div>
                                </{{ $href ? 'a' : 'div' }}>
                            @endforeach
                        </div>
                        @if($b['rows']->count() > 10)<div class="bd-more">+ {{ $b['rows']->count() - 10 }} more</div>@endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="bd-grid two">
        {{-- Waiting for approval --}}
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-time-five"></i>Waiting for approval</h2><a class="kp-note" href="{{ route('booking.index', ['fy' => 'all', 'status' => 'pending']) }}">{{ $waitingCount ? 'All '.$waitingCount : 'All years' }}</a></div>
            <div class="kp-panel-b">
                @forelse($waiting as $b)
                    @php $days = (int) \Carbon\Carbon::parse($b->booking_date ?: $b->created_at)->startOfDay()->diffInDays($today, false); @endphp
                    <a class="bd-row" href="{{ route('booking.show', $b->id) }}">
                        <span class="bd-ic"><i class="bx bx-home"></i></span>
                        <div class="bd"><div class="t">{{ $b->client_name ?: 'Booking #'.$b->id }}</div><div class="m">{{ $b->project?->name ?? '—' }} · {{ $b->user?->name ?? 'No sales person' }}</div></div>
                        <span class="bd-tag {{ $days > 7 ? 'red' : 'gold' }}">{{ $days <= 0 ? 'Today' : $days.'d' }}</span>
                    </a>
                @empty
                    <div class="kp-empty">Nothing waiting. Every booking is approved or cancelled.</div>
                @endforelse
            </div>
        </div>

        {{-- Latest bookings --}}
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-book-bookmark"></i>Latest bookings</h2><a class="kp-note" href="{{ $list() }}">See all</a></div>
            <div class="kp-panel-b">
                @forelse($recent as $b)
                    @php $tone = ['approved' => 'green', 'cancelled' => 'red'][$b->booking_confirm] ?? 'gold'; @endphp
                    <a class="bd-row" href="{{ route('booking.show', $b->id) }}">
                        <span class="bd-ic"><i class="bx bx-building-house"></i></span>
                        <div class="bd">
                            <div class="t">{{ $b->client_name ?: 'Booking #'.$b->id }}</div>
                            <div class="m">{{ $b->project?->name ?? '—' }}{{ $b->configuration ? ' · '.$b->configuration : '' }} · {{ $b->user?->name ?? '—' }}</div>
                        </div>
                        <div class="r"><b>{{ $money($b->agreement_value) }}</b><span class="bd-tag {{ $tone }}">{{ F::date($b->booking_date, 'd M') }}</span></div>
                    </a>
                @empty
                    <div class="kp-empty">No bookings in {{ $periodText }}.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var money = function (n) {
        n = Number(n) || 0; var a = Math.abs(n), s = n < 0 ? '-' : '';
        if (a >= 1e7) return s + '₹' + (a / 1e7).toFixed(a >= 1e9 ? 0 : 1) + 'Cr';
        if (a >= 1e5) return s + '₹' + Math.round(a / 1e5) + 'L';
        if (a >= 1e3) return s + '₹' + Math.round(a / 1e3) + 'k';
        return a ? s + '₹' + Math.round(a) : '';
    };
    var cols = document.querySelectorAll('#bdChart .bd-col');
    function draw(metric) {
        var max = 0;
        cols.forEach(function (c) { max = Math.max(max, Number(c.dataset[metric]) || 0); });
        cols.forEach(function (c) {
            var v = Number(c.dataset[metric]) || 0;
            var future = c.dataset.future === '1';
            c.classList.toggle('future', future);
            c.classList.toggle('zero', !v && !future);
            c.classList.toggle('best', v > 0 && v === max);
            c.querySelector('i').style.height = future ? '' : (max ? Math.max(2, v * 100 / max) : 2) + '%';
            c.querySelector('.n').textContent = future || !v ? '' : (metric === 'n' ? v : money(v));
        });
    }
    draw('n');
    document.querySelectorAll('[data-open]').forEach(function (a) {
        a.addEventListener('click', function () { var d = document.getElementById(a.dataset.open); if (d) d.open = true; });
    });
    document.querySelectorAll('[data-tabs]').forEach(function (tabs) {
        tabs.addEventListener('click', function (e) {
            var b = e.target.closest('button'); if (!b) return;
            tabs.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
            if (b.dataset.metric) { draw(b.dataset.metric); return; }
            b.closest('.kp-panel-b').querySelectorAll('.bd-pane').forEach(function (p) { p.classList.toggle('on', p.id === b.dataset.pane); });
        });
    });
})();
</script>
@endsection
