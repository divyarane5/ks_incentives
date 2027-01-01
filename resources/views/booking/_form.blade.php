{{--
    Booking form, shared by Add Booking and Edit Booking.
    Needs: $developer_name, $project_name (with developer_id, base_brokerage_percent), $salesManagers, optional $booking.
    On Add Booking a missing developer or project can be typed in ("+ New developer" / "+ New project");
    one Submit saves the developer, the project (with its developer and base brokerage %) and the booking.
--}}
@php
    $booking = $booking ?? null;
    $isNew = ! $booking;
    $v = fn ($field, $default = null) => old($field, $booking ? $booking->$field : $default);
    $dateVal = function ($field) use ($booking) {
        $value = old($field, $booking ? $booking->$field : null);
        return $value ? substr((string) $value, 0, 10) : '';
    };
    $devPicked = (string) old('developer_id', $booking->developer_id ?? '');
    $projPicked = (string) old('project_id', $booking->project_id ?? '');
    $active = $salesManagers->filter(fn ($u) => $u->status !== 'Exited');
    $left = $salesManagers->filter(fn ($u) => $u->status === 'Exited');
    $salesPicked = (string) old('sales_user_id', $booking->sales_user_id ?? '');
@endphp

<style>
    .bkf .card { border-radius: 14px; }
    .bkf .bkf-sec { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--rs-navy, #011e48); margin: 4px 0 10px; }
    .bkf .form-label { font-weight: 600; font-size: .82rem; margin-bottom: 4px; }
    .bkf .form-control, .bkf .form-select { min-height: 44px; border-radius: 10px; font-size: 15px; }
    .bkf .req { color: #b42318; }
    .bkf .bkf-new { background: #f6f8fb; border: 1px dashed #c9d2e0; border-radius: 12px; padding: 12px; margin-top: 8px; }
    .bkf .bkf-new .title { font-weight: 700; font-size: .85rem; color: var(--rs-navy, #011e48); margin-bottom: 8px; }
    .bkf .bkf-hint { font-size: .76rem; color: #6b778c; margin-top: 4px; }
    .bkf .bkf-actions { position: sticky; bottom: 0; background: #fff; padding: 12px 0; border-top: 1px solid #eef1f6; z-index: 2; display: flex; gap: 8px; }
    .bkf .bkf-actions .btn { min-height: 46px; border-radius: 10px; font-weight: 700; flex: 1 1 auto; }
    @media (min-width: 768px) { .bkf .bkf-actions .btn { flex: 0 0 auto; min-width: 160px; } }
</style>

@include('include.form-errors')

<div class="bkf">
    {{-- ================= BOOKING ================= --}}
    <div class="card mb-3"><div class="card-body">
        <div class="bkf-sec">Booking</div>
        <div class="row g-3">
            <div class="col-6 col-md-4">
                <label class="form-label" for="booking_date">Booking date <span class="req">*</span></label>
                <input class="form-control @error('booking_date') is-invalid @enderror" id="booking_date" name="booking_date" type="date"
                    value="{{ $dateVal('booking_date') }}" max="{{ now()->addYear()->toDateString() }}" required>
                @error('booking_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="lead_source">Lead source</label>
                <input id="lead_source" name="lead_source" class="form-control" value="{{ $v('lead_source') }}" placeholder="e.g. 99acres">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="sales_user_id">Sales person (FOS) <span class="req">*</span></label>
                <select id="sales_user_id" name="sales_user_id" class="form-select @error('sales_user_id') is-invalid @enderror" required>
                    <option value="">Select sales person</option>
                    <optgroup label="Working">
                        @foreach ($active as $person)
                            <option value="{{ $person->id }}" @selected($salesPicked === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </optgroup>
                    @if ($left->count())
                    <optgroup label="Left the company">
                        @foreach ($left as $person)
                            <option value="{{ $person->id }}" @selected($salesPicked === (string) $person->id)>{{ $person->name }} (left)</option>
                        @endforeach
                    </optgroup>
                    @endif
                </select>
                @error('sales_user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div></div>

    {{-- ================= CLIENT ================= --}}
    <div class="card mb-3"><div class="card-body">
        <div class="bkf-sec">Client</div>
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" for="client_name">Client name <span class="req">*</span></label>
                <input id="client_name" name="client_name" class="form-control @error('client_name') is-invalid @enderror" value="{{ $v('client_name') }}" required autocomplete="off">
                @error('client_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="client_contact">Client phone</label>
                <input id="client_contact" name="client_contact" type="tel" inputmode="tel" class="form-control" value="{{ $v('client_contact') }}">
            </div>
        </div>
    </div></div>

    {{-- ================= PROPERTY ================= --}}
    <div class="card mb-3"><div class="card-body">
        <div class="bkf-sec">Property</div>
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label" for="developer_id">Developer <span class="req">*</span></label>
                <select id="developer_id" name="developer_id" class="form-select @error('developer_id') is-invalid @enderror" required>
                    <option value="">Select developer</option>
                    @if ($isNew)
                        <option value="new" @selected($devPicked === 'new' || (old('new_developer_name') && ! $devPicked))>+ New developer (not in the list)</option>
                    @endif
                    @foreach ($developer_name as $developer)
                        <option value="{{ $developer->id }}" @selected($devPicked === (string) $developer->id)>{{ $developer->name }}</option>
                    @endforeach
                </select>
                @error('developer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if ($isNew)
                <div class="bkf-new d-none" id="newDeveloperBox">
                    <div class="title"><i class="bx bx-plus-circle"></i> New developer</div>
                    <label class="form-label" for="new_developer_name">Developer name <span class="req">*</span></label>
                    <input id="new_developer_name" name="new_developer_name" class="form-control @error('new_developer_name') is-invalid @enderror" value="{{ old('new_developer_name') }}" maxlength="255" autocomplete="off">
                    @error('new_developer_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="bkf-hint">Saved to Developers when you submit. Add AOP ladders and billing entities later under Developers.</div>
                </div>
                @endif
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="project_id">Project <span class="req">*</span></label>
                <select id="project_id" name="project_id" class="form-select @error('project_id') is-invalid @enderror" required>
                    <option value="">Select project</option>
                    @if ($isNew)
                        <option value="new" @selected($projPicked === 'new' || (old('new_project_name') && ! $projPicked))>+ New project (not in the list)</option>
                    @endif
                    @foreach ($project_name as $project)
                        <option value="{{ $project->id }}" data-developer="{{ $project->developer_id }}" data-base="{{ (float) $project->base_brokerage_percent }}"
                            @selected($projPicked === (string) $project->id)>{{ $project->name }}</option>
                    @endforeach
                </select>
                @error('project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="bkf-hint" id="projectBaseHint"></div>
                @if ($isNew)
                <div class="bkf-new d-none" id="newProjectBox">
                    <div class="title"><i class="bx bx-plus-circle"></i> New project <span class="fw-normal" id="newProjectDevName"></span></div>
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label" for="new_project_name">Project name <span class="req">*</span></label>
                            <input id="new_project_name" name="new_project_name" class="form-control @error('new_project_name') is-invalid @enderror" value="{{ old('new_project_name') }}" maxlength="255" autocomplete="off">
                            @error('new_project_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="new_project_base_percent">Base brokerage % <span class="req">*</span></label>
                            <input id="new_project_base_percent" name="new_project_base_percent" type="number" step="0.01" min="0" max="100" inputmode="decimal"
                                class="form-control @error('new_project_base_percent') is-invalid @enderror" value="{{ old('new_project_base_percent') }}" placeholder="e.g. 2">
                            @error('new_project_base_percent')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="new_project_rera">RERA number</label>
                            <input id="new_project_rera" name="new_project_rera" class="form-control" value="{{ old('new_project_rera') }}" maxlength="255">
                        </div>
                    </div>
                    <div class="bkf-hint">Saved to Projects under the developer above. Add site ladders later under Projects.</div>
                </div>
                @endif
            </div>
            <div class="col-4">
                <label class="form-label" for="tower">Tower</label>
                <input id="tower" name="tower" class="form-control" value="{{ $v('tower') }}">
            </div>
            <div class="col-4">
                <label class="form-label" for="wing">Wing</label>
                <input id="wing" name="wing" class="form-control" value="{{ $v('wing') }}">
            </div>
            <div class="col-4">
                <label class="form-label" for="flat_no">Flat no.</label>
                <input id="flat_no" name="flat_no" class="form-control" value="{{ $v('flat_no') }}">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="configuration">Configuration</label>
                <input id="configuration" name="configuration" class="form-control" value="{{ $v('configuration') }}" placeholder="e.g. 2 BHK">
            </div>
        </div>
    </div></div>

    {{-- ================= MONEY ================= --}}
    <div class="card mb-3"><div class="card-body">
        <div class="bkf-sec">Amounts</div>
        <div class="row g-3">
            <div class="col-6">
                <label class="form-label" for="agreement_value">Agreement value <span class="req">*</span></label>
                <input id="agreement_value" name="agreement_value" type="number" step="0.01" min="0" inputmode="decimal"
                    class="form-control @error('agreement_value') is-invalid @enderror" value="{{ $v('agreement_value') }}" required>
                @error('agreement_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="bkf-hint" id="agreementWords"></div>
            </div>
            <div class="col-6">
                <label class="form-label" for="booking_amount">Booking amount</label>
                <input id="booking_amount" name="booking_amount" type="number" step="0.01" min="0" inputmode="decimal" class="form-control @error('booking_amount') is-invalid @enderror" value="{{ $v('booking_amount') }}">
                @error('booking_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6">
                <label class="form-label" for="additional_kicker">Additional kicker</label>
                <input id="additional_kicker" name="additional_kicker" type="number" step="0.01" min="0" inputmode="decimal" class="form-control @error('additional_kicker') is-invalid @enderror" value="{{ $v('additional_kicker') }}">
                @error('additional_kicker')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6">
                <label class="form-label" for="passback">Passback</label>
                <input id="passback" name="passback" type="number" step="0.01" min="0" inputmode="decimal" class="form-control @error('passback') is-invalid @enderror" value="{{ $v('passback') }}">
                @error('passback')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label" for="registration_date">Registration date</label>
                <input id="registration_date" class="form-control @error('registration_date') is-invalid @enderror" name="registration_date" type="date" value="{{ $dateVal('registration_date') }}">
                @error('registration_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div></div>

    {{-- ================= REMARKS ================= --}}
    <div class="card mb-3"><div class="card-body">
        <label class="form-label" for="remark">Remarks</label>
        <textarea id="remark" name="remark" class="form-control" rows="3">{{ $v('remark') }}</textarea>
    </div></div>
</div>

@push('booking_form_js')
<script>
(function () {
    var $dev = $('#developer_id'), $proj = $('#project_id');
    var allProjects = $proj.find('option').filter(function () { return this.value !== '' && this.value !== 'new'; }).clone();
    var keepProject = @json($isNew ? null : (string) ($booking->project_id ?? ''));

    function money(n) {
        n = Number(n) || 0;
        if (n >= 1e7) return '₹' + (n / 1e7).toFixed(2) + ' Cr';
        if (n >= 1e5) return '₹' + (n / 1e5).toFixed(2) + ' L';
        return n ? '₹' + Math.round(n).toLocaleString('en-IN') : '';
    }

    // Projects of the picked developer only (plus the booking's own project on Edit)
    function fillProjects() {
        var d = $dev.val(), current = $proj.val();
        $proj.find('option').filter(function () { return this.value !== '' && this.value !== 'new'; }).remove();
        if (d !== 'new') {
            allProjects.each(function () {
                var pd = String($(this).data('developer') || '');
                if (!d || pd === d || this.value === keepProject) $proj.append($(this).clone());
            });
        }
        if (d === 'new') {
            $proj.val('new');
        } else if ($proj.find('option[value="' + current + '"]').length) {
            $proj.val(current);
        } else {
            $proj.val('');
        }
        showBoxes();
    }

    function showBoxes() {
        var devNew = $dev.val() === 'new', projNew = $proj.val() === 'new';
        $('#newDeveloperBox').toggleClass('d-none', !devNew);
        $('#new_developer_name').prop('required', devNew);
        $('#newProjectBox').toggleClass('d-none', !projNew);
        $('#new_project_name, #new_project_base_percent').prop('required', projNew);
        var devName = devNew ? ($('#new_developer_name').val() || 'the new developer') : ($dev.val() ? $dev.find('option:selected').text().trim() : '');
        $('#newProjectDevName').text(devName ? '· under ' + devName : '');
        var $o = $proj.find('option:selected');
        $('#projectBaseHint').text($o.data('base') !== undefined && $proj.val() && !projNew ? 'Base brokerage ' + $o.data('base') + '% (site ladder and AOP are added on approval)' : '');
    }

    $dev.on('change', fillProjects);
    $proj.on('change', function () {
        // Picking a project first fills in its developer
        var pd = String($proj.find('option:selected').data('developer') || '');
        if (pd && !$dev.val()) { $dev.val(pd); fillProjects(); }
        showBoxes();
    });
    $('#new_developer_name').on('input', showBoxes);
    $('#agreement_value').on('input', function () { $('#agreementWords').text(money(this.value)); }).trigger('input');

    fillProjects();
    if (@json($projPicked) && $proj.find('option[value="' + @json($projPicked) + '"]').length) { $proj.val(@json($projPicked)); showBoxes(); }

    // One tap only: stop a double submit making two bookings
    $proj.closest('form').on('submit', function () {
        $(this).find('button[type="submit"]').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Saving…');
    });
})();
</script>
@endpush
