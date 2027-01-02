<?php

namespace App\Imports;

use App\Models\BusinessUnit;
use App\Models\Department;
use App\Models\Designation;
use App\Models\EmployeeReportingManagerHistory;
use App\Models\EmployeeSalaryHistory;
use App\Models\Location;
use App\Models\User;
use App\Support\AccountAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\ToCollection;
use Spatie\Permission\Models\Role;

/**
 * KeyHR employee Excel upload.
 *
 * Reads either the import template (employee_code, name, ...) or HR's own master sheet as it is
 * (group headings above the header row, HR column names such as "D.O.J (dd-mm-yy)", several
 * "Current Monthly Gross WEF ..." columns, of which the right-most filled one is used).
 *
 * Rules for people already in RealtySuite:
 *  - an empty cell or a missing column never wipes a saved value;
 *  - fields people edit themselves (KeyMe > My details) are only filled when blank;
 *  - key fields (status, joining/leaving date, exit details, manager, CTC and salary split) change
 *    only for the groups HR keeps ticked; for people who are not Active, CTC and manager never change;
 *  - Admin / Superadmin roles are never given, and roles are never created.
 * Codes that appear more than once: if every row is the same person (same PAN, Aadhaar or name),
 * the row with the latest joining date is used (a rejoinee); otherwise the code is skipped.
 *
 * Run with $dryRun inside a transaction that the caller rolls back to get a preview: every change
 * is collected in getChanges().
 */
class ImportUser implements ToCollection
{
    /** Key fields, in groups HR can apply or keep one by one on the check page. */
    public const KEY_GROUPS = [
        'status' => ['label' => 'Status', 'fields' => ['status']],
        'joining_date' => ['label' => 'Joining date', 'fields' => ['joining_date', 'probation_period_days']],
        'leaving_date' => ['label' => 'Leaving date', 'fields' => ['leaving_date']],
        'exit' => ['label' => 'Exit details', 'fields' => ['exit_status', 'reason_for_leaving', 'fnf_status']],
        'reporting_manager' => ['label' => 'Reporting manager', 'fields' => ['reporting_manager']],
        'ctc' => ['label' => 'CTC and salary split', 'fields' => ['current_ctc', 'annual_ctc', 'monthly_basic', 'monthly_hra',
            'special_allowance', 'conveyance_allowance', 'medical_reimbursement', 'professional_tax', 'pf_employer',
            'pf_employee', 'net_deductions', 'net_salary']],
    ];

    /** Shown but not counted (worked out from other fields). */
    private const QUIET = ['probation_period_days', 'email'];

    private const MONEY = [
        'current_ctc', 'annual_ctc', 'monthly_basic', 'monthly_hra', 'special_allowance', 'conveyance_allowance',
        'medical_reimbursement', 'professional_tax', 'pf_employer', 'pf_employee', 'net_deductions', 'net_salary',
    ];

    private const DATES = ['joining_date', 'confirm_date', 'leaving_date', 'dob', 'marriage_date', 'pf_joining_date'];

    /** Plain text fields copied as they are. */
    private const TEXT = [
        'name', 'title', 'first_name', 'middle_name', 'last_name', 'gender', 'official_contact', 'personal_contact',
        'official_email', 'personal_email', 'location_handled', 'exit_status', 'reason_for_leaving', 'fnf_status',
        'uan_number', 'bank_name', 'ifsc_code', 'bank_account_number', 'bank_account_name', 'bank_branch_name',
        'bank_account_type', 'birthday_month', 'blood_group', 'communication_address', 'permanent_address',
        'languages_known', 'education_qualification', 'marital_status', 'spouse_name', 'parents_contact',
        'pan_no', 'aadhar_no', 'work_off', 'entity',
    ];

    private bool $dryRun;
    /** Key groups to apply, e.g. ['status', 'ctc']. */
    private array $applyKeys;
    /** Manager text from the sheet (lowercase) => user id that HR picked on the check page. */
    private array $managerPicks;
    /** Managers not found: key => [raw, codes[], suggestions[]]. */
    private array $missingManagers = [];
    private ?Collection $people = null;
    /** Active people whose manager (after this upload) is not Active. */
    private array $inactiveManagers = [];

    private int $successCount = 0;
    private array $errors = [];
    private array $changes = [];
    private array $backup = [];
    private array $newLogins = [];
    /** code (lowercase) => user id, for people in this file. */
    private array $userMap = [];
    /** "first last" (lowercase) => code, for people in this file; false when two people share the name. */
    private array $nameMap = [];
    private array $managerMap = [];
    private ?string $defaultHash = null;
    private ?string $ctcFrom = null;
    private array $rolesByKey = [];

    public function __construct(bool $dryRun = false, ?array $applyKeys = null, array $managerPicks = [])
    {
        $this->dryRun = $dryRun;
        $this->applyKeys = $applyKeys ?? array_keys(self::KEY_GROUPS);
        $this->managerPicks = array_change_key_case(array_filter($managerPicks), CASE_LOWER);
    }

    public static function keyGroupOf(string $field): ?string
    {
        foreach (self::KEY_GROUPS as $g => $def) {
            if (in_array($field, $def['fields'], true)) return $g;
        }
        return null;
    }

    private function applies(string $field): bool
    {
        $g = self::keyGroupOf($field);
        return $g === null || in_array($g, $this->applyKeys, true);
    }

