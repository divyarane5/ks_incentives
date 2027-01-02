<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\ChecklistItem;
use App\Models\ChecklistTask;
use App\Models\User;
use App\Services\ChecklistService;
use App\Services\LeaveService;
use Illuminate\Http\Request;

/** KeyPeople > Checklists: onboarding and exit steps per person, and the list of steps HR uses. */
class ChecklistController extends Controller
{
    public function index(Request $request)
    {
        $this->hrOnly($request);
        $kind = isset(ChecklistItem::KINDS[$request->get('kind')]) ? $request->get('kind') : 'onboarding';
        $show = $request->get('show') === 'done' ? 'done' : 'open';

        $tasks = ChecklistTask::where('kind', $kind)->get(['id', 'user_id', 'done_at']);
        $byUser = $tasks->groupBy('user_id')->map(fn ($t) => ['total' => $t->count(), 'done' => $t->whereNotNull('done_at')->count()]);
        $ids = $byUser->filter(fn ($c) => $show === 'done' ? $c['done'] === $c['total'] : $c['done'] < $c['total'])->keys();
        $people = User::with('designation:id,name')->whereIn('id', $ids)
            ->orderByDesc($kind === 'exit' ? 'leaving_date' : 'joining_date')->get();

        $counts = collect(ChecklistItem::KINDS)->keys()->mapWithKeys(function ($k) {
            $c = ChecklistTask::where('kind', $k)->selectRaw('user_id, COUNT(*) t, SUM(done_at IS NOT NULL) d')->groupBy('user_id')->get();

            return [$k => $c->filter(fn ($r) => (int) $r->d < (int) $r->t)->count()];
        });
        $items = ChecklistItem::where('kind', $kind)->orderBy('sort')->orderBy('id')->get();

        return view('hr.checklists.index', compact('kind', 'show', 'people', 'byUser', 'counts', 'items'));
    }

    /** Give someone the onboarding / exit steps (e.g. people who joined before checklists existed). */
    public function start(Request $request, User $user)
    {
        $me = $this->hrOnly($request);
        $kind = $request->validate(['kind' => 'required|in:'.implode(',', array_keys(ChecklistItem::KINDS))])['kind'];
        $n = ChecklistService::start($user, $kind, $me->id);

        return redirect()->to(route('users.show', $user->id).'#checklists')
            ->with('success', $n ? ChecklistItem::KINDS[$kind].' checklist started for '.e($user->name).'.' : 'That checklist already exists.');
    }

    public function toggle(Request $request, ChecklistTask $task)
    {
        $me = $this->hrOnly($request);
        $data = $request->validate(['note' => 'nullable|string|max:255']);
        $task->done_at = $task->done_at ? null : now();
        $task->done_by = $task->done_at ? $me->id : null;
        if (array_key_exists('note', $data)) {
            $task->note = $data['note'];
        }
        $task->save();

        if ($request->expectsJson()) {
            return response()->json(['done' => (bool) $task->done_at, 'by' => $task->done_at ? $me->name : null, 'at' => $task->done_at?->format('d M')]);
        }

        return back();
    }

    /** Add a one-off step to one person's checklist. */
    public function addTask(Request $request, User $user)
    {
        $me = $this->hrOnly($request);
        $data = $request->validate([
            'kind' => 'required|in:'.implode(',', array_keys(ChecklistItem::KINDS)),
            'title' => 'required|string|max:190',
        ]);
        ChecklistTask::create($data + [
            'user_id' => $user->id, 'sort' => (int) ChecklistTask::where('user_id', $user->id)->where('kind', $data['kind'])->max('sort') + 10,
            'created_by' => $me->id,
        ]);

        return redirect()->to(route('users.show', $user->id).'#checklists')->with('success', 'Step added.');
    }

    public function deleteTask(Request $request, ChecklistTask $task)
    {
        $this->hrOnly($request);
        $user = $task->user_id;
        $task->delete();

        return redirect()->to(route('users.show', $user).'#checklists')->with('success', 'Step removed.');
    }

    /** Edit the standard steps (used for people whose checklist starts after the change). */
    public function saveItem(Request $request, ?ChecklistItem $item = null)
    {
        $this->hrOnly($request);
        $data = $request->validate([
            'kind' => 'required|in:'.implode(',', array_keys(ChecklistItem::KINDS)),
            'title' => 'required|string|max:190',
            'owner' => 'nullable|string|max:40',
            'sort' => 'nullable|integer|between:0,9999',
            'active' => 'nullable|boolean',
        ]);
        $data['active'] = $request->has('active') ? $request->boolean('active') : true;
        $data['sort'] = $data['sort'] ?? ((int) ChecklistItem::where('kind', $data['kind'])->max('sort') + 10);
        $item && $item->exists ? $item->update($data) : ChecklistItem::create($data);

        return redirect()->route('checklists.index', ['kind' => $data['kind']])->with('success', 'Standard steps saved. New checklists will use them.');
    }

    private function hrOnly(Request $request): User
    {
        $me = $request->user();
        abort_unless(LeaveService::isHr($me) || isAdmin(), 403);

        return $me;
    }
}
