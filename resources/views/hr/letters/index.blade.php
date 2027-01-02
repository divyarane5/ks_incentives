@extends('layouts.app')

@section('content')
@include('hr.partials.hr-styles')
<style>
    .hr-signed { background: #f6f8fb; border-radius: 10px; padding: 10px 12px; margin: -4px 0 10px; }
    .hr-sig-thumb { width: 86px; height: 46px; background: #fff; border: 1px solid var(--kp-line); border-radius: 8px; position: relative; flex-shrink: 0; display: flex; align-items: center; padding: 3px; }
    .hr-sig-thumb img { max-width: 60px; max-height: 38px; }
    .hr-sig-thumb img.st { position: absolute; right: 3px; top: 3px; max-width: 34px; max-height: 38px; opacity: .85; }
</style>
<div class="container-xxl flex-grow-1 container-p-y kp" style="max-width:1300px">
    <div class="kp-crumb"><a href="{{ route('users.index') }}">KeyPeople</a> <i class="bx bx-chevron-right"></i> <span>Letters</span></div>
    <div class="hr-head">
        <div><h4>Letters</h4><div class="sub">Offer, appointment, confirmation, increment, relieving and experience letters.</div></div>
        <a href="{{ route('letters.create', request()->only('user_id')) }}" class="btn btn-primary"><i class="bx bx-file-blank"></i> Issue a letter</a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="kp-panel">
                <div class="kp-panel-h">
                    <h2><i class="bx bx-envelope"></i>Issued letters</h2>
                    <form method="GET" style="min-width:200px">
                        <select name="user_id" class="form-select form-select-sm" onchange="this.form.submit()" data-live-search="true">
                            <option value="">Everyone</option>
                            @foreach($people as $p)<option value="{{ $p->id }}" {{ request('user_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}{{ $p->status !== 'Active' ? ' (left)' : '' }}</option>@endforeach
                        </select>
                    </form>
                </div>
                <div class="kp-panel-b">
                    @forelse($letters as $l)
                        <ul class="kp-list"><li>
                            <div class="ic"><i class="bx bx-file"></i></div>
                            <div class="bd">
                                <div class="t">{{ $l->subject ?: ucfirst($l->type).' letter' }}</div>
                                <div class="m"><a href="{{ route('users.show', $l->user_id) }}">{{ $l->user?->name }}</a> · {{ $l->letter_date->format('d M Y') }} · {{ $l->reference }}</div>
                                <div class="m">Issued by {{ $l->issuer?->name ?? '—' }}@if($l->signed_pdf) · <span class="text-success">Signed</span>@endif</div>
                                <div class="m ltr-receipt">
                                    @if($l->acknowledged_at)
                                        <span class="hr-status approved" title="{{ $l->acknowledged_via === 'app' ? 'In RealtySuite' : 'From the email link' }}"><i class="bx bx-check-double"></i> Acknowledged {{ $l->acknowledged_at->format('d M, h:i A') }}</span>
                                    @elseif($l->opened_at)
                                        <span class="hr-status pending"><i class="bx bx-show"></i> Opened {{ $l->opened_at->format('d M, h:i A') }}</span>
                                    @elseif($l->emailed_at)
                                        <span class="hr-status pending"><i class="bx bx-mail-send"></i> Emailed {{ $l->emailed_at->format('d M, h:i A') }}</span>
                                    @else
                                        <span class="hr-status cancelled">Not emailed yet</span>
                                    @endif
                                    @if($l->emailed_at && ($l->opened_at || $l->acknowledged_at)) <span class="text-muted">· emailed {{ $l->emailed_at->format('d M') }}</span>@endif
                                </div>
                            </div>
                            <div class="r d-flex gap-1 flex-wrap justify-content-end">
                                <a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('letters.pdf', $l) }}">PDF</a>
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('letters.edit', $l) }}" title="Edit this letter"><i class="bx bx-edit"></i></a>
                                @if(config('letters.dsc'))
                                <button type="button" class="btn btn-sm {{ $l->signed_pdf ? 'btn-success' : 'btn-outline-secondary' }}" data-bs-toggle="collapse" data-bs-target="#signed{{ $l->id }}" title="Signed with the USB token (DSC)">
                                    <i class="bx {{ $l->signed_pdf ? 'bx-check-shield' : 'bx-shield' }}"></i>
                                </button>
                                @endif
                                <form method="POST" action="{{ route('letters.email', $l) }}" onsubmit="return confirm('Email this letter{{ $l->signed_pdf ? ' (signed copy)' : '' }} to {{ e(addslashes($l->user?->name)) }} at {{ e(addslashes($l->user?->official_email ?: ($l->user?->personal_email ?: $l->user?->email))) }}?')">@csrf
                                    <button class="btn btn-sm {{ $l->emailed_at ? 'btn-outline-success' : 'btn-outline-primary' }}" title="{{ $l->emailed_at ? 'Emailed '.$l->emailed_at->format('d M, h:i A').' to '.$l->emailed_to : 'Email to the employee' }}"><i class="bx {{ $l->emailed_at ? 'bx-mail-send' : 'bx-envelope' }}"></i></button>
                                </form>
                                <form method="POST" action="{{ route('letters.destroy', $l) }}" onsubmit="return confirm('Remove this letter? The person will no longer see it.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bx bx-trash"></i></button></form>
                            </div>
                        </li></ul>
                        @if(config('letters.dsc'))
                        <div class="collapse" id="signed{{ $l->id }}">
                            <div class="hr-signed">
                                @if($l->signed_pdf)
                                    <div class="small mb-2"><i class="bx bx-check-shield text-success"></i> The person sees the copy signed with the token.
                                        <a target="_blank" href="{{ route('letters.pdf', ['letter' => $l, 'unsigned' => 1]) }}">App copy</a></div>
                                @else
                                    <div class="small mb-2">Signing with the USB token (DSC)? <a href="{{ route('letters.pdf', ['letter' => $l, 'download' => 1, 'unsigned' => 1]) }}">Download the unsigned PDF</a>, sign it on your computer (Adobe Reader or emSigner), then upload it here.</div>
                                @endif
                                <form method="POST" action="{{ route('letters.signed', $l) }}" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap align-items-center">
                                    @csrf
                                    <input type="file" name="signed_pdf" accept="application/pdf" class="form-control form-control-sm" style="max-width:260px" required>
                                    <button class="btn btn-sm btn-primary">{{ $l->signed_pdf ? 'Replace' : 'Upload signed PDF' }}</button>
                                </form>
                                @if($l->signed_pdf)
                                    <form method="POST" action="{{ route('letters.signed', $l) }}" class="mt-1">@csrf<input type="hidden" name="remove" value="1"><button class="btn btn-link btn-sm p-0 text-danger">Remove signed copy</button></form>
                                @endif
                            </div>
                        </div>
                        @endif
                    @empty
                        <div class="kp-empty">No letters issued yet.</div>
                    @endforelse
                    <div class="mt-2">{{ $letters->links('pagination::bootstrap-5') }}</div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            @if(config('letters.dsc'))
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-shield-quarter"></i>Signing with the DSC token</h2></div>
                <div class="kp-panel-b" style="font-size:.85rem">
                    <ol class="mb-0 ps-3">
                        <li>Issue the letter and download its PDF.</li>
                        <li>Open it in Adobe Reader with the token plugged in: All tools &gt; Use a certificate &gt; Digitally sign, and draw the box in the empty space under "For …".</li>
                        <li>Upload the signed copy on that letter here (<i class="bx bx-shield"></i>). Employees then see the signed version.</li>
                        <li>Press <i class="bx bx-envelope"></i> to email it to the employee.</li>
                    </ol>
                </div>
            </div>
            @else
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-list-check"></i>How it works</h2></div>
                <div class="kp-panel-b" style="font-size:.85rem">
                    <ol class="mb-0 ps-3">
                        <li>Issue the letter. The HR signature is printed on it.</li>
                        <li>Press <i class="bx bx-envelope"></i> to email it to the person's official email.</li>
                        <li>They open the link in the email and press Acknowledge. The letter here then shows Acknowledged.</li>
                    </ol>
                </div>
            </div>
            @endif
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-pen"></i>HR signature</h2><a href="{{ route('letters.signatory.edit') }}" class="btn btn-sm btn-outline-primary">Add</a></div>
                <div class="kp-panel-b">
                    <div class="small text-muted mb-2">Upload the HR signature (and stamp) once. Every letter you issue is printed with it.</div>
                    @forelse($signatories as $s)
                        <ul class="kp-list"><li>
                            <div class="hr-sig-thumb">
                                @if($s->url('signature'))<img src="{{ $s->url('signature') }}" alt="">@endif
                                @if($s->url('stamp'))<img src="{{ $s->url('stamp') }}" alt="" class="st">@endif
                            </div>
                            <div class="bd">
                                <div class="t">{{ $s->name }}
                                    @if($s->is_default)<span class="hr-status approved">Default</span>@endif
                                    @unless($s->active)<span class="hr-status cancelled">Off</span>@endunless
                                </div>
                                <div class="m">{{ $s->designation ?: 'Authorised signatory' }} · {{ $s->company ?: 'All companies' }}</div>
                            </div>
                            <div class="r"><a href="{{ route('letters.signatory.edit', $s) }}" class="btn btn-sm btn-outline-secondary">Edit</a></div>
                        </li></ul>
                    @empty
                        <div class="kp-empty">No signature image yet.</div>
                    @endforelse
                </div>
            </div>
            <div class="kp-panel">
                <div class="kp-panel-h"><h2><i class="bx bx-layout"></i>Templates</h2><a href="{{ route('letters.template.edit') }}" class="btn btn-sm btn-outline-primary">New</a></div>
                <div class="kp-panel-b">
                    <ul class="kp-list">
                        @foreach($templates as $t)
                            <li>
                                <div class="bd">
                                    <div class="t">{{ $t->name }} @unless($t->active)<span class="hr-status cancelled">Not in use</span>@endunless</div>
                                    <div class="m">{{ \App\Models\LetterTemplate::TYPES[$t->type] ?? $t->type }} · {{ $t->subject }}</div>
                                </div>
                                <div class="r"><a href="{{ route('letters.template.edit', $t) }}" class="btn btn-sm btn-outline-secondary">Edit</a></div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