    public function collection(Collection $rows): void
    {
        $rows = $rows->values();

        // The header row is the first of the top rows that has an "Employee Code" cell (HR's sheet has group headings above it).
        $headerAt = null;
        foreach ($rows->take(6) as $i => $r) {
            if (collect($r)->contains(fn ($v) => in_array($this->key($v), ['employee_code', 'emp_code', 'employee_id'], true))) {
                $headerAt = $i;
                break;
            }
        }
        if ($headerAt === null) {
            $this->errors[] = 'No "Employee Code" column found in the first rows of the file.';
            return;
        }

        [$columns, $multi] = $this->mapHeaders(collect($rows[$headerAt])->all());

        // Read every row into field => value.
        $records = [];
        foreach ($rows->slice($headerAt + 1) as $i => $r) {
            $r = collect($r)->values()->all();
            $rec = ['_row' => $i + 1];
            foreach ($columns as $col => $field) {
                $rec[$field] = $this->cell($r[$col] ?? null);
            }
            foreach ($multi as $field => $cols) {          // right-most filled column wins
                foreach (array_reverse($cols, true) as $col => $label) {
                    $v = $this->cell($r[$col] ?? null);
                    if ($v !== null && $v !== '' && (float) str_replace(',', '', $v) > 0) {
                        $rec[$field] = $v;
                        $rec['_'.$field.'_label'] = $label;
                        break;
                    }
                }
            }
            $rec['employee_code'] = strtoupper(trim((string) ($rec['employee_code'] ?? '')));
            if ($rec['employee_code'] === '' || ! preg_match('/[0-9]/', $rec['employee_code'])) {
                continue;
            }
            $records[] = $rec;
        }

        $records = $this->resolveRepeats($records);

        $this->defaultHash = Hash::make(AccountAccess::newEmployeePassword()); // hash once: far faster for big files
        $this->rolesByKey = Role::where('guard_name', 'web')->get()->keyBy(fn ($r) => $this->roleKey($r->name))->all();

        // Everyone in the file, so managers listed in the same file match whatever the row order.
        foreach ($records as $rec) {
            if (! empty($rec['name'])) {
                $n = $this->normalizeName($this->cleanName($rec['name']));
                $this->nameMap[$n] = (isset($this->nameMap[$n]) && $this->nameMap[$n] !== $rec['employee_code']) ? false : $rec['employee_code'];
            }
        }

        foreach ($records as $rec) {
            try {
                $this->importRow($rec);
            } catch (\Throwable $e) {
                $this->errors[] = "Row {$rec['_row']} ({$rec['employee_code']}): ".$e->getMessage();
            }
        }

        $this->assignManagers();
    }

    /** Several rows with one code: keep the latest stint when they are clearly one person, else skip the code. */
    private function resolveRepeats(array $records): array
    {
        $byCode = [];
        foreach ($records as $rec) {
            $byCode[$rec['employee_code']][] = $rec;
        }

        $out = [];
        foreach ($byCode as $code => $list) {
            if (count($list) === 1) {
                $out[] = $list[0];
                continue;
            }
            $rowsText = implode(', ', array_column($list, '_row'));
            $same = true;
            for ($i = 1; $i < count($list); $i++) {
                if (! $this->samePerson($list[0], $list[$i])) {
                    $same = false;
                }
            }
            if (! $same) {
                $names = implode(' / ', array_unique(array_map(fn ($r) => $this->cleanName($r['name'] ?? '?'), $list)));
                $this->errors[] = "{$code} is on rows {$rowsText} for different people ({$names}); skipped. Give each person their own code in the sheet.";
                continue;
            }
            usort($list, fn ($a, $b) => strcmp((string) $this->parseDate($a['joining_date'] ?? null), (string) $this->parseDate($b['joining_date'] ?? null)) ?: $a['_row'] <=> $b['_row']);
            $use = end($list);
            $use['_rejoin'] = "{$code} is on rows {$rowsText} (same person): used row {$use['_row']}, joined ".($this->parseDate($use['joining_date'] ?? null) ?: 'date not given').'.';
            $out[] = $use;
        }

        usort($out, fn ($a, $b) => $a['_row'] <=> $b['_row']);
        return $out;
    }

    private function samePerson(array $a, array $b): bool
    {
        foreach (['pan_no', 'aadhar_no'] as $f) {
            $x = preg_replace('/\s+/', '', strtoupper((string) ($a[$f] ?? '')));
            $y = preg_replace('/\s+/', '', strtoupper((string) ($b[$f] ?? '')));
            if ($x !== '' && $y !== '') {
                return $x === $y;
            }
        }
        $x = $this->normalizeName($this->cleanName($a['name'] ?? ''));
        $y = $this->normalizeName($this->cleanName($b['name'] ?? ''));
        return $x !== '' && $x === $y;
    }

