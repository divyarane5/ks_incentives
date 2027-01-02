@extends('layouts.app')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y" style="max-width: 980px">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h4 class="fw-bold mb-0">
            <a href="{{ route('booking.show', $booking->id) }}" class="text-muted fw-light">Booking #{{ $booking->id }} /</a> Edit
        </h4>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('booking.show', $booking->id) }}"><i class="bx bx-chevron-left"></i> Back</a>
    </div>

    <form action="{{ route('booking.update', $booking->id) }}" method="POST" novalidate>
        @csrf
        @method('PUT')
        @include('booking._form')

        <div class="bkf"><div class="card mb-3"><div class="card-body"><div class="row g-3">
                    {{-- Team at the time of booking (used for manager incentives) --}}
                    <div class="col-md-12 mt-2">
                        <h6 class="mb-1">Team at the time of booking</h6>
                        <small class="text-muted">
                            Used for TL, Sr. TL and Cluster Head incentives.
                            @if ($booking->team_source === 'manual')
                                Set by hand.
                            @else
                                Filled automatically from the reporting chain on the booking date.
                            @endif
                        </small>
                    </div>
                    @foreach (['tl_user_id' => 'TL', 'sr_tl_user_id' => 'Sr. TL', 'ch_user_id' => 'CH'] as $field => $role)
                        <div class="mb-3 col-md-4">
                            <label class="form-label">{{ $role === 'CH' ? 'Cluster Head' : $role }}</label>
                            <select name="{{ $field }}" class="form-control">
                                <option value="">None</option>
                                @foreach ($teamOptions[$role] as $person)
                                    <option value="{{ $person->id }}" {{ (string) old($field, $booking->$field) === (string) $person->id ? 'selected' : '' }}>
                                        {{ $person->name }}{{ $person->status === 'Exited' ? ' (left)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="mb-3 col-md-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="team_auto" value="1" id="team_auto">
                            <label class="form-check-label" for="team_auto">Fill the team again automatically from the reporting chain</label>
                        </div>
                    </div>

        </div></div></div>
        <div class="bkf-actions">
            <button type="submit" class="btn btn-primary"><i class="bx bx-check"></i> Save changes</button>
            <a href="{{ route('booking.show', $booking->id) }}" class="btn btn-outline-secondary">Cancel</a>
        </div></div>
    </form>
</div>
@endsection

@section('script')
@stack('booking_form_js')
@endsection
