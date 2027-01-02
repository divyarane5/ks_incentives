<?php

namespace App\Http\Controllers;

use App\Http\Requests\JoiningFormRequest;
use App\Mail\IndentApprovalEmail;
use App\Models\Candidate;
use App\Models\JoiningForm;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Webklex\PDFMerger\Facades\PDFMergerFacade as PDFMerger;

class JoiningFormController extends Controller
{
    /** Days a joining-form link stays valid after HR sends it. */
    public const LINK_DAYS = 30;

    /** The link HR emails to a candidate: signed, so the number in it can't be changed to open someone else's form. */
    public static function linkFor(Candidate $candidate): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'joining_form.create', now()->addDays(self::LINK_DAYS), ['id' => base64_encode((string) $candidate->id)]
        );
    }

    public function create(Request $request, $id)
    {
        if (! $request->hasValidSignature()) {
            return response()->view('joining_form.link_invalid', [], 403);
        }
        $id = (int) base64_decode($id);
        $candidate = Candidate::find($id);
        abort_unless($candidate, 404);
        if (JoiningForm::where('candidate_id', $id)->exists() || ! in_array($candidate->status, ['ready', 'sent'], true)) {
            return redirect(route('joining_form.already_responded'));
        }
        $token = Crypt::encryptString((string) $id);

        return view('joining_form.create', compact('id', 'token'));
    }

    public function store(JoiningFormRequest $request)
    {
        // The candidate comes from the sealed token in the form, never from a plain number.
        try {
            $candidateId = (int) Crypt::decryptString((string) $request->input('candidate_token'));
        } catch (\Throwable $e) {
            return response()->view('joining_form.link_invalid', [], 403);
        }
        $candidate = Candidate::find($candidateId);
        if (! $candidate) {
            return response()->view('joining_form.link_invalid', [], 403);
        }
        if (JoiningForm::where('candidate_id', $candidateId)->exists()) {
            return redirect(route('joining_form.already_responded'));
        }
        $request->merge(['candidate_id' => $candidateId]);

        $data = $request->only([
            'candidate_id',
            'joining_date',
            'designation',
            'first_name',
            'last_name',
            'middle_name',
            'present_address',
            'permanent_address',
            'mobile',
            'email',
            'dob',
            'marital_status',
            'pan_number',
            'blood_group',
            'aadhar_number',
            'gender',
            'emergency_contact_name',
            'emergency_contact_relation',
            'emergency_contact_number',
            'bank_name',
            'branch_name',
            'account_number',
            'ifsc',
            'educational_details',
            'organizational_details',
            'family_details',
            'professional_details',
            'suffered_from_disease',
            'practitioner_details',
            'convicted_in_law'
        ]);
        $data['educational_details'] = json_encode($data['educational_details']);
        $data['organizational_details'] = json_encode($data['organizational_details']);
        $data['family_details'] = json_encode($data['family_details']);
        $data['professional_details'] = json_encode($data['professional_details']);

        $joiningForm = JoiningForm::create($data);

        //profile photo
        if ($request->hasFile('photo')) {
            $joiningForm->photo = uploadFile($request->file('photo'), config('uploadfilepath.CANDIDATE_PROFILE_PHOTO'));
            $joiningForm->save();
        }

        $candidate->status = 'submitted';
        $candidate->save();

        return redirect(route('joining_form.thank_you'));
    }

    /** Joining forms hold bank, ID and family details: HR only. */
    private function hrOnly(bool $edit = false): void
    {
        $me = auth()->user();
        $ok = $me && ($me->can($edit ? 'candidate-joining-form-edit' : 'candidate-view')
            || \App\Services\LeaveService::isHr($me) || isAdmin());
        abort_unless($ok, 403);
    }

    public function show($id)
    {
        $this->hrOnly();
        $joiningForm = JoiningForm::where('candidate_id', $id)->latest()->firstOrFail();
        return view('joining_form.show', compact('joiningForm'));
    }

    public function thankYou()
    {
        return view('joining_form.thank_you');
    }

    public function alreadyResponded()
    {
        return view('joining_form.already_responded');
    }

    public function edit($candidateId)
    {
        $this->hrOnly(true);
        $joiningForm = JoiningForm::where('candidate_id', $candidateId)->latest()->firstOrFail();
        return view('joining_form.edit', compact('joiningForm'));
    }

    public function update(JoiningFormRequest $request, $id)
    {
        $this->hrOnly(true);
        $data = $request->only([
            'candidate_id',
            'joining_date',
            'designation',
            'first_name',
            'last_name',
            'middle_name',
            'present_address',
            'permanent_address',
            'mobile',
            'email',
            'dob',
            'marital_status',
            'pan_number',
            'blood_group',
            'aadhar_number',
            'gender',
            'emergency_contact_name',
            'emergency_contact_relation',
            'emergency_contact_number',
            'bank_name',
            'branch_name',
            'account_number',
            'ifsc',
            'educational_details',
            'organizational_details',
            'family_details',
            'professional_details',
            'suffered_from_disease',
            'practitioner_details',
            'convicted_in_law'
        ]);
        $data['educational_details'] = json_encode($data['educational_details']);
        $data['organizational_details'] = json_encode($data['organizational_details']);
        $data['family_details'] = json_encode($data['family_details']);
        $data['professional_details'] = json_encode($data['professional_details']);

        JoiningForm::where('id', $id)->update($data);

        $joiningForm = JoiningForm::findOrFail($id);

        //profile photo
        if ($request->hasFile('photo')) {
            if ($joiningForm->photo != "" && is_file(storage_path('app/'.$joiningForm->photo))) {
                unlink(storage_path('app/'.$joiningForm->photo));
            }
            $joiningForm->photo = uploadFile($request->file('photo'), config('uploadfilepath.CANDIDATE_PROFILE_PHOTO'));
            $joiningForm->save();
        }
        return redirect(route('candidate.index'))->with("success", "Candidate Joining Form Updated Successfully");
    }

    public function downloadPdf($id)
    {
        $this->hrOnly();
        $pdf = true;
        $joiningForm = JoiningForm::where('candidate_id', $id)->latest()->firstOrFail();
        $pdf = PDF::loadView('joining_form.show', compact('joiningForm', 'pdf'));
        $pdf->setOptions(['isHTML5ParserEnabled' => true, 'isRemoteEnabled' => true]);
        $fileName = 'joining_form_'.(\Illuminate\Support\Str::slug($joiningForm->first_name.'-'.$joiningForm->last_name) ?: $joiningForm->id).'-'.\Illuminate\Support\Str::random(6).'.pdf';
        if (! is_dir(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0775, true);
        }
        $pdf->save(storage_path("app/temp/".$fileName));
        $pdfMerger = PDFMerger::init();
        $pdfMerger->addPDF(storage_path("app/temp/".$fileName));
        // Standard forms added after the joining form (each once; skipped if the file isn't on the server).
        foreach (['3.PF-Form2-Revised.pdf', '4PFForm.pdf', '5.PolicyManual.pdf', '6.pdf'] as $extra) {
            if (is_file(storage_path('app/'.$extra))) {
                $pdfMerger->addPDF(storage_path('app/'.$extra));
            }
        }
        $pdfMerger->merge();
        $pdfMerger->save(storage_path("app/temp/".$fileName));
        return response()->download(storage_path("app/temp/".$fileName))->deleteFileAfterSend(true);
    }
}
