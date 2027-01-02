<?php

namespace App\Services;

use App\Models\ChecklistItem;
use App\Models\ChecklistTask;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** Onboarding and exit checklists for KeyPeople. */
class ChecklistService
{
    public static function ready(): bool
    {
        return Schema::hasTable('employee_checklist_tasks') && Schema::hasTable('hr_checklist_items');
    }

    /** Give this person the current steps for onboarding / exit (once; later calls do nothing). */
    public static function start(User $user, string $kind, ?int $byUserId = null): int
    {
        if (! self::ready() || ! isset(ChecklistItem::KINDS[$kind])) {
            return 0;
        }
        if (ChecklistTask::where('user_id', $user->id)->where('kind', $kind)->exists()) {
            return 0;
        }
        $n = 0;
        foreach (ChecklistItem::where('kind', $kind)->where('active', true)->orderBy('sort')->orderBy('id')->get() as $item) {
            ChecklistTask::create([
                'user_id' => $user->id, 'kind' => $kind, 'item_id' => $item->id, 'title' => $item->title,
                'owner' => $item->owner, 'sort' => $item->sort, 'created_by' => $byUserId,
            ]);
            $n++;
        }

        return $n;
    }

    /** ['onboarding' => Collection of tasks, 'exit' => ...] for one person. */
    public static function forUser(User $user): array
    {
        if (! self::ready()) {
            return [];
        }
        $tasks = ChecklistTask::with('doneBy:id,name')->where('user_id', $user->id)->orderBy('sort')->orderBy('id')->get();

        return collect(ChecklistItem::KINDS)->keys()->mapWithKeys(fn ($k) => [$k => $tasks->where('kind', $k)->values()])->all();
    }
}
