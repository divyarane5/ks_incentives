@extends('layouts.app')

@section('content')
@include('include.form-errors')

<div class="container-xxl flex-grow-1 container-p-y">
    <h4 class="fw-bold py-3 mb-4">
        <a href="{{ route('developer.index') }}" class="text-muted fw-light">Developer</a> / Add Developer
    </h4>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Add Developer</h5>
            <small>
                <a class="btn btn-primary" href="{{ route('developer.index') }}">Back</a>
            </small>
        </div>

        <form action="{{ route('developer.store') }}" method="POST">
            @csrf

            <div class="card-body">
                <div class="row">

                    {{-- Developer Name --}}
                    <div class="mb-3 col-md-6">
                        <label class="form-label">Developer Name<span class="text-danger">*</span></label>
                        <input name="name" class="form-control" value="{{ old('name') }}" required>
                    </div>
                    <hr class="mt-4 mb-3">

                    <h5 class="mb-3">Billing Entities</h5>

                    <div id="billing-wrapper">

                        <div class="row billing-row">

                            {{-- Entity Name --}}
                            <div class="mb-3 col-md-5">
                                <label>
                                    Billing Entity Name
                                </label>

                                <input type="text"
                                    name="entity_name[]"
                                    class="form-control">
                            </div>

                            {{-- GSTIN --}}
                            <div class="mb-3 col-md-5">
                                <label>
                                    GSTIN
                                </label>

                                <input type="text"
                                    name="gstin[]"
                                    class="form-control">
                            </div>

                            {{-- Remove --}}
                            <div class="mb-3 col-md-2 d-flex align-items-end">
                                <button type="button"
                                        class="btn btn-danger remove-billing">
                                    X
                                </button>
                            </div>

                        </div>

                    </div>

                    <div class="mb-4">
                        <button type="button"
                                id="add-billing"
                                class="btn btn-secondary btn-sm">
                            + Add Billing Entity
                        </button>
                    </div>

                    <hr class="mt-4 mb-3">

                    <h5 class="mb-3">AOP Ladders</h5>

                    <div id="ladder-wrapper">

                        <div class="row ladder-row">

                            {{-- Start Date --}}
                            <div class="mb-3 col-md-2">
                                <label>Start Date<span class="text-danger">*</span></label>
                                <input type="date" name="aop_s_date[]" class="form-control">
                            </div>

                            {{-- End Date --}}
                            <div class="mb-3 col-md-2">
                                <label>End Date<span class="text-danger">*</span></label>
                                <input type="date" name="aop_e_date[]" class="form-control">
                            </div>

                            {{-- Min AOP --}}
                            <div class="mb-3 col-md-2">
                                <label>Min AOP (Cr)<span class="text-danger">*</span></label>
                                <input type="number" step="0.01" name="min_aop[]" class="form-control">
                            </div>

                            {{-- Max AOP --}}
                            <div class="mb-3 col-md-2">
                                <label>Max AOP (Cr)<span class="text-danger">*</span></label>
                                <input type="number" step="0.01" name="max_aop[]" class="form-control">
                            </div>

                            {{-- Ladder --}}
                            <div class="mb-3 col-md-2">
                                <label>Brokerage (%)<span class="text-danger">*</span></label>
                                <input type="number" step="0.01" name="ladder[]" class="form-control">
                            </div>

                            {{-- Remove --}}
                            <div class="mb-3 col-md-2 d-flex align-items-end">
                                <button type="button" class="btn btn-danger remove-ladder">X</button>
                            </div>

                        </div>

                    </div>

                    {{-- Add More Button --}}
                    <div class="mb-3">
                        <button type="button" id="add-ladder" class="btn btn-secondary btn-sm">
                            + Add More
                        </button>
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">Submit</button>
                    </div>

                </div>
            </div>

        </form>
    </div>
</div>

{{-- JS --}}
<script>
document.getElementById('add-ladder').addEventListener('click', function () {
    let wrapper = document.getElementById('ladder-wrapper');
    let row = document.querySelector('.ladder-row').cloneNode(true);

    row.querySelectorAll('input').forEach(input => input.value = '');

    wrapper.appendChild(row);
});

// Remove row
document.addEventListener('click', function (e) {
    if (e.target.classList.contains('remove-ladder')) {
        let rows = document.querySelectorAll('.ladder-row');
        if (rows.length > 1) {
            e.target.closest('.ladder-row').remove();
        }
    }
});

// ✅ NEW: Prevent empty ladder rows from submitting
document.querySelector('form').addEventListener('submit', function () {

    // Billing Entities

    document.querySelectorAll('.billing-row').forEach(row => {

        let inputs = row.querySelectorAll('input');

        let isEmpty = true;

        inputs.forEach(input => {

            if (input.value.trim() !== '') {
                isEmpty = false;
            }

        });

        if (isEmpty) {

            inputs.forEach(input => {
                input.disabled = true;
            });

        }

    });

    // AOP Ladders

    document.querySelectorAll('.ladder-row').forEach(row => {

        let inputs = row.querySelectorAll('input');

        let isEmpty = true;

        inputs.forEach(input => {

            if (input.value.trim() !== '') {
                isEmpty = false;
            }

        });

        if (isEmpty) {

            inputs.forEach(input => {
                input.disabled = true;
            });

        }

    });

});
// Add Billing Entity

document.getElementById('add-billing').addEventListener('click', function () {

    let wrapper = document.getElementById('billing-wrapper');

    let row = document.querySelector('.billing-row').cloneNode(true);

    row.querySelectorAll('input').forEach(input => {
        input.value = '';
    });

    wrapper.appendChild(row);
});

// Remove Billing Entity

document.addEventListener('click', function (e) {

    if (e.target.classList.contains('remove-billing')) {

        let rows = document.querySelectorAll('.billing-row');

        if (rows.length > 1) {

            e.target.closest('.billing-row').remove();
        }
    }
});
</script>
@endsection