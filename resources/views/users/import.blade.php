@extends('layouts.app')
@section('content')
@include('users.partials.people-styles')
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:900px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyHR</a> <i class="bx bx-chevron-right"></i> <span>Upload employees</span></div>

    @if(session('import_done'))
        <div class="alert alert-success">{{ session('import_done') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if(session('import_errors'))
        <div class="alert alert-warning">
            <b>Rows with problems</b>
            <ul class="mb-0">@foreach(session('import_errors') as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if($logins = session('new_logins'))
        <section class="kp-panel" style="border:2px solid var(--kp-gold)">
            <div class="kp-panel-h"><h2><i class="bx bx-key"></i>Starting passwords for {{ count($logins) }} new {{ \Illuminate\Support\Str::plural('person', count($logins)) }}</h2>
                <button type="button" class="btn btn-sm btn-kp" id="dlLogins"><i class="bx bx-download"></i> Download list</button></div>
            <div class="kp-panel-b">
                <div class="mb-2" style="font-size:.9rem">Shown only once. Download the list or send each person theirs now. They must choose their own password after signing in. People who were already in RealtySuite keep their current password.</div>
                <div style="overflow-x:auto">
                <table class="table table-sm align-middle mb-0">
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
                    <div style="font-size:.82rem;color:var(--kp-muted);margin-top:4px">Rows are matched by employee code: existing people are updated (their password is not touched), new codes are added with a one-off starting password.</div>
                </div>
                <button class="btn btn-primary"><i class="bx bx-upload"></i> Upload &amp; import</button>
            </form>
        </div>
    </section>
</div>
@endsection