    private function importRow(array $rec): void
    {
        $code = $rec['employee_code'];
        $who = "Row {$rec['_row']} ({$code})";
        $has = fn ($f) => array_key_exists($f, $rec) && $rec[$f] !== null && $rec[$f] !== '';

        $data = [];
        foreach (self::TEXT as $f) {
            if ($has($f)) {
                $data[$f] = in_array($f, ['name', 'first_name', 'middle_name', 'last_name'], true) ? $this->cleanName($rec[$f]) : $rec[$f];
                if ($data[$f] === '') unset($data[$f]);
            }
        }
        foreach (['official_email', 'personal_email'] as $f) {
            if (isset($data[$f])) $data[$f] = strtolower($data[$f]);
        }
        if (isset($data['official_email'])) {
            $data['email'] = $data['official_email'];
        }
        foreach (self::DATES as $f) {
            if ($has($f) && ($d = $this->parseDate($rec[$f]))) {
                $data[$f] = $d;
            }
        }
        foreach (self::MONEY as $f) {
            if ($has($f) && is_numeric($n = str_replace(',', '', $rec[$f]))) {
                $data[$f] = round((float) $n, 2);
            }
        }
        if (isset($data['current_ctc']) && ! isset($data['annual_ctc'])) {
            $data['annual_ctc'] = round($data['current_ctc'] * 12, 2);
        }
        if ($has('age') && is_numeric($rec['age'])) {
            $data['age'] = (int) $rec['age'];
        }
        if ($has('status')) {
            $data['status'] = $this->status($rec['status']);
        }
        if ($has('employment_status')) {
            $e = strtolower($rec['employment_status']);
            if (str_contains($e, 'confirm')) $data['employment_status'] = 'confirmed';
            elseif (str_contains($e, 'probation')) $data['employment_status'] = 'probation';
        }
        if ($has('pf_status')) {
            $data['pf_status'] = $this->pfStatus($rec['pf_status']);
        }
        foreach (['offer_letter_sent', 'offer_letter_acknowledged', 'joining_letter_sent', 'joining_letter_acknowledged'] as $f) {
            if ($has($f)) $data[$f] = $this->yesNo($rec[$f]);
        }
        if (! empty($data['joining_date']) && ! empty($data['confirm_date'])) {
            $data['probation_period_days'] = (int) round((strtotime($data['confirm_date']) - strtotime($data['joining_date'])) / 86400);
        }

        // Emergency contact: separate columns, or "Father - Name - 98xxxxxxxx" in one cell.
        if ($has('emergency_contact_relationship') || $has('emergency_contact_number')) {
            foreach (['emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number'] as $f) {
                if ($has($f)) $data[$f] = $rec[$f];
            }
        } elseif ($has('emergency_contact_name')) {
            $e = $this->splitEmergency($rec['emergency_contact_name']);
            $data += array_filter(['emergency_contact_name' => $e['name'], 'emergency_contact_relationship' => $e['relation'], 'emergency_contact_number' => $e['number']]);
        }

        // Masters: an empty cell leaves the field alone.
        foreach (['department' => [Department::class, 'department_id'], 'designation' => [Designation::class, 'designation_id'],
                  'work_location' => [Location::class, 'work_location_id'], 'business_unit' => [BusinessUnit::class, 'business_unit_id']] as $f => [$class, $col]) {
            if ($has($f) && ($m = $this->master($class, $rec[$f]))) {
                $data[$col] = $m->id;
            }
        }

        $user = User::withTrashed()->where('employee_code', $code)->first();
        if ($user && $user->trashed()) {
            $this->errors[] = "{$who}: this code belongs to a deleted employee; skipped.";
            return;
        }

        if (! empty($data['email'])) {
            $clash = User::where(fn ($q) => $q->where('email', $data['email'])->orWhere('official_email', $data['email']))
                ->where('employee_code', '!=', $code)->first();
            if ($clash) {
                $this->errors[] = "{$who}: official email {$data['email']} is already used by {$clash->employee_code} {$clash->name}; email not changed.";
                unset($data['email'], $data['official_email']);
            }
        }

        $isNew = ! $user;
        $notes = [];
        if (! empty($rec['_rejoin'])) $notes[] = $rec['_rejoin'];

        if ($isNew) {
            if (empty($data['name']) && empty($data['first_name'])) {
                $this->errors[] = "{$who}: no name; skipped.";
                return;
            }
            $data['employee_code'] = $code;
            $data['entity'] ??= 'Keystone Real Estate Advisory Pvt. Ltd.';
            $data['employment_status'] ??= 'probation';
            $data['name'] ??= trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
            $user = new User();
            $user->forceFill($data);
            $user->password = $this->defaultHash;
            if (Schema::hasColumn('users', 'must_change_password')) {
                $user->must_change_password = true;
            }
            $user->save();
            $this->newLogins[] = [
                'code' => $code, 'name' => $user->name, 'login' => $code, 'password' => AccountAccess::newEmployeePassword(),
                'phone' => \App\Support\PeopleFormat::intlPhone($user->personal_contact ?: $user->official_contact),
            ];
            if (! empty($data['annual_ctc']) && strcasecmp((string) $user->status, 'Active') === 0) {
                $this->salaryHistory($user, $user->joining_date ?: now()->toDateString(), 'Joining (Excel upload)');
            }
            $this->changes[$code] = ['code' => $code, 'name' => $user->name, 'kind' => 'new', 'status' => $user->status,
                'designation' => optional(Designation::find($user->designation_id))->name, 'joining' => $user->joining_date, 'fields' => [], 'notes' => $notes];
        } else {
            // HR's sheet calls everyone who left "Inactive": that never reopens a closed exit.
            if (($data['status'] ?? null) === 'Inactive' && strcasecmp((string) $user->status, 'Exited') === 0) {
                unset($data['status']);
            }
            $selfEdited = \App\Http\Requests\UserProfileRequest::SELF_FIELDS;
            $held = [];
            foreach ($data as $f => $v) {
                $current = $user->getAttribute($f);
                if (in_array($f, $selfEdited, true) && $current !== null && trim((string) $current) !== '') {
                    unset($data[$f]);              // live wins on what people edit themselves
                } elseif (! $this->applies($f)) {
                    unset($data[$f]);
                }
            }
            // Active after this upload, the sheet's leaving date is blank, but an old one is saved (e.g. a rejoinee's
            // first stint): clear it, or they would count as left for incentives and team costing.
            $endStatus = $data['status'] ?? $user->status;
            if (strcasecmp(trim((string) $endStatus), 'Active') === 0 && array_key_exists('leaving_date', $rec) && ! $has('leaving_date')
                && $user->leaving_date && $this->applies('leaving_date')) {
                $user->leaving_date = null;
                $notes[] = 'Active in the sheet with no leaving date, so the old leaving date is cleared.';
            }
            // People who have left (after this upload): their salary and manager stay as they are.
            $leaver = strcasecmp(trim((string) $endStatus), 'Active') !== 0;
            if ($leaver) {
                $dropped = array_intersect_key($data, array_flip(self::KEY_GROUPS['ctc']['fields']));
                foreach ($dropped as $f => $v) unset($data[$f]);
                if ($dropped && collect($dropped)->contains(fn ($v, $f) => $this->differs($user->getAttribute($f), $v, $f))) {
                    $notes[] = 'Not Active, so CTC and salary split are left as they are.';
                }
            }
            $user->fill(array_intersect_key($data, array_flip($user->getFillable())));
            foreach (array_diff_key($data, array_flip($user->getFillable())) as $f => $v) {
                $user->setAttribute($f, $v);
            }
            $fields = [];
            foreach ($user->getDirty() as $f => $v) {
                $old = $user->getOriginal($f);
                if (! $this->differs($old, $v, $f)) {
                    $user->setAttribute($f, $old);
                    continue;
                }
                $fields[$f] = [$this->show($old, $f), $this->show($v, $f), self::keyGroupOf($f)];
                $this->backup[$code][$f] = $old;
            }
            $ctcChanged = $user->isDirty('annual_ctc');
            if ($user->isDirty()) {
                $user->save();
            }
            if ($ctcChanged && $user->annual_ctc) {
                $from = $this->ctcFrom($rec) ?? now()->toDateString();
                if ($user->joining_date && $from < \Carbon\Carbon::parse($user->joining_date)->toDateString()) {
                    $from = \Carbon\Carbon::parse($user->joining_date)->toDateString();
                }
                $this->salaryHistory($user, $from, 'Excel upload');
                $notes[] = 'Salary history: new CTC from '.\Carbon\Carbon::parse($from)->format('j M Y').'.';
            }
            $counted = array_diff_key($fields, array_flip(self::QUIET));
            $this->changes[$code] = ['code' => $code, 'name' => $user->name, 'kind' => $counted ? 'updated' : 'unchanged',
                'fields' => $fields, 'notes' => $notes, 'leaver' => $leaver];
        }

        // Role: only roles that already exist; Admin / Superadmin are never given by an upload.
        if ($has('role')) {
            $roleName = trim(preg_replace('/\s+/', ' ', $rec['role']));
            // Sheet role names that mean an app role (user, 2027-01-02: Sourcing - Mandate people get FOS).
            $alias = ['sourcingmandate' => 'fos'][$this->roleKey($roleName)] ?? $this->roleKey($roleName);
            $role = $this->rolesByKey[$alias] ?? null;
            if (! $role) {
                $this->errors[] = "{$who}: role \"{$roleName}\" doesn't exist in RealtySuite; role not set. Pick one on their profile.";
            } elseif (in_array($this->roleKey($role->name), ['admin', 'superadmin'], true)) {
                $this->errors[] = "{$who}: the sheet says {$roleName}. Admin access is never given by an upload; set it by hand on their profile if it's right.";
            } elseif (! $user->hasRole($role->name) || (int) $user->role_id !== (int) $role->id) {
                $old = $user->getRoleNames()->implode(', ');
                $user->syncRoles([$role]);
                $user->role_id = $role->id;
                $user->saveQuietly();
                if (! $isNew) {
                    $this->changes[$code]['fields']['role'] = [$old ?: '—', $role->name, null];
                    $this->changes[$code]['kind'] = 'updated';
                    $this->backup[$code]['role'] = $old;
                }
            }
        }

        if ($has('reporting_manager')) {
            $this->managerMap[] = ['user_id' => $user->id, 'code' => $code, 'raw' => trim($rec['reporting_manager']), 'row' => $rec['_row'], 'new' => $isNew,
                'leaver' => strcasecmp((string) $user->status, 'Active') !== 0];
        }
        $this->userMap[strtolower($code)] = $user->id;
        $this->successCount++;
    }

