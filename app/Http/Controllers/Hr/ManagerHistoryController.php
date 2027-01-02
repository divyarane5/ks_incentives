<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\EmployeeReportingManagerHistory as H;
use App\Models\User;
use App\Services\ManagerHistoryService as MH;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * KeyHR > Manager history: who each person reported to from joining to today.
 * One person's timeline (edit), a check list of people whose history is missing, and Excel fill-in.
 */
class ManagerHistoryController extends Controller
{
    /** Manager columns in the Excel sheet. */
    public const PAIRS = 6;

    private const LABELS = [
        'none' => 'No history', 'gap' => 'Starts after joining', 'unchecked' => 'Not checked yet', 'nomanager' => 'No manager',
    ];

    public function index(Request $request)
    {
        $this->hrOnly($request);
        $people = $this->people($request->get('who') === 'all');
        $rows = H::with('manager:id,name')->whereIn('user_id', $people->pluck('id'))->orderBy('effective_from')->orderBy('id')->get()->groupBy('user_id');
        $list = $people->map(fn ($u) => [
            'user' => $u,
            'rows' => $rows[$u->id] ?? collect(),
            'status' => MH::status($u, $rows[$u->id] ?? collect()),
        ]);
        $counts = $list->countBy(fn ($r) => $r['status'] ?? 'ok');
        $filter = array_key_exists((string) $request->get('status'), self::LABELS + ['ok' => 1]) ? $request->get('status') : null;
        if ($filter) {
            $list = $list->filter(fn ($r) => ($r['status'] ?? 'ok') === $filter)->values();
        }

        return view('hr.manager-history.index', [
            'list' => $list, 'counts' => $counts, 'filter' => $filter, 'labels' => self::LABELS,
            'who' => $request->get('who') === 'all' ? 'all' : 'active',
        ]);
    }

    public function edit(Request $request, User $user)
    {
        $this->hrOnly($request);
        $rows = MH::timeline($user);
        $managers = User::where(fn ($q) => $q->where('status', 'Active')->orWhereIn('id', $rows->pluck('reporting_manager_id')))
            ->where('id', '!=', $user->id)->orderBy('name')->get(['id', 'name', 'employee_code', 'status']);

        return view('hr.manager-history.edit', compact('user', 'rows', 'managers'));
    }

    public function update(Request $request, User $user)
    {
        $me = $this->hrOnly($request);
        $moves = array_values((array) $request->input('moves', []));
        $errors = MH::save($user, $moves, $me->id);
        if ($errors) {
            return back()->withInput()->withErrors(['moves' => $errors]);
        }

        return redirect()->to(route('users.show', $user->id).'#history')
            ->with('success', 'Reporting-manager history saved for '.e($user->name).'. Bookings already saved keep their team.');
    }

