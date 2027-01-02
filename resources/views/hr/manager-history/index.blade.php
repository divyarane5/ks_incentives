@use('App\Support\PeopleFormat', 'F')
@extends('layouts.app')

@section('content')
@include('hr.partials.hr-styles')
<style>
    .ck-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
    .ck-tabs a { font-size: .85rem; padding: 7px 14px; border-radius: 999px; background: #fff; border: 1px solid #e3e6ee; color: var(--kp-navy); text-decoration: none; }
    .ck-tabs a.on { background: var(--kp-navy); color: #fff; border-color: var(--kp-navy); }
    .mh-row { display: flex; justify-content: space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid #eef0f5; }
    .mh-row .m { font-size: .8rem; color: var(--kp-muted); }
    .mh-path { font-size: .8rem; color: var(--kp-navy); margin-top: 2px; }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:1100px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyHR</a> <i class="bx bx-chevron-right"></i> <span>Manager history</span></div>
    <div class="hr-head"><div><h4>Reporting-manager history</h4>
        <div class="sub">Who each person reported to, from their joining date to today. Team costing and the booking team use this. Bookings already saved keep the team they were saved with.</div></div></div>

    @if(session('import_problems'))
        <div class="alert alert-warning"><b>Some rows were not saved:</b>
            <ul class="mb-0">@foreach(session('import_problems') as $p)<li>{{ $p }}</li>@endforeach</ul></div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <?php $q = fn ($extra) => array_filter(array_merge(['who' => $who === 'all' ? 'all' : null, 'status' => $filter], $extra)); ?>
    <div class="ck-tabs">
        <a href="{{ route('manager-history.index', $q(['status' => null])) }}" class="{{ $filter ? '' : 'on' }}">Everyone · {{ $counts->sum() }}</a>
        @foreach($labels as $k => $name)
            <a href="{{ route('manager-history.index', $q(['status' => $k])) }}" class="{{ $filter === $k ? 'on' : '' }}">{{ $name }} · {{ $counts[$k] ?? 0 }}</a>
        @endforeach
        <a href="{{ route('manager-history.index', $q(['status' => 'ok'])) }}" class="{{ $filter === 'ok' ? 'on' : '' }}">Looks complete · {{ $counts['ok'] ?? 0 }}</a>
        <a href="{{ route('manager-history.index', array_filter(['status' => $filter, 'who' => $who === 'all' ? null : 'all'])) }}">{{ $who === 'all' ? 'Show active only' : 'Include people who left' }}</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-git-branch"></i>{{ $filter ? ($labels[$filter] ?? 'Looks complete') : 'Everyone' }}</h2><span class="kp-note">{{ $list->count() }}</span></div>
                <div class="kp-panel-b">
                    @forelse($list as $r)
                        <?php $u = $r['user']; $st = $r['status']; ?>
                        <div class="mh-row">
                            <div>
                                <a href="{{ route('users.show', $u->id) }}#history"><b style="color:var(--kp-navy)">{{ $u->name }}</b></a>
                                <span class="kp-note">{{ $u->employee_code }}</span>
                                @if($st === 'none')<span class="kp-chip bad ms-1">No history</span>
                                @elseif($st === 'gap')<span class="kp-chip warn ms-1">Starts after joining</span>
                                @elseif($st === 'unchecked')<span class="kp-chip warn ms-1">Not checked yet</span>
                                @elseif($st === 'nomanager')<span class="kp-chip ms-1" style="background:#eef0f5;color:#555">No manager</span>
                                @endif
                                @if($u->status !== 'Active')<span class="kp-chip ms-1" style="background:#eef0f5;color:#555">{{ $u->status }}</span>@endif
                                <div class="m">{{ $u->designation?->name ?? '—' }} · joined {{ F::date($u->joining_date) ?? '—' }}@if($u->leaving_date) · left {{ F::date($u->leaving_date) }}@endif</div>
                                @if($r['rows']->count())
                                    <div class="mh-path">
                                        @foreach($r['rows'] as $h){{ $h->manager?->name ?? '?' }} <span class="kp-note">from {{ $h->effective_from->format('d M Y') }}</span>@if(! $loop->last) <i class="bx bx-right-arrow-alt"></i> @endif @endforeach
                                    </div>
                                @endif
                            </div>
                            <div><a class="btn btn-sm btn-outline-primary" href="{{ route('manager-history.edit', $u->id) }}">Edit</a></div>
                        </div>
                    @empty
                        <div class="kp-empty">Nobody here.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-spreadsheet"></i>Fill in many at once</h2></div>
                <div class="kp-panel-b">
                    <p class="kp-note mb-2">1. Download the sheet. Each person's joining date and the history saved so far are filled in.</p>
                    <a class="btn btn-sm btn-primary mb-3" href="{{ route('manager-history.export', $who === 'all' ? ['who' => 'all'] : []) }}"><i class="bx bx-download"></i> Download Excel</a>
                    <p class="kp-note mb-2">2. For each person put Manager 1 = who they reported to on joining (From 1 = joining date), then every later move with its start date. Use employee codes.</p>
                    <p class="kp-note mb-2">3. Upload it. Rows you didn't change are left as they are. A row you changed replaces that person's history.</p>
                    <form method="POST" action="{{ route('manager-history.import') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="file" name="file" accept=".xlsx,.xls" class="form-control form-control-sm mb-2" required>
                        <button class="btn btn-sm btn-outline-primary"><i class="bx bx-upload"></i> Upload</button>
                    </form>
                </div>
            </div>
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-info-circle"></i>How it counts</h2></div>
                <div class="kp-panel-b kp-note">
                    The old manager keeps someone until the day before the move. In team costing, the month of a move stays with the old manager and the new manager counts from the next month.
                    Past bookings and the FY 2025-26 incentives don't change when you edit this.
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