    private function assignManagers(): void
    {
        $names = [];   // cache: manager text => id
        foreach ($this->managerMap as $map) {
            $raw = $map['raw'];
            $k = mb_strtolower(trim(preg_replace('/\s+/', ' ', $raw)));
            if (! array_key_exists($k, $names)) {
                $id = isset($this->managerPicks[$k]) ? (int) $this->managerPicks[$k] : null;   // HR picked on the check page
                $id = $id ?: ($this->userMap[$k] ?? null);                                     // a code in the file
                if (! $id && ($codeInFile = $this->nameMap[$this->normalizeName($this->cleanName($raw))] ?? null)) {
                    $id = $this->userMap[strtolower($codeInFile)] ?? null;                      // a name in the file
                }
                $names[$k] = $id ?: $this->findManager($this->cleanName($raw), 0);
            }
            $managerId = $names[$k];
            if (! $managerId) {
                $this->missingManagers[$k] ??= ['raw' => $raw, 'codes' => [], 'suggest' => $this->suggestManagers($raw)];
                $this->missingManagers[$k]['codes'][] = $map['code'];
                continue;
            }
            if ((int) $managerId === (int) $map['user_id']) {
                $this->errors[] = "Row {$map['row']} ({$map['code']}): reporting manager \"{$raw}\" is this same person; manager not set.";
                continue;
            }
            $user = User::find($map['user_id']);
            if (! $user) continue;
            $mgr = User::find($managerId);
            if (strcasecmp((string) $user->status, 'Active') === 0 && $mgr && strcasecmp((string) $mgr->status, 'Active') !== 0) {
                $this->inactiveManagers[] = ['code' => $map['code'], 'name' => $user->name, 'manager' => trim($mgr->employee_code.' · '.$mgr->name), 'manager_status' => $mgr->status];
            }
            if ((int) $user->reporting_manager_id === (int) $managerId) {
                continue;
            }
            $oldName = $user->reporting_manager_id ? optional(User::find($user->reporting_manager_id))->name : null;
            $newName = optional(User::find($managerId))->name;
            if (! $map['new'] && ($map['leaver'] || ! in_array('reporting_manager', $this->applyKeys, true))) {
                if ($map['leaver']) {
                    $this->changes[$map['code']]['notes'][] = "Not Active, so the manager is not changed (now: ".($oldName ?: 'none').", sheet: {$newName}).";
                }
                continue;
            }
            $user->reporting_manager_id = $managerId;
            $user->saveQuietly();
            EmployeeReportingManagerHistory::record(
                $user, (int) $managerId,
                $map['new'] || ! $user->reportingManagerHistories()->exists() ? ($user->joining_date ?: now()) : now(),
                'Excel import'
            );
            if (! $map['new']) {
                $this->changes[$map['code']]['fields']['reporting_manager'] = [$oldName ?: '—', $newName, 'reporting_manager'];
                $this->changes[$map['code']]['kind'] = 'updated';
                $this->backup[$map['code']]['reporting_manager_id'] = $user->getOriginal('reporting_manager_id');
            } else {
                $this->changes[$map['code']]['manager'] = $newName;
            }
        }

        foreach ($this->missingManagers as $m) {
            $n = count($m['codes']);
            $this->errors[] = "Reporting manager \"{$m['raw']}\" not found for {$n} ".($n === 1 ? 'person' : 'people').' ('.implode(', ', array_slice($m['codes'], 0, 8)).($n > 8 ? '…' : '').'). Pick the right person below, or set it later on KeyHR > Manager history.';
        }
    }

