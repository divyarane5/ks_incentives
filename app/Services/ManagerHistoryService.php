<?php

namespace App\Services;

use App\Models\EmployeeReportingManagerHistory as H;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reporting-manager timeline for one employee, as HR keeps it.
 * Rows never overlap and have no gaps: each row runs from effective_from to the day before the next
 * row starts (both dates inclusive); the last row is open (effective_to null), or ends on the leaving
 * date for people who have left. Saved bookings keep the team they were saved with, so editing this
 * history does not change past bookings or incentives.
 */
class ManagerHistoryService
{
    /** Remark on the rows made automatically when history began (Nov 2026): not yet checked by HR. */
    public const STARTING_REMARK = 'Starting record: manager on file when history began';

    /** Oldest first. */
    public static function timeline(User $user): Collection
    {
        return H::with('manager:id,name,employee_code,status')->where('user_id', $user->id)
            ->orderBy('effective_from')->orderBy('id')->get();
    }

    /**
     * Problems with the history for the "check" list: null when it looks complete.
     * 'none' = no rows, 'gap' = starts after joining, 'unchecked' = only the automatic starting row, 'nomanager' = no manager at all (fine for the top of the tree).
     */
    public static function status(User $user, Collection $rows): ?string
    {
        if ($rows->isEmpty()) {
            return $user->reporting_manager_id ? 'none' : 'nomanager';
        }
        $first = $rows->first();
        if ($user->joining_date && $first->effective_from->gt(Carbon::parse($user->joining_date)->startOfDay())) {
            return 'gap';
        }
        if ($rows->every(fn ($r) => $r->remarks === self::STARTING_REMARK)) {
            return 'unchecked';
        }

        return null;
    }

    /**
     * Replace one person's whole timeline.
     * $moves: list of ['manager_id' => int, 'from' => date, 'note' => ?string], any order.
     * Returns a list of problems; nothing is saved if there are any.
     */
    public static function save(User $user, array $moves, ?int $byUserId = null): array
    {
        $errors = [];
        $clean = [];
        foreach ($moves as $i => $m) {
            $n = $i + 1;
            $managerId = (int) ($m['manager_id'] ?? 0);
            $fromRaw = trim((string) ($m['from'] ?? ''));
            if (! $managerId && $fromRaw === '') {
                continue; // empty line
            }
            if (! $managerId) {
                $errors[] = "Line {$n}: choose the manager.";
                continue;
            }
            if ($managerId === (int) $user->id) {
                $errors[] = "Line {$n}: someone can't report to themselves.";
                continue;
            }
            $from = self::date($fromRaw);
            if (! $from) {
                $errors[] = "Line {$n}: the 'from' date is missing or not a date.";
                continue;
            }
            if ($from->gt(now()->addYear())) {
                $errors[] = "Line {$n}: the 'from' date is too far in the future.";
                continue;
            }
            $clean[] = ['manager_id' => $managerId, 'from' => $from, 'note' => mb_substr(trim((string) ($m['note'] ?? '')), 0, 190) ?: null];
        }

        $managers = User::whereIn('id', array_column($clean, 'manager_id'))->pluck('id')->all();
        foreach ($clean as $c) {
            if (! in_array($c['manager_id'], $managers, false)) {
                $errors[] = 'A chosen manager no longer exists.';
                break;
            }
        }

        usort($clean, fn ($a, $b) => $a['from'] <=> $b['from']);
        $dates = array_map(fn ($c) => $c['from']->toDateString(), $clean);
        if (count($dates) !== count(array_unique($dates))) {
            $errors[] = 'Two lines start on the same date. Each move needs its own date.';
        }
        $joining = $user->joining_date ? Carbon::parse($user->joining_date)->startOfDay() : null;
        if ($joining && $clean && $clean[0]['from']->lt($joining)) {
            $errors[] = 'The first manager can\'t start before the joining date ('.$joining->format('d M Y').').';
        }
        $leaving = $user->leaving_date ? Carbon::parse($user->leaving_date)->startOfDay() : null;
        if ($leaving && $clean && end($clean)['from']->gt($leaving)) {
            $errors[] = 'A move is dated after the leaving date ('.$leaving->format('d M Y').').';
        }
        if ($errors) {
            return array_values(array_unique($errors));
        }

        // Same manager twice in a row: keep the earlier start only.
        $merged = [];
        foreach ($clean as $c) {
            if ($merged && end($merged)['manager_id'] === $c['manager_id']) {
                continue;
            }
            $merged[] = $c;
        }

        DB::transaction(function () use ($user, $merged, $byUserId, $leaving) {
            H::where('user_id', $user->id)->delete();
            $now = now();
            foreach ($merged as $i => $c) {
                $next = $merged[$i + 1] ?? null;
                $to = $next ? $next['from']->copy()->subDay() : (($leaving && strcasecmp((string) $user->status, 'Active') !== 0) ? $leaving : null);
                H::create([
                    'user_id' => $user->id,
                    'reporting_manager_id' => $c['manager_id'],
                    'effective_from' => $c['from']->toDateString(),
                    'effective_to' => $to?->toDateString(),
                    'changed_by' => $byUserId,
                    'remarks' => $c['note'] ?: 'Checked by HR',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            // The manager on the profile is the one on the open (latest) line, as team costing expects.
            $newManager = end($merged)['manager_id'] ?? null;
            if ($merged && (int) $user->reporting_manager_id !== (int) $newManager) {
                User::whereKey($user->id)->update(['reporting_manager_id' => $newManager]);
            }
        });

        return [];
    }

    /**
     * A manager change from the employee edit form: the new manager applies from $from to today.
     * Lines that started on or after $from are replaced, so a back-dated move never overlaps.
     * Returns problems (nothing saved) like save().
     */
    public static function move(User $user, int $managerId, $from, ?string $note, ?int $byUserId = null): array
    {
        $d = self::date($from instanceof \DateTimeInterface ? $from->format('Y-m-d') : $from) ?? now()->startOfDay();
        $moves = self::timeline($user)
            ->filter(fn ($h) => $h->effective_from->lt($d))
            ->map(fn ($h) => ['manager_id' => $h->reporting_manager_id, 'from' => $h->effective_from->toDateString(), 'note' => $h->remarks])
            ->values()->all();
        $moves[] = ['manager_id' => $managerId, 'from' => $d->toDateString(), 'note' => $note ?: 'Changed on the employee form'];

        return self::save($user, $moves, $byUserId);
    }

    /** Excel serial number, 2026-04-01, 01-04-2026, 01/04/2026 or 1 Apr 2026. */
    public static function date($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value))->startOfDay();
            }
            $v = trim((string) $value);
            if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $v, $m)) {
                return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay() : null;
            }

            return Carbon::parse($v)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
