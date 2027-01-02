@use('App\Support\PeopleFormat', 'F')
@extends('layouts.app')

@section('content')
@include('users.partials.people-styles')
@php
    $v = fn ($f) => old($f, $user->$f);
    $dateVal = fn ($f) => old($f, $user->$f ? \Carbon\Carbon::parse($user->$f)->format('Y-m-d') : '');
    $err = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $manager = $user->latestReportingManagerHistory?->manager ?? ($user->reporting_manager_id ? \App\Models\User::find($user->reporting_manager_id) : null);
@endphp
<style>
    .md-wrap { max-width: 900px; }
    .md-photo { display: flex; gap: 14px; align-items: center; }
    .md-photo img, .md-photo .kp-avatar-initials { width: 84px; height: 84px; border-radius: 50%; object-fit: cover; }
    .md-note { font-size: .82rem; color: var(--kp-muted); }
    .md-ro .v { font-weight: 600; }
    .md-save { position: sticky; bottom: 0; background: #fff; padding: 10px 0; z-index: 5; }
    .md-save .btn { min-height: 46px; border-radius: 10px; font-weight: 600; width: 100%; max-width: 320px; }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp md-wrap">
    <div class="kp-crumb"><a href="{{ route('me.dashboard') }}">KeyMe</a> <i class="bx bx-chevron-right"></i> <span>My details</span></div>

    @if($errors->any())
        <div class="alert alert-danger">Not saved: {{ collect($errors->all())->unique()->implode(' ') }}</div>
    @endif

    <form method="POST" action="{{ route('update_profile') }}" enctype="multipart/form-data">
        @csrf

        <section class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-user"></i>{{ $user->name }}</h2><span class="kp-note">{{ $user->employee_code }}</span></div>
            <div class="kp-panel-b">
                <div class="md-photo mb-3">
                    @if($user->photo)
                        <img src="{{ asset('storage/'.$user->photo) }}" alt="">
                    @else
                        <div class="kp-avatar-initials">{{ F::initials($user->name) }}</div>
                    @endif
                    <div style="flex:1;min-width:0">
                        <label class="form-label">Photo</label>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="form-control {{ $err('photo') }}">
                        <div class="md-note">A clear face photo, JPG or PNG, up to 5 MB. Used on your card and celebration posts.</div>
                    </div>
                </div>
                <div class="row g-3 md-ro">
                    @foreach([
                        ['Designation', $user->designation?->name],
                        ['Department', $user->department?->name],
                        ['Reports to', $manager?->name],
                        ['Location', $user->location?->name],
                        ['Joined', F::date($user->joining_date)],
                        ['Official email', $user->official_email ?: $user->email],
                    ] as [$l, $val])
                        <div class="col-6 col-md-4"><div class="md-note">{{ $l }}</div><div class="v">{{ $val ?: '—' }}</div></div>
                    @endforeach
                </div>
                <div class="md-note mt-2">Job details are kept by HR. Ask HR if something here is wrong.</div>
            </div>
        </section>

        <section class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-phone"></i>Contact and personal</h2></div>
            <div class="kp-panel-b row g-3">
                <div class="col-6 col-md-4">
                    <label class="form-label">Date of birth</label>
                    <input type="date" name="dob" value="{{ $dateVal('dob') }}" class="form-control {{ $err('dob') }}">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Blood group</label>
                    <input type="text" name="blood_group" value="{{ $v('blood_group') }}" class="form-control {{ $err('blood_group') }}" list="bloodList" maxlength="5">
                    <datalist id="bloodList">@foreach(['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $b)<option value="{{ $b }}">@endforeach</datalist>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label">Personal mobile</label>
                    <input type="tel" inputmode="tel" name="personal_contact" value="{{ $v('personal_contact') }}" class="form-control {{ $err('personal_contact') }}" maxlength="15">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Personal email</label>
                    <input type="email" name="personal_email" value="{{ $v('personal_email') }}" class="form-control {{ $err('personal_email') }}">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Marital status</label>
                    <select name="marital_status" class="form-select">
                        <option value="">—</option>
                        @foreach(config('constants.MARITAL_STATUS_OPTIONS', []) as $k => $l)
                            <option value="{{ $k }}" {{ strtolower((string) $v('marital_status')) === $k ? 'selected' : '' }}>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Marriage date</label>
                    <input type="date" name="marriage_date" value="{{ $dateVal('marriage_date') }}" class="form-control {{ $err('marriage_date') }}">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Languages known</label>
                    <input type="text" name="languages_known" value="{{ $v('languages_known') }}" class="form-control" placeholder="e.g. English, Hindi, Marathi" maxlength="190">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Education</label>
                    <input type="text" name="education_qualification" value="{{ $v('education_qualification') }}" class="form-control" placeholder="e.g. B.Com" maxlength="190">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Current address</label>
                    <textarea name="communication_address" id="communication_address" class="form-control" rows="2" maxlength="500">{{ $v('communication_address') }}</textarea>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label d-flex justify-content-between">
                        <span>Permanent address</span>
                        <a href="#" class="small" onclick="document.getElementById('permanent_address').value = document.getElementById('communication_address').value; return false;">Same as current</a>
                    </label>
                    <textarea name="permanent_address" id="permanent_address" class="form-control" rows="2" maxlength="500">{{ $v('permanent_address') }}</textarea>
                </div>
            </div>
        </section>

        <section class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-first-aid"></i>Emergency contact</h2></div>
            <div class="kp-panel-b row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label">Name</label>
                    <input type="text" name="emergency_contact_name" value="{{ $v('emergency_contact_name') }}" class="form-control" maxlength="120">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Relationship</label>
                    <input type="text" name="emergency_contact_relationship" value="{{ $v('emergency_contact_relationship') }}" class="form-control" list="relList" maxlength="40">
                    <datalist id="relList">@foreach(['Father','Mother','Spouse','Brother','Sister','Friend'] as $r)<option value="{{ $r }}">@endforeach</datalist>
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Number</label>
                    <input type="tel" inputmode="tel" name="emergency_contact_number" value="{{ $v('emergency_contact_number') }}" class="form-control {{ $err('emergency_contact_number') }}" maxlength="15">
                </div>
            </div>
        </section>

        <section class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-credit-card"></i>Bank and IDs</h2></div>
            <div class="kp-panel-b">
                <div class="row g-3 md-ro">
                    @foreach([
                        ['Bank', $user->bank_name],
                        ['Account number', $user->bank_account_number ? F::mask($user->bank_account_number) : null],
                        ['IFSC', $user->ifsc_code],
                        ['PAN', $user->pan_no ? F::mask(strtoupper($user->pan_no)) : null],
                        ['Aadhaar', $user->aadhar_no ? F::mask($user->aadhar_no) : null],
                        ['UAN', $user->uan_number],
                    ] as [$l, $val])
                        <div class="col-6 col-md-4"><div class="md-note">{{ $l }}</div><div class="v">{{ $val ?: 'Not given' }}</div></div>
                    @endforeach
                </div>
                <div class="md-note mt-2">Your salary is paid to this account, so only HR can change it. Send HR a cancelled cheque or bank letter to update it.</div>
            </div>
        </section>

        <div class="md-save">
            <button class="btn btn-primary" type="submit"><i class="bx bx-check"></i> Save my details</button>
            <a href="{{ route('me.password') }}" class="btn btn-link">Change password</a>
        </div>
    </form>
</div>
@endsection