    /** Up to 4 people whose name is close to the sheet's text ("Shaibaaz Qureshi" -> "Shaibaz Qureshi", "Abrar" -> "Habib Miya / Abrar Quazi"). */
    private function suggestManagers(string $raw): array
    {
        $this->people ??= User::query()->get(['id', 'employee_code', 'name', 'status'])
            ->map(fn ($u) => ['id' => $u->id, 'code' => $u->employee_code, 'name' => (string) $u->name, 'status' => $u->status,
                'tokens' => preg_split('/[^a-z]+/', strtolower((string) $u->name), -1, PREG_SPLIT_NO_EMPTY)]);

        $parts = array_filter(array_map(fn ($p) => $this->cleanName(preg_replace('/^(sales|team)\s*-\s*/i', '', $p)), preg_split('#/|,|&#', $raw)));
        $scores = [];
        foreach ($parts as $part) {
            $want = preg_split('/[^a-z]+/', strtolower($part), -1, PREG_SPLIT_NO_EMPTY);
            if (! $want) continue;
            foreach ($this->people as $p) {
                if (! $p['tokens']) continue;
                $hit = 0;
                foreach ($want as $w) {
                    $best = 0;
                    foreach ($p['tokens'] as $t) {
                        if ($t === $w) { $best = 1; break; }
                        $len = max(strlen($t), strlen($w));
                        if ($len >= 4) $best = max($best, 1 - levenshtein($t, $w) / $len);
                    }
                    $hit += $best;
                }
                $score = $hit / count($want);
                if ($score >= 0.75) {
                    $score += strcasecmp((string) $p['status'], 'Active') === 0 ? 0.05 : 0;
                    $scores[$p['id']] = max($scores[$p['id']] ?? 0, $score);
                }
            }
        }
        arsort($scores);
        return collect(array_slice($scores, 0, 4, true))->map(function ($score, $id) {
            $p = $this->people->firstWhere('id', $id);
            return ['id' => $id, 'label' => trim(($p['code'] ? $p['code'].' · ' : '').$p['name'].(strcasecmp((string) $p['status'], 'Active') === 0 ? '' : ' ('.$p['status'].')'))];
        })->values()->all();
    }

