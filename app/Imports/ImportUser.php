<?php

namespace App\Imports;

use App\Models\User;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Location;
use App\Models\BusinessUnit;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Support\Collection;

class ImportUser implements ToCollection
{
    private $successCount = 0;
    private $errors = [];
    private $userMap = [];
    private $managerMap = [];
    /** New people added by this upload and their one-off starting passwords (shown to HR once). */
    private $newLogins = [];

    public function collection(Collection $rows): void
    {
        $header = $rows->first()->map(fn($item) => strtolower(trim($item)));
        $rows = $rows->slice(1);

        foreach ($rows as $index => $row) {
            try {
                $row = $header->combine($row);
                if (empty($row['employee_code'])) continue;

                // ✅ Masters (an empty cell leaves the field alone instead of creating a blank entry)
                $department = $this->master(Department::class, $row['department'] ?? null);
                $designation = $this->master(Designation::class, $row['designation'] ?? null);
                $location = $this->master(Location::class, $row['work_location'] ?? null);
                $businessUnit = $this->master(BusinessUnit::class, $row['business_unit'] ?? null);

                // ✅ Emergency split
                // Separate relationship / number columns win; otherwise split "Father - Name - 98xxxxxxx".
                if ($header->contains('emergency_contact_relationship') || $header->contains('emergency_contact_number')) {
                    $emergency = [
                        'name' => $this->nullIfNA($row['emergency_contact_name'] ?? null),
                        'relation' => $this->nullIfNA($row['emergency_contact_relationship'] ?? null),
                        'number' => $this->nullIfNA($row['emergency_contact_number'] ?? null),
                    ];
                } else {
                    $emergency = $this->splitEmergency($row['emergency_contact_name'] ?? null);
                }

                // ✅ Dates
                $joiningDate = $this->parseDate($row['joining_date'] ?? null);
                $confirmDate = $this->parseDate($row['confirm_date'] ?? null);

                // ✅ Probation days
                $probationDays = ($joiningDate && $confirmDate)
                    ? (strtotime($confirmDate) - strtotime($joiningDate)) / (60 * 60 * 24)
                    : null;
                $email = $this->nullIfNA($row['official_email'] ?? null);

                if ($email) {
                    $existingUser = User::where('email', $email)->first();

                    if ($existingUser && $existingUser->employee_code != $row['employee_code']) {
                        $this->errors[] = "Duplicate email found: " . $email;
                        continue; // skip row
                    }
                }
                // ✅ Create / Update User
                $data = [
                        'email' => $email, // already cleaned above
                        'official_email' => $email,
                        'employee_code' => $row['employee_code'],

                        'entity' => 'Keystone Real Estate Advisory Pvt. Ltd.',
                        'name' => $this->nullIfNA($row['name'] ?? null),
                        'title' => $this->nullIfNA($row['title'] ?? null),
                        'first_name' => $this->nullIfNA($row['first_name'] ?? null),
                        'middle_name' => $this->nullIfNA($row['middle_name'] ?? null),
                        'last_name' => $this->nullIfNA($row['last_name'] ?? null),
                        'gender' => $this->nullIfNA($row['gender'] ?? null),
                        'status' => $this->nullIfNA($row['status'] ?? null),
                        'official_contact' => $this->nullIfNA($row['official_contact'] ?? null),
                        'personal_contact' => $this->nullIfNA($row['personal_contact'] ?? null),
                        'email' => $this->nullIfNA($row['official_email'] ?? null),
                        'official_email' => $this->nullIfNA($row['official_email'] ?? null),
                        'personal_email' => $this->nullIfNA($row['personal_email'] ?? null),
                        'department_id' => $department->id ?? null,
                        'designation_id' => $designation->id ?? null,
                        'business_unit_id' => $businessUnit->id ?? null,
                        'work_location_id' => $location->id ?? null,
                        'location_handled' => $this->nullIfNA($row['location_handled'] ?? null),
                        'joining_date' => $joiningDate,
                        'confirm_date' => $confirmDate,
                        'leaving_date' => $this->parseDate($row['leaving_date'] ?? null),
                        'probation_period_days' => $probationDays,
                        'employment_status' => strtolower($row['employment_status'] ?? 'probation'),
                        'exit_status' => $this->nullIfNA($row['exit_status'] ?? null),
                        'reason_for_leaving' => $this->nullIfNA($row['reason_for_leaving'] ?? null),
                        'fnf_status' => $this->nullIfNA($row['fnf_status'] ?? null),
                        'current_ctc' => $row['current_ctc'] ?? null,
                        'annual_ctc' => isset($row['current_ctc']) ? ($row['current_ctc'] * 12) : null,
                        'monthly_basic' => $row['monthly_basic'] ?? null,
                        'monthly_hra' => $row['monthly_hra'] ?? null,
                        'special_allowance' => $row['special_allowance'] ?? null,
                        'conveyance_allowance' => $row['conveyance_allowance'] ?? null,
                        'medical_reimbursement' => $row['medical_reimbursement'] ?? null,
                        'professional_tax' => $row['professional_tax'] ?? null,
                        'pf_employer' => $row['pf_employer'] ?? null,
                        'pf_employee' => $row['pf_employee'] ?? null,
                        'net_deductions' => $row['net_deductions'] ?? null,
                        'net_salary' => $row['net_salary'] ?? null,
                        'pf_status' => $this->pfStatus($row['pf_status'] ?? null),
                        'pf_joining_date' => $this->parseDate($row['pf_joining_date'] ?? null),
                        'uan_number' => $this->nullIfNA($row['uan_number'] ?? null),
                        'bank_name' => $this->nullIfNA($row['bank_name'] ?? null),
                        'ifsc_code' => $this->nullIfNA($row['ifsc_code'] ?? null),
                        'bank_account_number' => $this->nullIfNA($row['bank_account_number'] ?? null),
                        'bank_account_name' => $this->nullIfNA($row['bank_account_name'] ?? null),
                        'bank_branch_name' => $this->nullIfNA($row['bank_branch_name'] ?? null),
                        'bank_account_type' => $this->nullIfNA($row['bank_account_type'] ?? null),
                        'dob' => $this->parseDate($row['dob'] ?? null),
                        'age' => $row['age'] ?? null,
                        'birthday_month' => $this->nullIfNA($row['birthday_month'] ?? null),
                        'blood_group' => $this->nullIfNA($row['blood_group'] ?? null),
                        'communication_address' => $this->nullIfNA($row['communication_address'] ?? null),
                        'permanent_address' => $this->nullIfNA($row['permanent_address'] ?? null),
                        'languages_known' => $this->nullIfNA($row['languages_known'] ?? null),
                        'education_qualification' => $this->nullIfNA($row['education_qualification'] ?? null),
                        'marital_status' => $this->nullIfNA($row['marital_status'] ?? null),
                        'marriage_date' => $this->parseDate($row['marriage_date'] ?? null),
                        'spouse_name' => $this->nullIfNA($row['spouse_name'] ?? null),
                        'parents_contact' => $this->nullIfNA($row['parents_contact'] ?? null),
                        'emergency_contact_name' => $emergency['name'],
                        'emergency_contact_relationship' => $emergency['relation'],
                        'emergency_contact_number' => $emergency['number'],
                        // ✅ Letter flags
                        'offer_letter_sent' => $this->yesNo($row['offer_letter_sent'] ?? null),
                        'offer_letter_acknowledged' => 1,
                        'joining_letter_sent' => $this->yesNo($row['joining_letter_sent'] ?? null),
                        'joining_letter_acknowledged' => $this->yesNo($row['joining_letter_acknowledged'] ?? null),
                        'pan_no' => $this->nullIfNA($row['pan_no'] ?? null),
                        'aadhar_no' => $this->nullIfNA($row['aadhar_no'] ?? null),
                        'work_off' => $this->nullIfNA($row['work_off'] ?? null),
                    ];

                $user = User::where('employee_code', $row['employee_code'])->first();
                if ($user) {
                    // People already in RealtySuite: an empty cell or a missing column never wipes what is saved.
                    $fromColumn = [
                        'entity' => 'entity', 'employment_status' => 'employment_status', 'pf_status' => 'pf_status',
                        'annual_ctc' => 'current_ctc', 'probation_period_days' => 'confirm_date',
                        'offer_letter_sent' => 'offer_letter_sent', 'offer_letter_acknowledged' => 'offer_letter_acknowledged',
                        'joining_letter_sent' => 'joining_letter_sent', 'joining_letter_acknowledged' => 'joining_letter_acknowledged',
                    ];
                    foreach ($fromColumn as $field => $column) {
                        if (! $header->contains($column)) unset($data[$field]);
                    }
                    if (! $header->contains('entity')) unset($data['entity']);
                    $data = array_filter($data, fn ($v) => $v !== null && $v !== '');
                    $user->fill($data)->save();
                } else {
                    $data['employee_code'] = $row['employee_code'];
                    $user = User::create($data);
                }

                // New people start on Welcome@123 (must change it at first sign-in); people already here keep theirs.
                if ($user->wasRecentlyCreated || ! $user->password) {
                    $temp = \App\Support\AccountAccess::newEmployeePassword();
                    $user->password = Hash::make($temp);
                    if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'must_change_password')) {
                        $user->must_change_password = true;
                    }
                    $user->save();
                    $this->newLogins[] = [
                        'code' => $user->employee_code, 'name' => $user->name ?: trim($user->first_name.' '.$user->last_name),
                        'login' => $user->employee_code ?: $user->email, 'password' => $temp,
                        'phone' => \App\Support\PeopleFormat::intlPhone($user->personal_contact ?: $user->official_contact),
                    ];
                }

                // ✅ Role: only roles that already exist; Admin / Superadmin are never given by an upload.
                if (!empty($row['role'])) {
                    $roleName = trim(preg_replace('/\s+/', ' ', $row['role']));
                    $who = "Row ".($index + 1)." ({$row['employee_code']})";
                    $role = $this->findRole($roleName);
                    if (! $role) {
                        $this->errors[] = "{$who}: role \"{$roleName}\" doesn't exist in RealtySuite; role not set. Pick one on their profile.";
                    } elseif (in_array(strtolower($role->name), array_map('strtolower', [config('roles.SUPER_ADMIN'), config('roles.ADMIN'), 'Super Admin']), true)) {
                        $this->errors[] = "{$who}: the sheet says {$roleName}. Admin access is never given by an upload; set it by hand on their profile if it's right.";
                    } elseif (! $user->hasRole($role->name) || (int) $user->role_id !== (int) $role->id) {
                        $user->syncRoles([$role]);
                        $user->role_id = $role->id;
                        $user->save();
                    }
                }

                // ✅ Manager mapping
                if (!empty($row['reporting_manager'])) {
                    $this->managerMap[] = [
                        'user_id' => $user->id,
                        'manager_name' => $this->normalizeName($row['reporting_manager']),
                        'raw_name' => trim($row['reporting_manager']),
                        'row' => ($index + 1).' ('.$user->employee_code.($user->name ? ', '.$user->name : '').')',
                    ];
                }

                // ✅ Store mappings
                $this->userMap[$this->normalizeName($user->name)] = $user->id;
                $this->userMap[strtolower(trim($user->employee_code))] = $user->id;

                $this->successCount++;

            } catch (\Throwable $e) {
                $this->errors[] = "Row " . ($index + 1) . ": " . $e->getMessage();
            }
        }

        // ✅ Assign managers after all users are created
        $this->assignManagers();
    }

    private function assignManagers()
    {
        for ($i = 0; $i < 3; $i++) {
            foreach ($this->managerMap as $key => $map) {

                $managerName = strtolower(trim($map['manager_name']));
                $managerId = $this->userMap[$managerName] ?? $this->findManager($map['raw_name'], $map['user_id']);

                if ($managerId) {
                    $user = User::find($map['user_id']);
                    if ($user && (int) $user->reporting_manager_id !== (int) $managerId) {
                        $user->update(['reporting_manager_id' => $managerId]);
                    }
                    // Keep the manager history in step (does nothing if unchanged).
                    if ($user) {
                        \App\Models\EmployeeReportingManagerHistory::record(
                            $user, (int) $managerId,
                            $user->reportingManagerHistories()->exists() ? now() : ($user->joining_date ?: now()),
                            'Excel import'
                        );
                    }

                    unset($this->managerMap[$key]);
                }
            }
        }

        foreach ($this->managerMap as $map) {
            $this->errors[] = "Row {$map['row']}: reporting manager \"{$map['raw_name']}\" not found, or more than one person has that name. Set the manager on KeyHR > Manager history.";
        }
    }

    /**
     * Find a reporting manager who is already in RealtySuite: by employee code, full name,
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

    /** An existing web role by name, ignoring case, dots and spaces ("Sr. TL" = "Sr TL"). Never creates one. */
    private function findRole(string $name): ?Role
    {
        $key = fn ($v) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $v));
        $want = $key($name);
        if ($want === '') return null;
        return Role::where('guard_name', 'web')->get()->first(fn ($r) => $key($r->name) === $want);
    }

    /** Find a master entry by name (any case) or add it; an empty cell gives null. */
    private function master(string $class, $value)
    {
        $value = $this->nullIfNA($value);
        if ($value === null) return null;
        return $class::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($value)])->first()
            ?? $class::create(['name' => $value, 'created_by' => auth()->id() ?? 1]);
    }

    private function parseDate($value)
    {
        if (!$value || strtolower($value) === 'na') return null;
        try {
            if (is_numeric($value)) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');
            }
            return date('Y-m-d', strtotime($value));
        } catch (\Exception $e) {
            return null;
        }
    }

    private function yesNo($value)
    {
        if (!$value) return 0;

        // remove spaces, line breaks, tabs
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $value)));

        if (in_array($value, ['yes','1','shared','done'])) return 1;

        if (in_array($value, ['no','0','not recieved','not received','na','n/a','not applicable'])) return 0;

        return 0;
    }
    private function splitEmergency($text)
    {
        $parts = array_map('trim', explode('-', (string) $text));
        return [
            'relation' => $parts[0] ?? null,
            'name' => $parts[1] ?? null,
            'number' => $parts[2] ?? null,
        ];
    }

    private function nullIfNA($value)
    {
        if ($value === null) return null;
        $value = trim($value);
        if ($value === '' || strtolower($value) === 'na' || strtolower($value) === 'n/a') return null;
        return $value;
    }

    private function pfStatus($value)
    {
        if (!$value) return 0;
        $map = ['pf pending'=>0,'pf company'=>1,'yes'=>1,'done'=>1];
        $value = strtolower(trim($value));
        return $map[$value] ?? 0;
    }

    public function getSuccessCount() { return $this->successCount; }
    public function getErrors() { return $this->errors; }
    public function getNewLogins() { return $this->newLogins; }

    private function normalizeName($name)
    {
        $name = strtolower(trim(preg_replace('/\s+/', ' ', $name)));

        $parts = explode(' ', $name);

        if (count($parts) >= 2) {
            return $parts[0] . ' ' . end($parts); // first + last
        }

        return $name;
    }
}