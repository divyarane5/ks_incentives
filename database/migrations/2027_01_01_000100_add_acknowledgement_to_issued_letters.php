<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Letter read receipts: a private link in the email (works without signing in, e.g. offer letters
 * before joining), when the person first opened it, and when they acknowledged it. New columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('issued_letters') && ! Schema::hasColumn('issued_letters', 'view_token')) {
            Schema::table('issued_letters', function (Blueprint $table) {
                $table->string('view_token', 64)->nullable()->unique();
                $table->timestamp('opened_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->string('acknowledged_via', 20)->nullable(); // link (from the email) or app (KeyMe)
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('issued_letters', 'view_token')) {
            Schema::table('issued_letters', function (Blueprint $table) {
                $table->dropUnique(['view_token']);
                $table->dropColumn(['view_token', 'opened_at', 'acknowledged_at', 'acknowledged_via']);
            });
        }
    }
};