    private function salaryHistory(User $user, $from, string $reason): void
    {
        EmployeeSalaryHistory::create([
            'user_id' => $user->id, 'annual_ctc' => $user->annual_ctc, 'monthly_basic' => $user->monthly_basic,
            'monthly_hra' => $user->monthly_hra, 'special_allowance' => $user->special_allowance,
            'conveyance_allowance' => $user->conveyance_allowance, 'medical_reimbursement' => $user->medical_reimbursement,
            'professional_tax' => $user->professional_tax, 'pf_employer' => $user->pf_employer, 'pf_employee' => $user->pf_employee,
            'net_deductions' => $user->net_deductions, 'net_salary' => $user->net_salary,
            'change_reason' => $reason, 'effective_from' => \Carbon\Carbon::parse($from)->toDateString(), 'changed_by' => auth()->id(),
        ]);
    }

    /** "Annual CTC WEF Oct 2026" => 2026-10-01. */
    private function ctcFrom(array $rec): ?string
    {
        $label = $rec['_annual_ctc_label'] ?? $rec['_current_ctc_label'] ?? '';
        if (preg_match('/(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*[^0-9]*(\d{2,4})/i', $label, $m)) {
            $y = strlen($m[2]) === 2 ? '20'.$m[2] : $m[2];
            return date('Y-m-d', strtotime("1 {$m[1]} {$y}"));
        }
        return null;
    }

    // ---------------------------------------------------------------- headers

    /** Column index => field, plus fields read from several columns (right-most filled wins). */
    private function mapHeaders(array $headers): array
    {
        $columns = [];
        $multi = [];
        $taken = [];
        foreach ($headers as $col => $label) {
            $h = $this->key($label);
            if ($h === '') continue;

            if (str_starts_with($h, 'current_monthly_gross') || $h === 'current_ctc') {
                $multi['current_ctc'][$col] = (string) $label;
                continue;
            }
            if (str_starts_with($h, 'annual_ctc')) {
                $multi['annual_ctc'][$col] = (string) $label;
                continue;
            }

            $field = $this->fieldFor($h);
            if ($field === 'status' && isset($taken['status'])) {
                $field = isset($taken['employment_status']) ? null : 'employment_status';   // HR sheet: 2nd "Status" = Probation/Confirmed
            }
            if ($field === 'department' && $h === 'fos' && in_array('department', array_map([$this, 'key'], $headers), true)) {
                $field = null;
            }
            if ($field && ! isset($taken[$field])) {
                $columns[$col] = $field;
                $taken[$field] = true;
            }
        }
        return [$columns, $multi];
    }

