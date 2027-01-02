<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A step HR wants done when someone joins or leaves. */
class ChecklistItem extends Model
{
    protected $table = 'hr_checklist_items';

    protected $fillable = ['kind', 'title', 'owner', 'sort', 'active'];

    protected $casts = ['active' => 'boolean'];

    public const KINDS = ['onboarding' => 'Onboarding', 'exit' => 'Exit'];
}
