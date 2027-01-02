@use('App\Support\PeopleFormat', 'F')
@extends('layouts.app')

@section('content')
@include('hr.partials.hr-styles')
<style>
    .ck-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
    .ck-tabs a { font-size: .85rem; padding: 7px 14px; border-radius: 999px; background: #fff; border: 1px solid #e3e6ee; color: var(--kp-navy); text-decoration: none; }
    .ck-tabs a.on { background: var(--kp-navy); color: #fff; border-color: var(--kp-navy); }
    .ck-bar { height: 6px; background: #eef0f5; border-radius: 99px; overflow: hidden; margin-top: 6px; }
    .ck-bar span { display: block; height: 100%; background: var(--kp-gold); }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:1100px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyHR</a> <i class="bx bx-chevron-right"></i> <span>Joining &amp; exit checklists</span></div>
    <div class="hr-head"><div><h4>Joining &amp; exit checklists</h4><div class="sub">Steps for each person who joins or leaves. Tick them on the person's profile, under Checklists.</div></div></div>

    <div class="ck-tabs">
        @foreach(\App\Models\ChecklistItem::KINDS as $k => $name)
            <a href="{{ route('checklists.index', ['kind' => $k]) }}" class="{{ $kind === $k ? 'on' : '' }}">{{ $name }} · {{ $counts[$k] }} open</a>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-user-check"></i>{{ $show === 'done' ? 'Finished' : 'In progress' }}</h2>
                    <a class="kp-note" href="{{ route('checklists.index', ['kind' => $kind, 'show' => $show === 'done' ? 'open' : 'done']) }}">{{ $show === 'done' ? 'Show in progress' : 'Show finished' }}</a></div>
                <div class="kp-panel-b">
                    @forelse($people as $p)
                        @php $c = $byUser[$p->id]; $pct = $c['total'] ? round(100 * $c['done'] / $c['total']) : 0; @endphp
                        <a href="{{ route('users.show', $p->id) }}#checklists" class="d-block py-2 border-bottom text-decoration-none" style="color:inherit">
                            <div class="d-flex justify-content-between"><b style="color:var(--kp-navy)">{{ $p->name }}</b><span class="kp-note">{{ $c['done'] }} / {{ $c['total'] }}</span></div>
                            <div style="font-size:.8rem;color:var(--kp-muted)">{{ $p->designation?->name ?? '—' }} · {{ $kind === 'exit' ? 'leaves '.(F::date($p->leaving_date) ?? '—') : 'joined '.(F::date($p->joining_date) ?? '—') }}</div>
                            <div class="ck-bar"><span style="width:{{ $pct }}%"></span></div>
                        </a>
                    @empty
                        <div class="kp-empty">{{ $show === 'done' ? 'None finished yet.' : 'Nobody has open steps. New joiners get an onboarding checklist automatically; setting a leaving date starts the exit checklist.' }}</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-cog"></i>Standard {{ strtolower(\App\Models\ChecklistItem::KINDS[$kind]) }} steps</h2></div>
                <div class="kp-panel-b">
                    <div style="font-size:.8rem;color:var(--kp-muted)" class="mb-2">Changes apply to checklists started from now on.</div>
                    @foreach($items as $it)
                        <form method="POST" action="{{ route('checklists.item.save', $it->id) }}" class="row g-1 mb-2 align-items-center">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $kind }}">
                            <input type="hidden" name="sort" value="{{ $it->sort }}">
                            <div class="col-12 col-md-7"><input name="title" class="form-control form-control-sm" value="{{ $it->title }}" required maxlength="190" style="{{ $it->active ? '' : 'text-decoration:line-through' }}"></div>
                            <div class="col-5 col-md-2"><input name="owner" class="form-control form-control-sm" value="{{ $it->owner }}" placeholder="Who" maxlength="40"></div>
                            <div class="col-4 col-md-2">
                                <select name="active" class="form-select form-select-sm raw-select"><option value="1" {{ $it->active ? 'selected' : '' }}>On</option><option value="0" {{ $it->active ? '' : 'selected' }}>Off</option></select>
                            </div>
                            <div class="col-3 col-md-1"><button class="btn btn-sm btn-outline-primary w-100" title="Save"><i class="bx bx-check"></i></button></div>
                        </form>
                    @endforeach
                    <form method="POST" action="{{ route('checklists.item.save') }}" class="row g-1 mt-2">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <div class="col-12 col-md-7"><input name="title" class="form-control form-control-sm" placeholder="New step" required maxlength="190"></div>
                        <div class="col-8 col-md-3"><input name="owner" class="form-control form-control-sm" placeholder="Who (HR, IT…)" maxlength="40"></div>
                        <div class="col-4 col-md-2"><button class="btn btn-sm btn-primary w-100">Add</button></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
