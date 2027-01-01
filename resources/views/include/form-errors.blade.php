{{-- Why a form was not saved. Include near the top of a page whose form has no error messages of its own. --}}
@if ($errors->any())
<div class="alert alert-danger alert-dismissible rs-form-errors" role="alert">
    <strong><i class="bx bx-error-circle"></i> Not saved. Please fix:</strong>
    <ul class="mb-0 mt-1 ps-3">
        @foreach ($errors->all() as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif
