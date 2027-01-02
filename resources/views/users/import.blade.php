@extends('layouts.app')
@section('content')
@include('users.partials.people-styles')
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:900px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyHR</a> <i class="bx bx-chevron-right"></i> <span>Upload employees</span></div>

    <style>
        .kp-note { display: flex; gap: 10px; align-items: flex-start; margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; border: 1px solid; font-size: .92rem; line-height: 1.45; color: var(--kp-text); }
        .kp-note > i { font-size: 1.25rem; flex-shrink: 0; margin-top: 1px; }
        .kp-note b { color: var(--kp-navy); }
        .kp-note ul { margin: 4px 0 0; padding-left: 18px; }
        .kp-note li + li { margin-top: 3px; }
        .kp-note.ok { background: #edf8f0; border-color: #b7e0c2; }
        .kp-note.ok > i { color: #1e7b3a; }
        .kp-note.warn { background: #fff6e5; border-color: #f1d49a; }
        .kp-note.warn > i { color: #a15c00; }
        .kp-note.bad { background: #fdeeee; border-color: #f2c1c1; }
        .kp-note.bad > i { color: #b42318; }
        .kp-logins code { white-space: nowrap; font-size: .85rem; }
        .kp-logins td, .kp-logins th { padding-left: 8px; padding-right: 8px; }
        @media (max-width: 575px) { .kp-panel-h .btn-kp { white-space: nowrap; } }
    </style>

    @if(session('import_done'))
        <div class="kp-note ok"><i class="bx bx-check-circle"></i><div><b>{{ session('import_done') }}</b></div></div>
    @endif
    @if(session('error'))
        <div class="kp-note bad"><i class="bx bx-error-circle"></i><div>{{ session('error') }}</div></div>
    @endif
    @if(session('warning'))
        <div class="kp-note warn"><i class="bx bx-error"></i><div>{{ session('warning') }}</div></div>
    @endif
    @if(session('import_errors'))
        <div class="kp-note warn"><i class="bx bx-error"></i>
            <div><b>{{ count(session('import_errors')) }} {{ \Illuminate\Support\Str::plural('thing', count(session('import_errors'))) }} to check</b>
            <ul>@foreach(session('import_errors') as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    @if($logins = session('new_logins'))
        <section class="kp-panel" style="border-color:var(--kp-gold)">
            <div class="kp-panel-h"><h2><i class="bx bx-key"></i>Sign-ins for {{ count($logins) }} new {{ \Illuminate\Support\Str::plural('person', count($logins)) }}</h2>
                <button type="button" class="btn btn-sm btn-kp" id="dlLogins"><i class="bx bx-download"></i> Download list</button></div>
            <div class="kp-panel-b">
                <?php $allDefault = collect($logins)->every(fn ($l) => $l['password'] === \App\Support\AccountAccess::DEFAULT_PASSWORD); ?>
                @if($allDefault)
                    <div class="mb-2" style="font-size:.9rem">New people sign in with their employee code and <b>{{ \App\Support\AccountAccess::DEFAULT_PASSWORD }}</b>. They must choose their own password the first time. Send each person their sign-in now (WhatsApp button), so nobody else uses it first. People who were already in RealtySuite keep their current password.</div>
                @else
                    <div class="mb-2" style="font-size:.9rem">Shown only once. Download the list or send each person theirs now. They must choose their own password after signing in. People who were already in RealtySuite keep their current password.</div>
                @endif
                <div style="overflow-x:auto">
                <table class="table table-sm align-middle mb-0 kp-logins">
                    <thead><tr><th>Code</th><th>Name</th><th>Password</th><th></th></tr></thead>
                    <tbody>
                    @foreach($logins as $l)
                        <tr>
                            <td>{{ $l['code'] }}</td>
                            <td>{{ $l['name'] }}</td>
                            <td><code>{{ $l['password'] }}</code></td>
                            <td class="text-end">
                                @if($l['phone'])
                                    <a class="btn btn-sm btn-kp-ghost" target="_blank" rel="noopener" href="https://wa.me/{{ $l['phone'] }}?text={{ rawurlencode('Your RealtySuite sign-in: '.url('/login').' | User: '.$l['login'].' | Starting password: '.$l['password'].' (you will be asked to change it)') }}"><i class="bx bxl-whatsapp"></i></a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </section>
        <script>
            document.getElementById('dlLogins').addEventListener('click', function () {
                var rows = {!! json_encode(array_map(fn ($l) => [$l['code'], $l['name'], $l['login'], $l['password']], $logins), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
                var esc = function (v) { v = String(v == null ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
                var csv = '\uFEFFCode,Name,Sign in with,Starting password\n' + rows.map(function (r) { return r.map(esc).join(','); }).join('\n');
                var a = document.createElement('a');
                a.href = URL.createObjectURL(new Blob([csv], {type: 'text/csv'}));
                a.download = 'new-staff-passwords.csv';
                a.click();
            });
        </script>
    @endif

    @isset($preview)
        <?php
            $pc = collect($preview['changes']);
            $new = $pc->where('kind', 'new');
            $upd = $pc->where('kind', 'updated');
            $same = $pc->where('kind', 'unchanged');
            $keyCount = $upd->filter(fn ($c) => collect($c['fields'])->contains(fn ($f) => $f[2]))->count();
            $groups = \App\Imports\ImportUser::KEY_GROUPS;
            $groupCounts = []; $groupFill = [];
            foreach ($groups as $g => $def) {
                $inG = $upd->filter(fn ($c) => collect($c['fields'])->contains(fn ($f, $k) => $f[2] === $g && $k !== 'probation_period_days'));
                $groupCounts[$g] = $inG->count();
                // people where every change in this group only fills a blank
                $groupFill[$g] = $inG->filter(fn ($c) => collect($c['fields'])->filter(fn ($f, $k) => $f[2] === $g && $k !== 'probation_period_days')->every(fn ($f) => $f[0] === '—'))->count();
            }
            $statusPairs = $upd->map(fn ($c) => isset($c['fields']['status']) ? $c['fields']['status'][0].' → '.$c['fields']['status'][1] : null)->filter()->countBy()->sortDesc();
            $inactiveMgrs = $preview['inactive_managers'] ?? [];
            $missing = $preview['missing_managers'] ?? [];
            $label = fn ($f) => [
                'name' => 'Name', 'title' => 'Title', 'first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name',
                'gender' => 'Gender', 'status' => 'Status', 'employment_status' => 'Probation / confirmed', 'official_contact' => 'Official phone',
                'personal_contact' => 'Personal phone', 'email' => 'Login email', 'official_email' => 'Official email', 'personal_email' => 'Personal email',
                'department_id' => 'Department', 'designation_id' => 'Designation', 'work_location_id' => 'Work location', 'business_unit_id' => 'Business unit',
                'location_handled' => 'Location handled', 'joining_date' => 'Joining date', 'confirm_date' => 'Confirmation date', 'leaving_date' => 'Leaving date',
                'probation_period_days' => 'Probation days', 'exit_status' => 'Exit status', 'reason_for_leaving' => 'Reason for leaving', 'fnf_status' => 'FnF',
                'current_ctc' => 'Monthly gross', 'annual_ctc' => 'Annual CTC', 'monthly_basic' => 'Basic', 'monthly_hra' => 'HRA',
                'special_allowance' => 'Special allowance', 'conveyance_allowance' => 'Conveyance', 'medical_reimbursement' => 'Medical',
                'professional_tax' => 'Professional tax', 'pf_employer' => 'PF employer', 'pf_employee' => 'PF employee', 'net_deductions' => 'Deductions',
                'net_salary' => 'Net salary', 'pf_status' => 'PF status', 'uan_number' => 'UAN', 'bank_name' => 'Bank', 'ifsc_code' => 'IFSC',
                'bank_account_number' => 'Account no.', 'bank_account_name' => 'Account name', 'bank_branch_name' => 'Branch', 'dob' => 'Date of birth',
                'age' => 'Age', 'birthday_month' => 'Birthday month', 'blood_group' => 'Blood group', 'pan_no' => 'PAN', 'aadhar_no' => 'Aadhaar',
                'work_off' => 'Week off', 'role' => 'Role', 'reporting_manager' => 'Reporting manager',
            ][$f] ?? ucfirst(str_replace('_', ' ', $f));
        ?>
        <style>
            .ip-tiles { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-bottom: 14px; }
            @media (max-width: 575px) { .ip-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            .ip-tiles .kp-fact .v { font-size: 1.3rem; }
            .ip-person { border-top: 1px solid var(--kp-line); }
            .ip-person summary { list-style: none; cursor: pointer; padding: 10px 14px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
            .ip-person summary::-webkit-details-marker { display: none; }
            .ip-person summary .c { font-weight: 700; color: var(--kp-navy); min-width: 64px; }
            .ip-person summary .n { flex: 1; min-width: 140px; }
            .ip-person summary .m { font-size: .78rem; color: var(--kp-muted); }
            .ip-key { background: #fff1d6; color: #8a4b00; border-radius: 6px; padding: 1px 6px; font-size: .72rem; font-weight: 700; }
            .ip-diff { width: 100%; font-size: .85rem; margin: 0 14px 10px; width: calc(100% - 28px); }
            .ip-diff td { padding: 4px 6px; border-top: 1px solid #f0f2f7; vertical-align: top; word-break: break-word; }
            .ip-diff td:first-child { color: var(--kp-muted); width: 28%; }
            .ip-diff .old { color: #9a3412; text-decoration: line-through; text-decoration-color: #f0a58a; }
            .ip-diff .new { color: #14532d; font-weight: 600; }
            .ip-diff tr.key td:first-child { color: #8a4b00; font-weight: 700; }
            .ip-mgr { display: grid; grid-template-columns: 1fr 1.2fr; gap: 10px; align-items: center; padding: 9px 14px; border-top: 1px solid var(--kp-line); font-size: .88rem; }
            .ip-mgr .m { font-size: .75rem; color: var(--kp-muted); }
            @media (max-width: 575px) { .ip-mgr { grid-template-columns: 1fr; } }
            .ip-groups td { padding: 8px 14px; }
            .ip-sub { font-size: .74rem; color: var(--kp-muted); white-space: normal; }
            .ip-sticky { position: sticky; bottom: 0; background: #fff; border-top: 1px solid var(--kp-line); padding: 12px 14px; border-radius: 0 0 12px 12px; }
        </style>

        <div class="kp-note warn"><i class="bx bx-info-circle"></i><div><b>Nothing is saved yet.</b> This is a check of <b>{{ $preview['file'] }}</b> against RealtySuite ({{ $preview['seconds'] }}s). Look through it, then press <b>Save these changes</b> at the bottom. Take a database backup first.</div></div>

        <div class="ip-tiles">
            <div class="kp-fact"><div class="l">New people</div><div class="v">{{ $new->count() }}</div></div>
            <div class="kp-fact"><div class="l">Updated</div><div class="v">{{ $upd->count() }}</div><div class="s">{{ $keyCount }} with key changes</div></div>
            <div class="kp-fact"><div class="l">No change</div><div class="v">{{ $same->count() }}</div></div>
            <div class="kp-fact"><div class="l">To check</div><div class="v">{{ count($preview['errors']) }}</div><div class="s">{{ count($missing) }} managers not found</div></div>
        </div>

        <form action="{{ route('user.import') }}" method="POST" id="ipForm">
        @csrf
        <input type="hidden" name="step" value="confirm">
        <input type="hidden" name="token" value="{{ $preview['token'] }}">

        @if($upd->count())
            <section class="kp-panel" style="border-color:var(--kp-gold)">
                <div class="kp-panel-h"><h2><i class="bx bx-key"></i>Key changes: choose what to apply</h2></div>
                <div style="padding:8px 14px 0;font-size:.82rem;color:var(--kp-muted)">These feed team costing and incentives. Untick a line to keep RealtySuite's current values for it (the other changes still save). "Show" lists only those people below. For people who are not Active, CTC and manager are never changed.</div>
                <table class="table table-sm align-middle mb-0 ip-groups">
                    @foreach($groups as $g => $def)
                        <tr>
                            <td style="width:36px"><input type="checkbox" class="form-check-input" name="apply_keys[]" value="{{ $g }}" id="ak-{{ $g }}" checked></td>
                            <td><label for="ak-{{ $g }}" style="font-weight:600">{{ $def['label'] }}</label></td>
                            <td class="text-end" style="white-space:nowrap">{{ $groupCounts[$g] }} {{ \Illuminate\Support\Str::plural('person', $groupCounts[$g]) }}
                                @if($groupCounts[$g])<div class="ip-sub">{{ $groupFill[$g] }} fill a blank · {{ $groupCounts[$g] - $groupFill[$g] }} replace a value</div>@endif
                                @if($g === 'status' && $statusPairs->count())<div class="ip-sub">@foreach($statusPairs as $pair => $n){{ $pair }}: {{ $n }}@if(! $loop->last) · @endif @endforeach</div>@endif
                            </td>
                            <td class="text-end" style="width:70px">@if($groupCounts[$g])<button type="button" class="btn btn-sm btn-kp-ghost ip-show" data-g="{{ $g }}">Show</button>@endif</td>
                        </tr>
                    @endforeach
                </table>
            </section>
        @endif

        @if($missing)
            <section class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-user-pin"></i>Managers not found · {{ count($missing) }}</h2></div>
                <div style="padding:8px 14px;font-size:.82rem;color:var(--kp-muted)">The sheet's manager name didn't match anyone exactly. Pick the right person (close matches are listed; where there is only one, it is already picked, so check it) or leave it blank and set it later on KeyHR &gt; Manager history.</div>
                @foreach($missing as $i => $m)
                    <div class="ip-mgr">
                        <div><b>{{ $m['raw'] }}</b><div class="m">{{ count($m['codes']) }} {{ \Illuminate\Support\Str::plural('person', count($m['codes'])) }}: {{ implode(', ', array_slice($m['codes'], 0, 6)) }}{{ count($m['codes']) > 6 ? '…' : '' }}</div></div>
                        <div>
                            <input type="hidden" name="manager_raw[{{ $i }}]" value="{{ $m['raw'] }}">
                            <select name="manager_pick[{{ $i }}]" class="form-select form-select-sm">
                                <option value="">Leave blank</option>
                                @foreach($m['suggest'] as $sg)<option value="{{ $sg['id'] }}" @selected(count($m['suggest']) === 1)>{{ $sg['label'] }}</option>@endforeach
                            </select>
                            @unless($m['suggest'])<div class="m">No close match.</div>@endunless
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        @if($inactiveMgrs)
            <div class="kp-note warn"><i class="bx bx-user-x"></i>
                <div><b>{{ count($inactiveMgrs) }} Active {{ \Illuminate\Support\Str::plural('person', count($inactiveMgrs)) }} would report to someone who has left.</b> Decide their current manager and set it on KeyHR &gt; Manager history after saving.
                <ul>@foreach($inactiveMgrs as $im)<li>{{ $im['code'] }} {{ $im['name'] }} → {{ $im['manager'] }} ({{ $im['manager_status'] }})</li>@endforeach</ul></div>
            </div>
        @endif

        <?php $otherErrors = array_values(array_filter($preview['errors'], fn ($e) => ! str_starts_with($e, 'Reporting manager "'))); ?>
        @if($otherErrors)
            <div class="kp-note warn"><i class="bx bx-error"></i>
                <div><b>{{ count($otherErrors) }} {{ \Illuminate\Support\Str::plural('thing', count($otherErrors)) }} to check</b> (these rows or fields are skipped, the rest still saves)
                <ul>@foreach($otherErrors as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            </div>
        @endif

        @if($new->count())
            <section class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-user-plus"></i>New people · {{ $new->count() }}</h2></div>
                <div style="overflow-x:auto">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Code</th><th>Name</th><th>Status</th><th>Designation</th><th>Joined</th><th>Manager</th></tr></thead>
                    <tbody>
                    @foreach($new as $c)
                        <tr><td>{{ $c['code'] }}</td><td>{{ $c['name'] }}@foreach($c['notes'] as $n)<div class="kp-note" style="font-size:.75rem;color:var(--kp-muted)">{{ $n }}</div>@endforeach</td>
                            <td>{{ $c['status'] ?: '—' }}</td><td>{{ $c['designation'] ?: '—' }}</td>
                            <td style="white-space:nowrap">{{ $c['joining'] ? \Carbon\Carbon::parse($c['joining'])->format('j M Y') : '—' }}</td><td>{{ $c['manager'] ?? '—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </section>
        @endif

        @if($upd->count())
            <section class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-edit"></i>Changes for people already here · {{ $upd->count() }}</h2>
                    <button type="button" class="btn btn-sm btn-kp-ghost" id="ipOpenAll">Open all</button></div>
                <div style="padding:8px 14px;font-size:.82rem;color:var(--kp-muted)">Only filled cells that differ are listed. What people edit themselves (phone, personal email, addresses, emergency contact, DOB, blood group...) is only filled in where it is blank. <span class="ip-key">KEY</span> = joining/leaving date, status, manager or salary: these feed team costing and incentives.</div>
                <div id="ipFilterNote" class="kp-note" style="display:none;padding:6px 14px;font-size:.82rem">Showing only: <b id="ipFilterName"></b> · <a href="#" id="ipFilterClear">show everyone</a></div>
                @foreach($upd as $c)
                    <?php $hasKey = collect($c['fields'])->contains(fn ($f) => $f[2]); ?>
                    <details class="ip-person" data-groups="{{ collect($c['fields'])->pluck(2)->filter()->unique()->implode(' ') }}">
                        <summary><span class="c">{{ $c['code'] }}</span><span class="n">{{ $c['name'] }}</span>
                            @if($hasKey)<span class="ip-key">KEY</span>@endif
                            <span class="m">{{ count($c['fields']) }} {{ \Illuminate\Support\Str::plural('change', count($c['fields'])) }}</span></summary>
                        <table class="ip-diff">
                            @foreach($c['fields'] as $f => [$old, $newV, $key])
                                <tr class="{{ $key ? 'key' : '' }}"><td>{{ $label($f) }}</td><td><span class="old">{{ $old }}</span> → <span class="new">{{ $newV }}</span></td></tr>
                            @endforeach
                            @foreach($c['notes'] as $n)<tr><td></td><td style="color:var(--kp-muted)">{{ $n }}</td></tr>@endforeach
                        </table>
                    </details>
                @endforeach
            </section>
        @endif

        <section class="kp-panel ip-sticky-wrap" style="border-color:var(--kp-gold)">
            <div class="kp-panel-b">
                <div style="font-size:.8rem;color:var(--kp-muted);margin-bottom:10px">A manager change is saved from today: if someone moved earlier, set the real date on KeyHR &gt; Manager history afterwards. A CTC change adds a salary history line from the month in the sheet's CTC heading. The salary register is not touched. New people start on Welcome@123. The old values of everyone changed are kept on the server.</div>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary"><i class="bx bx-check"></i> Save these changes</button>
                    <a href="{{ route('user.import.form') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </div>
        </section>
        </form>
        <script>
            document.getElementById('ipOpenAll') && document.getElementById('ipOpenAll').addEventListener('click', function () {
                var open = this.textContent === 'Open all';
                document.querySelectorAll('.ip-person').forEach(function (d) { d.open = open; });
                this.textContent = open ? 'Close all' : 'Open all';
            });
            document.querySelectorAll('.ip-show').forEach(function (b) {
                b.addEventListener('click', function () {
                    var g = b.dataset.g;
                    document.querySelectorAll('.ip-person').forEach(function (d) {
                        var on = (' ' + d.dataset.groups + ' ').indexOf(' ' + g + ' ') >= 0;
                        d.style.display = on ? '' : 'none'; d.open = on;
                    });
                    document.getElementById('ipFilterName').textContent = b.closest('tr').querySelector('label').textContent;
                    document.getElementById('ipFilterNote').style.display = '';
                    document.getElementById('ipFilterNote').scrollIntoView({behavior: 'smooth'});
                });
            });
            document.getElementById('ipFilterClear') && document.getElementById('ipFilterClear').addEventListener('click', function (e) {
                e.preventDefault();
                document.querySelectorAll('.ip-person').forEach(function (d) { d.style.display = ''; d.open = false; });
                document.getElementById('ipFilterNote').style.display = 'none';
            });
        </script>
    @endisset

    <section class="kp-panel">
        <div class="kp-panel-h"><h2><i class="bx bx-upload"></i>Upload employees Excel</h2></div>
        <div class="kp-panel-b">
            <form action="{{ route('user.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <input type="hidden" name="step" value="check">
                    <input type="file" name="file" class="form-control" required accept=".xlsx,.xls">
                    <div style="font-size:.82rem;color:var(--kp-muted);margin-top:4px">You can upload HR's master sheet as it is (File &gt; Download &gt; Microsoft Excel). Rows are matched by employee code. You'll see what changes before anything is saved. New people start on Welcome@123 (changed at first sign-in); people already here keep their password.</div>
                </div>
                <button class="btn btn-primary"><i class="bx bx-search-alt"></i> Check file</button>
            </form>
        </div>
    </section>
</div>
@endsection
