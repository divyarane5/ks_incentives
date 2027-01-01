@extends('layouts.app')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y" style="max-width: 980px">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h4 class="fw-bold mb-0">
            <a href="{{ route('booking.index') }}" class="text-muted fw-light">Bookings /</a> Add booking
        </h4>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('booking.index') }}"><i class="bx bx-chevron-left"></i> Back</a>
    </div>

    <form action="{{ route('booking.store') }}" method="POST" novalidate>
        @csrf
        @include('booking._form')
        <div class="bkf"><div class="bkf-actions">
            <button type="submit" class="btn btn-primary"><i class="bx bx-check"></i> Save booking</button>
            <a href="{{ route('booking.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div></div>
    </form>
</div>
@endsection

@section('script')
@stack('booking_form_js')
@endsection