    private function fieldFor(string $h): ?string
    {
        static $exact = [
            'employee_code' => 'employee_code', 'emp_code' => 'employee_code', 'employee_id' => 'employee_code',
            'name' => 'name', 'employee_name' => 'name', 'full_name' => 'name',
            'status' => 'status', 'employee_status' => 'status', 'employment_status' => 'employment_status',
            'role' => 'role', 'title' => 'title', 'gender' => 'gender',
            'first_name' => 'first_name', 'middle_name' => 'middle_name', 'last_name' => 'last_name',
            'reporting_manager' => 'reporting_manager', 'designation' => 'designation',
            'department' => 'department', 'fos' => 'department', 'business_unit' => 'business_unit', 'entity' => 'entity',
            'location_handled' => 'location_handled', 'work_location' => 'work_location',
            'joining_date' => 'joining_date', 'date_of_joining' => 'joining_date', 'doj' => 'joining_date',
            'confirm_date' => 'confirm_date', 'date_of_confirmation' => 'confirm_date', 'confirmation_date' => 'confirm_date',
            'leaving_date' => 'leaving_date', 'lwd' => 'leaving_date', 'last_working_day' => 'leaving_date', 'date_of_leaving' => 'leaving_date',
            'exit_status' => 'exit_status', 'status_of_exit' => 'exit_status',
            'reason_for_leaving' => 'reason_for_leaving', 'reasons_for_leaving' => 'reason_for_leaving',
            'fnf_status' => 'fnf_status', 'fnf_paid_status' => 'fnf_status',
            'pf_status' => 'pf_status', 'pf_joining_date' => 'pf_joining_date',
            'uan_number' => 'uan_number', 'uan_no' => 'uan_number', 'uan' => 'uan_number',
            'work_off' => 'work_off', 'week_off' => 'work_off', 'weekly_off' => 'work_off',
            'dob' => 'dob', 'date_of_birth' => 'dob', 'age' => 'age', 'birthday_month' => 'birthday_month',
            'communication_address' => 'communication_address', 'permanent_address' => 'permanent_address', 'permament_address' => 'permanent_address',
            'blood_group' => 'blood_group', 'languages_known' => 'languages_known', 'education_qualification' => 'education_qualification',
            'marital_status' => 'marital_status', 'marriage_date' => 'marriage_date', 'spouse_name' => 'spouse_name',
            'parents_contact' => 'parents_contact',
            'emergency_contact_name' => 'emergency_contact_name', 'emergency_contact_relationship' => 'emergency_contact_relationship',
            'emergency_contact_number' => 'emergency_contact_number',
            'pan_no' => 'pan_no', 'aadhar_no' => 'aadhar_no',
            'official_contact' => 'official_contact', 'personal_contact' => 'personal_contact',
            'official_email' => 'official_email', 'personal_email' => 'personal_email',
            'monthly_basic' => 'monthly_basic', 'monthly_hra' => 'monthly_hra', 'special_allowance' => 'special_allowance',
            'conveyance_allowance' => 'conveyance_allowance', 'medical_reimbursement' => 'medical_reimbursement',
            'professional_tax' => 'professional_tax', 'pf_employer' => 'pf_employer', 'pf_employee' => 'pf_employee',
            'net_deductions' => 'net_deductions', 'net_salary' => 'net_salary',
            'bank_name' => 'bank_name', 'bank' => 'bank_name', 'ifsc_code' => 'ifsc_code', 'ifsc' => 'ifsc_code',
            'bank_account_number' => 'bank_account_number', 'account_number' => 'bank_account_number', 'account_no' => 'bank_account_number',
            'bank_account_no' => 'bank_account_number', 'a_c_no' => 'bank_account_number', 'bank_a_c_no' => 'bank_account_number',
            'bank_account_name' => 'bank_account_name', 'account_holder_name' => 'bank_account_name',
            'bank_branch_name' => 'bank_branch_name', 'branch' => 'bank_branch_name', 'branch_name' => 'bank_branch_name',
            'bank_account_type' => 'bank_account_type', 'account_type' => 'bank_account_type',
            'offer_letter_sent' => 'offer_letter_sent', 'offer_shared' => 'offer_letter_sent',
            'joining_letter_sent' => 'joining_letter_sent', 'appointment_shared' => 'joining_letter_sent',
            'joining_letter_acknowledged' => 'joining_letter_acknowledged', 'acknowledgement_recieved' => 'joining_letter_acknowledged',
            'acknowledgement_received' => 'joining_letter_acknowledged',
        ];
        if (isset($exact[$h])) return $exact[$h];

        static $prefix = [
            'full_name' => 'name', 'd_o_j' => 'joining_date', 'doj_' => 'joining_date', 'd_o_b' => 'dob', 'dob_' => 'dob',
            'official_contact' => 'official_contact', 'personal_contact' => 'personal_contact',
            'official_email' => 'official_email', 'personal_email' => 'personal_email',
            'parents_cont' => 'parents_contact', 'emergency_name' => 'emergency_contact_name', 'emergency_cont' => 'emergency_contact_name',
            'pan_card' => 'pan_no', 'pan_no' => 'pan_no', 'aadhar' => 'aadhar_no', 'aadhaar' => 'aadhar_no', 'adhar' => 'aadhar_no',
            'reason' => 'reason_for_leaving', 'ifsc' => 'ifsc_code', 'uan_' => 'uan_number',
        ];
        foreach ($prefix as $p => $f) {
            if (str_starts_with($h, $p)) return $f;
        }
        return null;
    }

    // ---------------------------------------------------------------- values

