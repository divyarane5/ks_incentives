<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person's onboarding or exit step, ticked off when done. */
class ChecklistTask extends Model
{
    protected $table = 'employee_checklist_tasks';

    protected $fillable = ['user_id', 'kind', 'item_id', 'title', 'owner', 'sort', 'done_at', 'done_by', 'note', 'created_by'];

    protected $casts = ['done_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function doneBy()
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
