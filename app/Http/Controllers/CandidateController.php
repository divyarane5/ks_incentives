<?php

namespace App\Http\Controllers;

use App\Http\Requests\CandidateRequest;
use App\Mail\JoiningFormMail;
use App\Models\Candidate;
use Illuminate\Http\Request;
use DataTables;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Exception;

class CandidateController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:candidate-view', ['only' => ['index']]);
        $this->middleware('permission:candidate-create', ['only' => ['create', 'store']]);
        $this->middleware('permission:candidate-edit', ['only' => ['edit', 'update', 'sendJoiningForm', 'shareJoiningForm']]);
        $this->middleware('permission:candidate-approval', ['only' => ['changeStatus', 'destroy']]);
    }

    /** Candidates in the joining pipeline: send the form, check it, approve, then make them an employee. */
    public function index(Request $request)
    {
        $status = array_key_exists((string) $request->get('status'), config('constants.CANDIDATE_STATUS')) ? $request->get('status') : null;
        $all = Candidate::orderByDesc('created_at')->get();
        $counts = $all->countBy('status');
        $candidates = $status ? $all->where('status', $status)->values() : $all;
        $forms = \App\Models\JoiningForm::whereIn('candidate_id', $candidates->pluck('id'))->pluck('id', 'candidate_id');
        $employees = \Illuminate\Support\Facades\Schema::hasColumn('candidates', 'user_id')
            ? \App\Models\User::whereIn('id', $candidates->pluck('user_id')->filter())->get(['id', 'name', 'employee_code'])->keyBy('id')
            : collect();

        return view('candidate.index', compact('candidates', 'counts', 'status', 'forms', 'employees'));
    }

    /** Send the joining-form link on WhatsApp (email is optional); marks the candidate as sent. */
    public function shareJoiningForm($id)
    {
        $candidate = Candidate::findOrFail($id);
        $link = JoiningFormController::linkFor($candidate);
        if ($candidate->status === 'ready') {
            $candidate->status = 'sent';
            $candidate->save();
        }
        $phone = \App\Support\PeopleFormat::intlPhone($candidate->phone);
        $text = 'Hi '.$candidate->name.', welcome to '.($candidate->entity ?: config('app.name')).'! Please fill your joining form here (the link works for '.JoiningFormController::LINK_DAYS.' days): '.$link;

        return redirect()->away('https://wa.me/'.($phone ?: '').'?text='.rawurlencode($text));
    }

    public function create()
    {
        return view('candidate.create');
    }

    public function store(CandidateRequest $request)
    {
        $candidate = new Candidate();
        $candidate->name = $request->input('name');
        $candidate->email = $request->input('email');
        $candidate->phone = $request->input('phone');
        $candidate->designation = $request->input('designation');
        $candidate->joining_date = $request->input('joining_date');
        $candidate->entity = $request->input('entity');
        $candidate->status = 'ready';
        $candidate->save();
        return redirect()->route('candidate.index')->with('success', 'Candidate added. Next: send them the joining form.');
    }

    public function edit($id)
    {
        $candidate = Candidate::findOrFail($id);
        return view('candidate.edit', compact('id', 'candidate'));
    }

    public function update(CandidateRequest $request, $id)
    {
        $candidate = Candidate::findOrFail($id);
        $candidate->name = $request->input('name');
        $candidate->email = $request->input('email');
        $candidate->phone = $request->input('phone');
        $candidate->designation = $request->input('designation');
        $candidate->joining_date = $request->input('joining_date');
        $candidate->entity = $request->input('entity');
        $candidate->save();
        return redirect()->route('candidate.index')->with('success', 'Candidate Updated Successfully');
    }

    public function destroy($id)
    {
        Candidate::where('id', $id)->delete();
        return redirect()->route('candidate.index')->with('success', 'Candidate Deleted Successfully');
    }

    public function sendJoiningForm($id)
    {
        try {
            $candidate = Candidate::findOrFail($id);
            $candidate->url = JoiningFormController::linkFor($candidate);
            Mail::to($candidate->email)->send(new JoiningFormMail(['candidate' => $candidate]));
            unset($candidate->url);
            if ($candidate->status == "ready") {
                $candidate->status = 'sent';
                $candidate->save();
            }
        } catch (Exception $e) {
            \Log::emergency($e);
            return redirect()->route('candidate.index')->with('error', 'Failed to send email');
        }
        return redirect()->route('candidate.index')->with('success', 'Email Sent Successfully');
    }

    public function changeStatus($id, $status)
    {
        abort_unless(array_key_exists($status, config('constants.CANDIDATE_STATUS')), 404);
        $candidate = Candidate::findOrFail($id);
        $candidate->status = $status;
        $candidate->save();
        return redirect()->back()->with('success', 'Status Changed Successfully');
    }
}
