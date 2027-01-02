@use('App\Support\PeopleFormat', 'F')
@extends('layouts.app')

@section('content')
@include('hr.partials.hr-styles')
<style>
    .mh-line { display: grid; grid-template-columns: 1.4fr 1fr 1.4fr auto; gap: 8px; align-items: center; padding: 8px 0; border-bottom: 1px solid #eef0f5; }
    .mh-line .to { font-size: .75rem; color: var(--kp-muted); }
    @media (max-width: 700px) { .mh-line { grid-template-columns: 1fr 1fr; } }
</style>
<?php
    $old = old('moves');
    $lines = $old !== null ? array_values(array_filter($old, fn ($l) => ($l['manager_id'] ?? '') !== '' || ($l['from'] ?? '') !== '')) : $rows->map(fn ($h) => ['manager_id' => $h->reporting_manager_id, 'from' => $h->effective_from->toDateString(), 'note' => $h->remarks === \App\Services\ManagerHistoryService::STARTING_REMARK || $h->remarks === 'Checked by HR' ? '' : $h->remarks])->all();
    if (! $lines) {
        $lines = [['manager_id' => $user->reporting_manager_id, 'from' => $user->joining_date ? \Carbon\Carbon::parse($user->joining_date)->toDateString() : '', 'note' => '']];
    }
    $lines[] = ['manager_id' => '', 'from' => '', 'note' => ''];
?>
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:900px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyHR</a> <i class="bx bx-chevron-right"></i> <a href="{{ route('manager-history.index') }}">Manager history</a> <i class="bx bx-chevron-right"></i> <span>{{ $user->name }}</span></div>
    <div class="hr-head"><div><h4>{{ $user->name }} · reporting managers</h4>
        <div class="sub">{{ $user->employee_code }} · joined {{ F::date($user->joining_date) ?? '—' }}@if($user->leaving_date) · left {{ F::date($user->leaving_date) }}@endif</div></div>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('users.show', $user->id) }}#history">Back to profile</a></div>

    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('manager-history.update', $user->id) }}" class="kp-panel">
        @csrf
        <div class="kp-panel-h"><h2><i class="bx bx-git-branch"></i>One line per manager, oldest first</h2></div>
        <div class="kp-panel-b">
            <p class="kp-note">The first line is who they reported to on joining, from the joining date. Add a line for every move with the date the new manager started. Each manager runs until the day before the next line, so there are no gaps. To remove a wrong line, clear its manager and date.</p>
            <div class="mh-line kp-note" style="font-weight:600"><div>Manager</div><div>From</div><div>Note (optional)</div><div></div></div>
            <div id="mh-lines">
                @foreach($lines as $i => $l)
                    <div class="mh-line">
                        <select name="moves[{{ $i }}][manager_id]" class="form-select form-select-sm">
                            <option value="">— choose —</option>
                            @foreach($managers as $m)
                                <option value="{{ $m->id }}" @selected((string) $m->id === (string) ($l['manager_id'] ?? ''))>{{ $m->name }}{{ $m->employee_code ? ' · '.$m->employee_code : '' }}{{ $m->status !== 'Active' ? ' ('.$m->status.')' : '' }}</option>
                            @endforeach
                        </select>
                        <input type="date" name="moves[{{ $i }}][from]" value="{{ $l['from'] ?? '' }}" class="form-control form-control-sm">
                        <input type="text" name="moves[{{ $i }}][note]" value="{{ $l['note'] ?? '' }}" maxlength="190" class="form-control form-control-sm" placeholder="e.g. team reshuffle">
                        <button type="button" class="btn btn-sm btn-link text-danger mh-clear" title="Clear line"><i class="bx bx-x"></i></button>
                    </div>
                @endforeach
            </div>
            <button type="button" id="mh-add" class="btn btn-sm btn-outline-secondary mt-2"><i class="bx bx-plus"></i> Add a move</button>
            <div class="kp-note mt-3">Saving updates today's manager on the profile too. Bookings already saved keep their team, so past incentives don't change. In team costing, the month of a move stays with the old manager.</div>
        </div>
        <div class="kp-panel-b" style="border-top:1px solid #eef0f5"><button class="btn btn-primary">Save history</button></div>
    </form>
</div>
<script>
document.addEventListener('click', function (e) {
    const clear = e.target.closest('.mh-clear');
    if (clear) {
        const line = clear.closest('.mh-line');
        line.querySelectorAll('select, input').forEach(el => { el.value = ''; });
    }
    if (e.target.closest('#mh-add')) {
        const box = document.getElementById('mh-lines');
        const last = box.lastElementChild;
        const copy = last.cloneNode(true);
        const n = box.children.length;
        copy.querySelectorAll('select, input').forEach(el => { el.name = el.name.replace(/moves\[\d+\]/, 'moves[' + n + ']'); el.value = ''; });
        box.appendChild(copy);
    }
});
</script>
@endsection
