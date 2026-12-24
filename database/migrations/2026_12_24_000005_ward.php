<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the wards need beside the tables of the clinic: a series for admissions, and what a package covers so that nothing in it is charged again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_locks', fn (Blueprint $t) => $t->unsignedInteger('next_admission')->default(1));
        Schema::table('packages', function (Blueprint $t) {
            $t->unsignedSmallInteger('bed_days')->default(0)->after('price');
            $t->boolean('drugs')->default(false)->after('bed_days');
            $t->boolean('operation')->default(true)->after('drugs');
        });
        Schema::table('operations', function (Blueprint $t) {
            $t->unsignedInteger('charge')->default(0)->after('surgeon_fee');
            $t->dateTime('started_at')->nullable()->after('state');
            $t->dateTime('done_at')->nullable()->after('started_at');
        });
        Schema::table('admission_payments', fn (Blueprint $t) => $t->string('note', 200)->nullable()->after('amount'));
    }

    public function down(): void
    {
        Schema::table('admission_payments', fn (Blueprint $t) => $t->dropColumn('note'));
        Schema::table('operations', fn (Blueprint $t) => $t->dropColumn(['charge', 'started_at', 'done_at']));
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn(['bed_days', 'drugs', 'operation']));
        Schema::table('org_locks', fn (Blueprint $t) => $t->dropColumn('next_admission'));
    }
};