    /** Excel with one row per person, filled with their history so far. HR completes it and uploads it. */
    public function export(Request $request)
    {
        $this->hrOnly($request);
        $people = $this->people($request->get('who') === 'all');
        $rows = H::with('manager:id,employee_code')->whereIn('user_id', $people->pluck('id'))->orderBy('effective_from')->orderBy('id')->get()->groupBy('user_id');

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Manager history');
        $head = ['Employee code', 'Name', 'Status', 'Joining date', 'Leaving date'];
        for ($i = 1; $i <= self::PAIRS; $i++) {
            $head[] = "Manager {$i} code";
            $head[] = "From {$i} (dd-mm-yyyy)";
        }
        $sheet->fromArray($head, null, 'A1');
        $r = 2;
        foreach ($people as $u) {
            $line = [$u->employee_code, $u->name, $u->status, optional($u->joining_date ? \Carbon\Carbon::parse($u->joining_date) : null)?->format('d-m-Y'), optional($u->leaving_date ? \Carbon\Carbon::parse($u->leaving_date) : null)?->format('d-m-Y')];
            $hist = $rows[$u->id] ?? collect();
            if ($hist->isEmpty() && $u->reporting_manager_id) {
                $m = User::find($u->reporting_manager_id, ['employee_code']);
                $line[] = $m?->employee_code;
                $line[] = optional($u->joining_date ? \Carbon\Carbon::parse($u->joining_date) : null)?->format('d-m-Y');
            }
            foreach ($hist as $h) {
                $line[] = $h->manager?->employee_code;
                $line[] = $h->effective_from->format('d-m-Y');
            }
            $sheet->fromArray(array_map(fn ($v) => $v === null ? '' : (string) $v, $line), null, 'A'.$r);
            $r++;
        }
        $last = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('C2');
        foreach (range(1, 5 + 2 * self::PAIRS) as $c) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        $sheet->getStyle("A2:{$last}".max(2, $r))->getNumberFormat()->setFormatCode('@'); // keep codes and dates as typed

        $help = $book->createSheet();
        $help->setTitle('How to fill');
        $help->fromArray([
            ['How to fill this sheet'],
            ['One row per employee. Columns A–E are for reference; only the Manager / From columns are read.'],
            ['Manager 1 = who they reported to when they joined, From 1 = their joining date.'],
            ['Each later move: the new manager\'s employee code and the date the move started.'],
            ['The old manager keeps them until the day before the new From date.'],
            ['Leave a row unchanged to keep what is saved. Rows with no manager codes are skipped.'],
            ['Uploading replaces that person\'s whole history with what is in the row. Saved bookings and incentives are not changed.'],
        ], null, 'A1');
        $help->getColumnDimension('A')->setWidth(110);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'),
            'manager-history-'.now()->format('Y-m-d').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function import(Request $request)
    {
        $me = $this->hrOnly($request);
        $request->validate(['file' => 'required|file|mimes:xlsx,xls|max:10240']);

        $sheet = IOFactory::load($request->file('file')->getRealPath())->getSheet(0);
        $data = $sheet->toArray(null, false, false, false);
        array_shift($data); // header

        $codes = User::whereNotNull('employee_code')->get(['id', 'employee_code'])
            ->mapWithKeys(fn ($u) => [strtoupper(trim($u->employee_code)) => $u->id]);
        $done = 0;
        $same = 0;
        $problems = [];
        foreach ($data as $i => $row) {
            $line = $i + 2;
            $code = strtoupper(trim((string) ($row[0] ?? '')));
            if ($code === '') {
                continue;
            }
            $user = isset($codes[$code]) ? User::find($codes[$code]) : null;
            if (! $user) {
                $problems[] = "Row {$line}: no employee with code {$code}.";
                continue;
            }
            $moves = [];
            $bad = false;
            for ($p = 0; $p < self::PAIRS; $p++) {
                $mCode = strtoupper(trim((string) ($row[5 + 2 * $p] ?? '')));
                $from = $row[6 + 2 * $p] ?? null;
                if ($mCode === '' && ($from === null || $from === '')) {
                    continue;
                }
                if ($mCode === '' || ! isset($codes[$mCode])) {
                    $problems[] = "Row {$line} ({$code}): manager ".($p + 1).($mCode === '' ? ' code is empty.' : " code {$mCode} is not an employee.");
                    $bad = true;
                    break;
                }
                $moves[] = ['manager_id' => $codes[$mCode], 'from' => is_numeric($from) ? $from : (string) $from];
            }
            if ($bad || ! $moves) {
                continue;
            }
            // Unchanged rows (same managers and dates as saved) are left alone, so their notes stay.
            $saved = MH::timeline($user);
            $notes = $saved->mapWithKeys(fn ($h) => [$h->reporting_manager_id.'@'.$h->effective_from->toDateString() => $h->remarks]);
            $now = $saved->map(fn ($h) => $h->reporting_manager_id.'@'.$h->effective_from->toDateString())->implode('|');
            $new = collect($moves)->map(fn ($m) => ['id' => $m['manager_id'], 'd' => MH::date($m['from'])?->toDateString()])
                ->sortBy('d')->map(fn ($m) => $m['id'].'@'.$m['d'])->implode('|');
            if ($now === $new) {
                $same++;
                continue;
            }
            // Lines already saved keep their note; new ones say they came from the upload.
            $errors = MH::save($user, array_map(function ($m) use ($notes) {
                $key = $m['manager_id'].'@'.MH::date($m['from'])?->toDateString();
                $old = $notes[$key] ?? null;

                return $m + ['note' => $old && $old !== MH::STARTING_REMARK ? $old : 'Excel upload'];
            }, $moves), $me->id);
            if ($errors) {
                $problems[] = "Row {$line} ({$code}): ".implode(' ', $errors);
                continue;
            }
            $done++;
        }

        return redirect()->route('manager-history.index')
            ->with('success', "History updated for {$done} ".($done === 1 ? 'person' : 'people').($same ? ", {$same} unchanged" : '').'.')
            ->with('import_problems', $problems);
    }

    private function people(bool $all)
    {
        return User::with('designation:id,name')
            ->when(! $all, fn ($q) => $q->where('status', 'Active'))
            ->orderBy('name')->get(['id', 'name', 'employee_code', 'status', 'joining_date', 'leaving_date', 'reporting_manager_id', 'designation_id']);
    }

    private function hrOnly(Request $request): User
    {
        $me = $request->user();
        abort_unless(\App\Services\LeaveService::isHr($me) || isAdmin(), 403);

        return $me;
    }
}
