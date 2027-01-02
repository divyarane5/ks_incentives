@extends('layouts.app')

@section('content')
@include('users.partials.people-styles')
@php
    $labels = config('constants.CANDIDATE_STATUS');
    $chip = ['ready' => 'warn', 'sent' => 'warn', 'submitted' => 'gold', 'approved' => 'ok', 'rejected' => 'bad', 'closed' => 'ok'];
    $me = auth()->user();
@endphp
<style>
    .cd-steps { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
    .cd-steps a { font-size: .8rem; padding: 6px 12px; border-radius: 999px; background: #fff; border: 1px solid #e3e6ee; color: var(--kp-navy); text-decoration: none; }
    .cd-steps a.on { background: var(--kp-navy); color: #fff; border-color: var(--kp-navy); }
    .cd-row { display: flex; gap: 12px; align-items: flex-start; padding: 12px 0; border-bottom: 1px solid #eef0f5; }
    .cd-row:last-child { border-bottom: 0; }
    .cd-main { flex: 1; min-width: 0; }
    .cd-name { font-weight: 700; color: var(--kp-navy); }
    .cd-meta { font-size: .8rem; color: var(--kp-muted); }
    .cd-acts { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 8px; }
    .cd-acts .btn { font-size: .78rem; padding: 4px 10px; }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:1000px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyHR</a> <i class="bx bx-chevron-right"></i> <span>Candidates</span></div>
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <div><h4 class="mb-0">Candidates</h4><div class="cd-meta">Send the joining form → check it → approve → make them an employee.</div></div>
        @can('candidate-create')
            <a href="{{ route('candidate.create') }}" class="btn btn-primary"><i class="bx bx-plus"></i> Add candidate</a>
        @endcan
    </div>

    <div class="cd-steps">
        <a href="{{ route('candidate.index') }}" class="{{ $status ? '' : 'on' }}">All {{ $counts->sum() }}</a>
        @foreach($labels as $k => $l)
            @if(($counts[$k] ?? 0) || $status === $k)
                <a href="{{ route('candidate.index', ['status' => $k]) }}" class="{{ $status === $k ? 'on' : '' }}">{{ $l }} {{ $counts[$k] ?? 0 }}</a>
            @endif
        @endforeach
    </div>

    <section class="kp-panel">
        <div class="kp-panel-b">
            @forelse($candidates as $c)
                @php $formId = $forms[$c->id] ?? null; $emp = $c->user_id ? ($employees[$c->user_id] ?? null) : null; @endphp
                <div class="cd-row">
                    <div class="cd-main">
                        <div class="cd-name">{{ $c->name }} <span class="kp-chip {{ $chip[$c->status] ?? 'warn' }}">{{ $labels[$c->status] ?? $c->status }}</span></div>
                        <div class="cd-meta">{{ $c->designation ?: 'No designation' }} · joins {{ $c->joining_date ? \Carbon\Carbon::parse($c->joining_date)->format('d M Y') : '—' }}</div>
                        <div class="cd-meta">{{ $c->phone }} · {{ $c->email }}</div>
                        <div class="cd-acts">
                            @if(in_array($c->status, ['ready', 'sent'], true))
                                @can('candidate-edit')
                                    <a class="btn btn-kp" target="_blank" rel="noopener" href="{{ route('candidate.share_form', $c->id) }}"><i class="bx bxl-whatsapp"></i> Send form on WhatsApp</a>
                                    <a class="btn btn-kp-ghost" href="{{ route('candidate.send_form', $c->id) }}"><i class="bx bx-envelope"></i> Email form</a>
                                @endcan
                            @endif
                            @if($formId)
                                <a class="btn btn-kp-ghost" target="_blank" href="{{ route('joining_form.show', $c->id) }}"><i class="bx bx-show"></i> View form</a>
                                <a class="btn btn-kp-ghost" href="{{ route('joining_form.download_pdf', $c->id) }}"><i class="bx bx-download"></i> PDF</a>
                                @can('candidate-joining-form-edit')
                                    <a class="btn btn-kp-ghost" href="{{ route('joining_form.edit', $c->id) }}"><i class="bx bx-edit-alt"></i> Edit form</a>
                                @endcan
                            @endif
                            @can('candidate-approval')
                                @if($c->status === 'submitted')
                                    <a class="btn btn-outline-success" href="{{ route('candidate.change_status', [$c->id, 'approved']) }}"><i class="bx bx-check"></i> Approve</a>
                                    <a class="btn btn-outline-danger" href="{{ route('candidate.change_status', [$c->id, 'rejected']) }}" onclick="return confirm('Reject {{ e(addslashes($c->name)) }}?')"><i class="bx bx-x"></i> Reject</a>
                                @endif
                            @endcan
                            @if($c->status === 'approved' && ! $emp && $me->can('user-create'))
                                <a class="btn btn-primary" href="{{ route('users.create', ['candidate' => $c->id]) }}"><i class="bx bx-user-plus"></i> Make employee</a>
                            @endif
                            @if($emp)
                                <a class="btn btn-kp-ghost" href="{{ route('users.show', $emp->id) }}"><i class="bx bx-user"></i> {{ $emp->employee_code ?: 'Employee' }} profile</a>
                            @endif
                            @can('candidate-edit')
                                <a class="btn btn-link btn-sm" href="{{ route('candidate.edit', $c->id) }}">Edit</a>
                            @endcan
                            @can('candidate-approval')
                                <form method="POST" action="{{ route('candidate.destroy', $c->id) }}" class="d-inline" onsubmit="return confirm('Delete {{ e(addslashes($c->name)) }}?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-link btn-sm text-danger">Delete</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                </div>
            @empty
                <div class="kp-empty">No candidates{{ $status ? ' in '.strtolower($labels[$status]) : '' }} yet.</div>
            @endforelse
        </div>
    </section>
</div>
@endsection
