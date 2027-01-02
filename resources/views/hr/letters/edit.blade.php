@extends('layouts.app')

@section('content')
@include('hr.partials.hr-styles')
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:1000px">
    <div class="kp-crumb"><a href="{{ route('letters.index') }}">Letters</a> <i class="bx bx-chevron-right"></i> <span>Edit letter</span></div>
    <h4 class="mb-3">Edit letter · {{ $letter->user?->name }}</h4>
    @if($errors->any())<div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ route('letters.update', $letter) }}" class="hr-form">
        @csrf @method('PUT')
        <div class="kp-panel">
            <div class="kp-panel-h"><h2><i class="bx bx-edit"></i>Change what you need</h2><a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('letters.pdf', ['letter' => $letter, 'unsigned' => 1]) }}">Current PDF</a></div>
            <div class="kp-panel-b row g-3" style="padding:14px">
                @if($letter->signed_pdf)
                    <div class="col-12"><div class="alert alert-warning py-2 mb-0">This letter has a copy signed with the DSC token. If you change the text, date or reference, that copy is set aside and you'll need to sign the new PDF and upload it again.</div></div>
                @endif
                <div class="col-6 col-md-4"><label class="form-label">Letter date</label><input type="date" name="letter_date" class="form-control" value="{{ old('letter_date', $letter->letter_date->toDateString()) }}" required></div>
                <div class="col-6 col-md-8"><label class="form-label">Reference</label><input name="reference" class="form-control" value="{{ old('reference', $letter->reference) }}"></div>
                <div class="col-12">
                    <label class="form-label">Signature</label>
                    @php $cur = $letter->no_signature ? 'none' : (string) $letter->letter_signatory_id; @endphp
                    <select name="signatory" class="form-select raw-select">
                        @if(config('letters.dsc'))
                        <option value="none" @selected(old('signatory', $cur) === 'none' || old('signatory', $cur) === '')>DSC token: leave space, I'll sign the PDF and upload it</option>
                        @elseif($signatories->isEmpty())
                            <option value="none">No signature yet: add the HR signature first</option>
                        @endif
                        @foreach($signatories as $s)
                            <option value="{{ $s->id }}" @selected(old('signatory', $cur) == $s->id)>Signature image: {{ $s->name }}{{ $s->designation ? ', '.$s->designation : '' }}{{ $s->company ? ' ('.$s->company.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12"><label class="form-label">Subject</label><input name="subject" class="form-control" value="{{ old('subject', $letter->subject) }}"></div>
                <div class="col-12"><label class="form-label">Letter text</label><textarea name="body" class="form-control" rows="18" style="line-height:1.5" required>{{ old('body', $letter->body) }}</textarea></div>
            </div>
        </div>
        <div class="kp-savebar">
            <a href="{{ route('letters.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button class="btn btn-primary"><i class="bx bx-check"></i> Save changes</button>
        </div>
    </form>
</div>
@endsection
