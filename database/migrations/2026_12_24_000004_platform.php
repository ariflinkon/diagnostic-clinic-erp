<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pictures of the product itself. They are public, so they are kept apart from everything of a patient.
        Schema::create('platform_files', function (Blueprint $t) {
            $t->string('name', 60)->primary();
            $t->string('type', 40);
            $t->mediumText('body');
            $t->timestamps();
        });
        // How many messages an organisation sent through a channel in a month. One UPDATE checks and counts.
        Schema::create('channel_use', function (Blueprint $t) {
            $t->id();
            $t->foreignId('org_id')->constrained();
            $t->string('channel', 10);
            $t->char('month', 7);
            $t->unsignedInteger('used')->default(0);
            $t->timestamps();
            $t->unique(['org_id', 'channel', 'month']);
        });
        Schema::table('messages', function (Blueprint $t) {
            $t->unsignedTinyInteger('parts')->default(1)->after('cost');
            $t->boolean('test')->default(false)->after('parts');
            $t->index(['state', 'created_at']);
        });
        Schema::table('orgs', function (Blueprint $t) {
            $t->dateTime('suspended_at')->nullable()->after('access_at');
            $t->string('suspended_reason', 500)->nullable()->after('suspended_at');
            // For the rate of trials that became customers.
            $t->dateTime('tried_at')->nullable();
            $t->dateTime('paid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orgs', fn (Blueprint $t) => $t->dropColumn(['suspended_at', 'suspended_reason', 'tried_at', 'paid_at']));
        Schema::table('messages', function (Blueprint $t) {
            $t->dropIndex(['state', 'created_at']);
            $t->dropColumn(['parts', 'test']);
        });
        Schema::dropIfExists('channel_use');
        Schema::dropIfExists('platform_files');
    }
};
