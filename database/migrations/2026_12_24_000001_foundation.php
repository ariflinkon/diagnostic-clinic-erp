<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who uses the software, and the books. Every table of an organisation has org_id (tests/Feature/IsolationTest checks it). Money is paisa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('hub_id')->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('locale', 2)->default('bn');
            $t->boolean('two_factor')->default(false);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('orgs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users');
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->string('kind', 12);
            $t->string('address')->nullable();
            $t->string('phone', 20)->nullable();
            $t->json('settings');
            $t->json('access')->nullable();
            $t->dateTime('access_at')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->dateTime('setup_done_at')->nullable();
            $t->dateTime('last_used_at')->nullable();
            $t->timestamps();
        });
        // Rules of the law and of medicine: from a date, with a source. A change is a new row.
        Schema::create('rules', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40);
            $t->json('value');
            $t->date('starts_on');
            $t->string('source', 500)->nullable();
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('set_by')->nullable();
            $t->timestamps();
            $t->index(['key', 'starts_on']);
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->json('value');
            $t->timestamps();
        });
        Schema::create('platform_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin')->nullable();
            $t->string('action', 60);
            $t->string('reason', 500)->nullable();
            $t->json('details')->nullable();
            $t->timestamps();
        });

        $this->tenant('branches', function (Blueprint $t) {
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('licence_address')->nullable();
            $t->boolean('is_collection')->default(false);
            $t->boolean('active')->default(true);
        });
        $this->tenant('members', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->constrained();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->string('name');
            $t->json('roles');
            $t->json('departments')->nullable();
            $t->string('discount_limit', 8)->default('0');
            $t->string('pin')->nullable();
            $t->unsignedTinyInteger('pin_failed')->default(0);
            $t->dateTime('pin_locked_until')->nullable();
            $t->string('title')->nullable();
            $t->string('degrees')->nullable();
            $t->string('bmdc_no', 30)->nullable();
            $t->date('bmdc_until')->nullable();
            $t->boolean('on_licence')->default(false);
            $t->boolean('qualified')->default(false);
            $t->boolean('sees_secret')->default(false);
            $t->boolean('active')->default(true);
            $t->unique(['org_id', 'user_id']);
        });
        $this->tenant('invitations', function (Blueprint $t) {
            $t->char('token_hash', 64)->unique();
            $t->foreignId('member_id')->constrained();
            $t->foreignId('created_by')->constrained('members');
            $t->dateTime('expires_at');
            $t->dateTime('used_at')->nullable();
        });
        // One computer at the desk is one counter with a number series of its own.
        $this->tenant('counters', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained();
            $t->string('letter', 4);
            $t->string('name');
            $t->unsignedInteger('next_bill')->default(1);
            $t->char('device_hash', 64)->nullable()->unique();
            $t->boolean('active')->default(true);
            $t->unique(['org_id', 'letter']);
        });

        $this->tenant('accounts', function (Blueprint $t) {
            $t->string('code', 10);
            $t->string('name');
            $t->string('type', 10);
            $t->boolean('active')->default(true);
            $t->unique(['org_id', 'code']);
        });
        $this->tenant('entries', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->unsignedInteger('no');
            $t->date('day');
            $t->string('kind', 24);
            $t->string('ref_type', 24)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->foreignId('reverses_id')->nullable()->constrained('entries');
            $t->string('memo', 500)->nullable();
            $t->foreignId('member_id')->nullable()->constrained();
            $t->char('hash', 64);
            $t->unique(['org_id', 'uuid']);
            $t->unique(['org_id', 'no']);
            $t->index(['org_id', 'day']);
            $t->index(['org_id', 'ref_type', 'ref_id']);
        });
        $this->tenant('entry_lines', function (Blueprint $t) {
            $t->foreignId('entry_id')->constrained();
            $t->foreignId('account_id')->constrained();
            $t->bigInteger('debit')->default(0);
            $t->bigInteger('credit')->default(0);
            $t->string('dept', 20)->nullable();
            $t->string('party_type', 16)->nullable();
            $t->unsignedBigInteger('party_id')->nullable();
            $t->index(['org_id', 'account_id', 'party_type', 'party_id', 'debit', 'credit'], 'entry_lines_party_sums');
            $t->index(['org_id', 'party_type', 'party_id']);
        });
        // Sums of the lines by account and day, written in the same moment as the lines, so a balance never has to read years of entries.
        Schema::create('account_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('org_id')->constrained();
            $t->foreignId('account_id')->constrained();
            $t->date('day');
            $t->unsignedBigInteger('branch_id')->default(0);
            $t->bigInteger('debit')->default(0);
            $t->bigInteger('credit')->default(0);
            $t->timestamps();
            $t->unique(['org_id', 'account_id', 'day', 'branch_id']);
        });
        $this->tenant('month_locks', function (Blueprint $t) {
            $t->char('month', 7);
            $t->foreignId('member_id')->constrained();
            $t->unique(['org_id', 'month']);
        });
        // What happened to a sample, a report, a bill: who and when. Nothing is ever changed here.
        $this->tenant('events', function (Blueprint $t) {
            $t->string('subject_type', 24);
            $t->unsignedBigInteger('subject_id');
            $t->string('what', 40);
            $t->foreignId('member_id')->nullable()->constrained();
            $t->text('data')->nullable();
            $t->index(['org_id', 'subject_type', 'subject_id']);
            $t->index(['org_id', 'what', 'created_at']);
        });
        $this->tenant('org_locks', function (Blueprint $t) {
            $t->unsignedInteger('next_entry')->default(1);
            $t->unsignedInteger('next_patient')->default(1);
            $t->unsignedInteger('next_barcode')->default(1);
            $t->unsignedInteger('next_report')->default(1);
            $t->unique('org_id');
        });
    }

    private function tenant(string $name, Closure $columns): void
    {
        Schema::create($name, function (Blueprint $t) use ($columns) {
            $t->id();
            $t->foreignId('org_id')->constrained('orgs');
            $columns($t);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        // Patients and money are never dropped by a rollback.
        throw new RuntimeException('Restore a backup instead.');
    }
};