    private function key($v): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $v))), '_');
    }

    private function roleKey($v): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $v));
    }

    /** Cell to trimmed text; numbers without ".0" (phones, Aadhaar); NA / - / blank => null. */
    private function cell($v): ?string
    {
        if ($v === null) return null;
        if (is_float($v) && floor($v) == $v && abs($v) < 1e15) $v = sprintf('%.0f', $v);
        $v = trim(preg_replace('/[ \t]+/', ' ', (string) $v));
        if ($v === '' || in_array(strtolower($v), ['na', 'n/a', '-', '--', 'nil', 'null', '#n/a', '#ref!', '#value!'], true)) return null;
        return $v;
    }

    /**
     * The plain name, without HR's notes: "Sagar More - FnF Done", "Faizan Solkar - Absconding", "Ravi -unpaid",
     * "Priya Shaik (Imtiyaz Shaik's Wife)", "Ms. Jetakshi Parakhiya" => "Sagar More", ..., "Jetakshi Parakhiya".
     * A hyphen inside a word (e.g. "Al-Hassan") is kept.
     */
    private function cleanName(?string $name): string
    {
        $name = preg_replace('/\([^)]*\)?/', ' ', (string) $name);
        $name = preg_replace('/(\s+[-–—]|[-–—]\s+|\s*[-–—]{2,}).*$/u', '', $name);
        $name = preg_replace('/\bre-?joine[er]\b.*$/i', '', $name);
        $name = preg_replace('/^\s*(mr|mrs|ms|miss|dr)\.?\s+/i', '', $name);
        return trim(preg_replace('/\s+/', ' ', $name), " -–—.,\t");
    }

    private function status(string $v): string
    {
        $s = strtolower($v);
        if (str_contains($s, 'inactive')) return 'Inactive';
        if (preg_match('/exit|left|resign|abscond|terminat|relieved/', $s)) return 'Exited';
        if (str_contains($s, 'active')) return 'Active';
        return ucfirst($v);
    }

    private function differs($old, $new, string $field): bool
    {
        if (in_array($field, self::DATES, true)) {
            return ($old ? substr((string) (is_object($old) ? $old->format('Y-m-d') : $old), 0, 10) : null) !== ($new ?: null);
        }
        if (in_array($field, self::MONEY, true) || in_array($field, ['age', 'probation_period_days', 'pf_status'], true)) {
            return round((float) $old, 2) !== round((float) $new, 2);    // blank and 0 are the same
        }
        if (in_array($field, ['official_contact', 'personal_contact', 'emergency_contact_number', 'aadhar_no', 'bank_account_number'], true)) {
            $d = fn ($v) => substr(preg_replace('/\D+/', '', (string) $v), -12);
            return $d($old) !== $d($new);
        }
        $t = fn ($v) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $v)));
        return $t($old) !== $t($new);
    }

    private function show($v, string $field): string
    {
        if ($v === null || $v === '') return '—';
        if (str_ends_with($field, '_id')) {
            $class = ['department_id' => Department::class, 'designation_id' => Designation::class,
                      'work_location_id' => Location::class, 'business_unit_id' => BusinessUnit::class][$field] ?? null;
            return $class ? (optional($class::find($v))->name ?? (string) $v) : (string) $v;
        }
        if (in_array($field, self::DATES, true)) {
            return date('j M Y', strtotime(is_object($v) ? $v->format('Y-m-d') : (string) $v));
        }
        if (in_array($field, self::MONEY, true)) {
            return number_format((float) $v, 0);
        }
        return (string) $v;
    }

    private function parseDate($value)
    {
        if ($value === null || $value === '' || strtolower((string) $value) === 'na') return null;
        try {
            if (is_numeric($value)) {
                if ($value < 2000 || $value > 80000) return null;   // not an Excel date
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');
            }
            $value = trim((string) $value);
            if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{2,4})$#', $value, $m)) {   // Indian day-month-year
                $y = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
                return checkdate((int) $m[2], (int) $m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null;
            }
            $t = strtotime($value);
            if (! $t) return null;
            $y = (int) date('Y', $t);
            return ($y < 1940 || $y > 2100) ? null : date('Y-m-d', $t);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function yesNo($value)
    {
        $value = strtolower(trim(preg_replace('/\s+/', ' ', (string) $value)));
        return in_array($value, ['yes', '1', 'shared', 'done', 'received', 'recieved', 'signed'], true) ? 1 : 0;
    }

    private function splitEmergency($text)
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s+-\s+|\s*-\s*(?=\+?\d{6,})/', (string) $text)), 'strlen'));
        if (count($parts) >= 3) return ['relation' => $parts[0], 'name' => $parts[1], 'number' => $parts[2]];
        if (count($parts) === 2) return ['relation' => null, 'name' => $parts[0], 'number' => $parts[1]];
        return ['relation' => null, 'name' => $parts[0] ?? null, 'number' => null];
    }

    private function pfStatus($value)
    {
        $value = strtolower(trim((string) $value));
        return in_array($value, ['pf company', 'yes', 'done', 'pf done', 'active'], true) ? 1 : 0;
    }

    private function normalizeName($name)
    {
        $name = strtolower(trim(preg_replace('/\s+/', ' ', (string) $name)));
        $parts = explode(' ', $name);
        return count($parts) >= 2 ? $parts[0].' '.end($parts) : $name;
    }

    /**
     * A reporting manager already in RealtySuite: by employee code, full name,
     * first + last name, or a first name that only one Active person has.
     */
    private function findManager(string $name, int $userId): ?int
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') return null;
        $lower = mb_strtolower($name);

        $pick = function ($query) use ($userId) {
            $ids = $query->where('id', '!=', $userId)->pluck('id');
            if ($ids->count() === 1) return (int) $ids->first();
            if ($ids->count() > 1) {
                $active = User::whereIn('id', $ids)->where('status', 'Active')->pluck('id');
                if ($active->count() === 1) return (int) $active->first();
            }
            return null;
        };

        if ($id = $pick(User::whereRaw('LOWER(employee_code) = ?', [$lower]))) return $id;
        if ($id = $pick(User::whereRaw('LOWER(TRIM(name)) = ?', [$lower]))) return $id;

        $parts = explode(' ', $lower);
        $first = $parts[0];
        if (count($parts) >= 2) {
            $last = end($parts);
            return $pick(User::whereRaw('LOWER(first_name) = ?', [$first])->whereRaw('LOWER(last_name) = ?', [$last]))
                ?? $pick(User::whereRaw('LOWER(name) LIKE ?', [$first.' %'])->whereRaw('LOWER(name) LIKE ?', ['% '.$last]));
        }

        return $pick(User::where('status', 'Active')->where(function ($q) use ($first) {
            $q->whereRaw('LOWER(first_name) = ?', [$first])->orWhereRaw('LOWER(name) LIKE ?', [$first.' %']);
        }));
    }

    /** A master entry by name (any case), or a new one. */
    private function master(string $class, $value)
    {
        $value = $this->cell($value);
        if ($value === null) return null;
        return $class::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($value)])->first()
            ?? $class::create(['name' => $value, 'created_by' => auth()->id() ?? 1]);
    }

    public function getSuccessCount() { return $this->successCount; }
    public function getErrors() { return $this->errors; }
    public function getNewLogins() { return $this->newLogins; }
    public function getChanges() { return array_values($this->changes); }
    public function getBackup() { return $this->backup; }
    public function getMissingManagers() { return array_values($this->missingManagers); }
    public function getInactiveManagers() { return $this->inactiveManagers; }
}
