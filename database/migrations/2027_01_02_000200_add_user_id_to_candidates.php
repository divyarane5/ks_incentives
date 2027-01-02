<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Links a candidate to the employee made from their joining form. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('candidates') && ! Schema::hasColumn('candidates', 'user_id')) {
            Schema::table('candidates', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('candidates', 'user_id')) {
            Schema::table('candidates', function (Blueprint $table) {
                $table->dropColumn('user_id');
            });
        }
    }
};
