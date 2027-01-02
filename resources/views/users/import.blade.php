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

    <section class="kp-panel">
        <div class="kp-panel-h"><h2><i class="bx bx-upload"></i>Upload employees Excel</h2></div>
        <div class="kp-panel-b">
            <form action="{{ route('user.import') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <input type="file" name="file" class="form-control" required accept=".xlsx,.xls">
                    <div style="font-size:.82rem;color:var(--kp-muted);margin-top:4px">Rows are matched by employee code: existing people are updated (their password is not touched), new codes are added with the starting password Welcome@123 (changed at first sign-in).</div>
                </div>
                <button class="btn btn-primary"><i class="bx bx-upload"></i> Upload &amp; import</button>
            </form>
        </div>
    </section>
</div>
@endsection
