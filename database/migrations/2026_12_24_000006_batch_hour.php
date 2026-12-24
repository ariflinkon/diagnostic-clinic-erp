<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Some tests wait until enough tubes are there and are run at one hour of the day. A bill of a company says whose it is by the number of the staff list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tests', fn (Blueprint $t) => $t->string('run_at', 5)->nullable()->after('run_days'));
        Schema::table('bills', fn (Blueprint $t) => $t->string('staff_no', 40)->nullable()->after('corporate_id'));
    }

    public function down(): void
    {
        Schema::table('tests', fn (Blueprint $t) => $t->dropColumn('run_at'));
        Schema::table('bills', fn (Blueprint $t) => $t->dropColumn('staff_no'));
    }
};
