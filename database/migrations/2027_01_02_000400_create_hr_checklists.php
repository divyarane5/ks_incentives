<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Onboarding and exit checklists. hr_checklist_items = the steps HR wants (editable);
 * employee_checklist_tasks = one person's copy of them, ticked off as they are done. New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hr_checklist_items')) {
            Schema::create('hr_checklist_items', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 20); // onboarding | exit
                $table->string('title', 190);
                $table->string('owner', 40)->nullable(); // who usually does it: HR, Manager, IT, Accounts
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->index(['kind', 'active', 'sort']);
            });

            $now = now();
            $rows = [];
            foreach ([
                'onboarding' => [
                    ['Offer letter issued', 'HR'], ['Joining form and documents collected (PAN, Aadhaar, photo, bank proof)', 'HR'],
                    ['Appointment letter issued', 'HR'], ['Bank details and PAN added to profile', 'HR'], ['PF / UAN set up', 'Accounts'],
                    ['Official email created', 'IT'], ['RealtySuite sign-in shared', 'HR'], ['Laptop / phone / SIM given', 'IT'],
                    ['Visiting card shared', 'HR'], ['Added to team WhatsApp group', 'Manager'], ['Introduced to manager and team', 'Manager'],
                    ['Leave and office policies explained', 'HR'],
                ],
                'exit' => [
                    ['Resignation received and last working day agreed', 'HR'], ['Work and clients handed over', 'Manager'],
                    ['Leads and bookings reassigned', 'Manager'], ['Laptop / phone / SIM returned', 'IT'],
                    ['Email and software access removed', 'IT'], ['Full and final settlement worked out', 'Accounts'],
                    ['Relieving / experience letter issued', 'HR'], ['Status set to Exited in RealtySuite', 'HR'],
                ],
            ] as $kind => $items) {
                foreach ($items as $i => [$title, $owner]) {
                    $rows[] = ['kind' => $kind, 'title' => $title, 'owner' => $owner, 'sort' => ($i + 1) * 10, 'active' => true, 'created_at' => $now, 'updated_at' => $now];
                }
            }
            DB::table('hr_checklist_items')->insert($rows);
        }

        if (! Schema::hasTable('employee_checklist_tasks')) {
            Schema::create('employee_checklist_tasks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('kind', 20);
                $table->unsignedBigInteger('item_id')->nullable();
                $table->string('title', 190);
                $table->string('owner', 40)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamp('done_at')->nullable();
                $table->unsignedBigInteger('done_by')->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'kind']);
                $table->index(['kind', 'done_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_checklist_tasks');
        Schema::dropIfExists('hr_checklist_items');
    }
};
