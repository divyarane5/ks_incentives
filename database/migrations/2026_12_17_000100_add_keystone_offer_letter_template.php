<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds HR's Keystone offer letter (remuneration bullets, joining documents list, HR Head sign-off) as a
 * letter template. The old short starter "Offer letter" is set aside (renamed, inactive) only if HR never
 * edited it. Letters already issued are untouched; nothing is deleted.
 */
return new class extends Migration
{
    private const NAME = 'Offer letter – Keystone';

    public function up(): void
    {
        if (! Schema::hasTable('letter_templates')) {
            return;
        }
        if (! DB::table('letter_templates')->where('name', self::NAME)->exists()) {
            DB::table('letter_templates')->insert([
                'name' => self::NAME,
                'type' => 'offer',
                'subject' => 'Job Offer',
                'body' => file_get_contents(resource_path('letters/offer-keystone.txt')),
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('letter_templates')->where('name', 'Offer letter')->where('type', 'offer')
            ->where('body', 'like', 'Dear {first_name},%We are pleased to offer you the position of **{designation}** in the {department} team%')
            ->update(['active' => false, 'name' => 'Offer letter (short, old)', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('letter_templates')->where('name', self::NAME)->delete();
        DB::table('letter_templates')->where('name', 'Offer letter (short, old)')
            ->update(['active' => true, 'name' => 'Offer letter']);
    }
};
