@extends('layouts.app')

@section('content')
@include('include.form-errors')

<div class="container-xxl flex-grow-1 container-p-y">
    <h4 class="fw-bold py-3 mb-4">
        <a href="{{ route('developer.index') }}" class="text-muted fw-light">Developer</a> / Edit
    </h4>


<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Edit Developer</h5>
        <small>
            <a class="btn btn-primary" href="{{ route('developer.index') }}">Back</a>
        </small>
    </div>

    <form action="{{ route('developer.update', $developer->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card-body">
            <div class="row">

                {{-- Developer Name --}}
                <div class="mb-3 col-md-6">
                    <label>Developer Name<span class="text-danger">*</span></label>
                    <input name="name" class="form-control"
                           value="{{ old('name', $developer->name) }}" required>
                </div>

                <hr class="mt-4 mb-3">

                <h5 class="mb-3">Billing Entities</h5>

                <div id="billing-wrapper">

                    @if($developer->billingEntities->count() > 0)

                        @foreach($developer->billingEntities as $entity)

                        <div class="row billing-row">

                            <div class="mb-3 col-md-5">
                                <label>Billing Entity Name</label>

                                <input type="hidden" name="entity_id[]" value="{{ $entity->id }}">
                                <input type="text"
                                    name="entity_name[]"
                                    value="{{ $entity->entity_name }}"
                                    class="form-control">
                            </div>

                            <div class="mb-3 col-md-5">
                                <label>GSTIN</label>

                                <input type="text"
                                    name="gstin[]"
                                    value="{{ $entity->gstin }}"
                                    class="form-control">
                            </div>

                            <div class="mb-3 col-md-2 d-flex align-items-end">
                                <button type="button"
                                        class="btn btn-danger remove-billing">
                                    X
                                </button>
                            </div>

                        </div>

                        @endforeach

                    @else

                        <div class="row billing-row">

                            <div class="mb-3 col-md-5">
                                <label>Billing Entity Name</label>

                                <input type="hidden" name="entity_id[]" value="">
                                <input type="text"
                                    name="entity_name[]"
                                    class="form-control">
                            </div>

                            <div class="mb-3 col-md-5">
                                <label>GSTIN</label>

                                <input type="text"
                                    name="gstin[]"
                                    class="form-control">
                            </div>

                            <div class="mb-3 col-md-2 d-flex align-items-end">
                                <button type="button"
                                        class="btn btn-danger remove-billing">
                                    X
                                </button>
                            </div>

                        </div>

                    @endif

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

                    @if($developer->ladders->count() > 0)

                        @foreach($developer->ladders as $ladder)
                        <div class="row ladder-row">

                            <div class="mb-3 col-md-2">
                                <label>Start Date</label>
                                <input type="date" name="aop_s_date[]"
                                       value="{{ $ladder->aop_s_date }}"
                                       class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>End Date</label>
                                <input type="date" name="aop_e_date[]"
                                       value="{{ $ladder->aop_e_date }}"
                                       class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>Min AOP</label>
                                <input type="number" step="0.01" name="min_aop[]"
                                       value="{{ $ladder->min_aop }}"
                                       class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>Max AOP</label>
                                <input type="number" step="0.01" name="max_aop[]"
                                       value="{{ $ladder->max_aop }}"
                                       class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>Brokerage (%)</label>
                                <input type="number" step="0.01" name="ladder[]"
                                       value="{{ $ladder->ladder }}"
                                       class="form-control">
                            </div>

                            <div class="mb-3 col-md-2 d-flex align-items-end">
                                <button type="button" class="btn btn-danger remove-ladder">X</button>
                            </div>

                        </div>
                        @endforeach

                    @else

                        {{-- Default empty row --}}
                        <div class="row ladder-row">

                            <div class="mb-3 col-md-2">
                                <label>Start Date</label>
                                <input type="date" name="aop_s_date[]" class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>End Date</label>
                                <input type="date" name="aop_e_date[]" class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>Min AOP</label>
                                <input type="number" step="0.01" name="min_aop[]" class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>Max AOP</label>
                                <input type="number" step="0.01" name="max_aop[]" class="form-control">
                            </div>

                            <div class="mb-3 col-md-2">
                                <label>Brokerage (%)</label>
                                <input type="number" step="0.01" name="ladder[]" class="form-control">
                            </div>

                            <div class="mb-3 col-md-2 d-flex align-items-end">
                                <button type="button" class="btn btn-danger remove-ladder">X</button>
                            </div>

                        </div>

                    @endif

                </div>

                <div class="mb-3">
                    <button type="button" id="add-ladder" class="btn btn-secondary btn-sm">
                        + Add More
                    </button>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">
                        Update
                    </button>
                </div>

            </div>
        </div>
    </form>
</div>


</div>

<script>
// Add new row
document.getElementById('add-ladder').addEventListener('click', function () {
    let wrapper = document.getElementById('ladder-wrapper');
    let firstRow = document.querySelector('.ladder-row');

    if (!firstRow) return; // safety

    let row = firstRow.cloneNode(true);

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
// Add Billing Entity

document.getElementById('add-billing').addEventListener('click', function () {

    let wrapper = document.getElementById('billing-wrapper');

    let firstRow = document.querySelector('.billing-row');

    if (!firstRow) return;

    let row = firstRow.cloneNode(true);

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
