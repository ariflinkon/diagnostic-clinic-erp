<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tests, patients, bills, samples, results and reports. "enc" in a comment: encrypted with the patient key. */
return new class extends Migration
{
    public function up(): void
    {
        $this->tenant('tests', function (Blueprint $t) {
            $t->string('code', 20);
            $t->string('name');
            $t->string('dept', 20);
            $t->string('kind', 12)->default('lab');
            $t->string('specimen', 20)->nullable();
            $t->string('tube', 20)->nullable();
            $t->string('method')->nullable();
            $t->unsignedInteger('minutes')->default(240);
            $t->string('run_days', 7)->default('1234567');
            $t->string('prep', 500)->nullable();
            $t->unsignedInteger('reader_fee')->default(0);
            $t->unsignedInteger('consumables')->default(0);
            $t->boolean('secret')->default(false);
            $t->boolean('double_entry')->default(false);
            $t->boolean('active')->default(true);
            $t->string('licence_category', 40)->nullable();
            $t->foreignId('outside_lab_id')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->unique(['org_id', 'code']);
        });
        $this->tenant('test_fields', function (Blueprint $t) {
            $t->foreignId('test_id')->constrained();
            $t->string('code', 30);
            $t->string('name');
            $t->string('unit', 30)->nullable();
            $t->string('kind', 10)->default('number');
            $t->json('choices')->nullable();
            $t->unsignedTinyInteger('decimals')->nullable();
            $t->string('formula', 200)->nullable();
            $t->string('heading')->nullable();
            $t->string('delta_percent', 8)->nullable();
            $t->unsignedSmallInteger('delta_days')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->unique(['org_id', 'test_id', 'code']);
        });
        $this->tenant('ranges', function (Blueprint $t) {
            $t->foreignId('field_id')->constrained('test_fields');
            $t->string('sex', 6)->nullable();
            $t->unsignedInteger('from_days')->default(0);
            $t->unsignedInteger('to_days')->nullable();
            $t->boolean('pregnant')->nullable();
            $t->string('method')->nullable();
            foreach (['low', 'high', 'crit_low', 'crit_high'] as $limit) {
                $t->string($limit, 20)->nullable();
            }
            $t->string('source', 300);
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->foreignId('proposed_by')->constrained('members');
            $t->foreignId('approved_by')->nullable()->constrained('members');
            $t->dateTime('approved_at')->nullable();
            $t->index(['org_id', 'field_id', 'starts_on']);
        });
        $this->tenant('panels', function (Blueprint $t) {
            $t->string('code', 20);
            $t->string('name');
            $t->json('test_ids');
            $t->boolean('active')->default(true);
            $t->unique(['org_id', 'code']);
        });
        $this->tenant('prices', function (Blueprint $t) {
            $t->string('item_type', 5);
            $t->unsignedBigInteger('item_id');
            $t->string('list', 20)->default('general');
            $t->unsignedBigInteger('list_id')->nullable();
            $t->unsignedInteger('amount');
            $t->date('starts_on');
            $t->index(['org_id', 'item_type', 'item_id', 'list', 'starts_on']);
        });

        $this->tenant('patients', function (Blueprint $t) {
            $t->string('code', 12);
            $t->text('name');                                 // enc
            $t->text('phone')->nullable();                    // enc
            $t->text('nid')->nullable();                      // enc
            $t->text('address')->nullable();                  // enc
            $t->text('allergies')->nullable();                // enc
            $t->text('conditions')->nullable();               // enc
            $t->char('phone_hash', 32)->nullable();
            $t->char('name_hash', 32);
            $t->dateTime('born_at')->nullable();
            $t->string('born_kind', 8)->default('unknown');
            $t->string('sex', 6)->nullable();
            $t->boolean('is_known')->default(false);          // staff or an acquaintance: opening a report is listed for the owner
            $t->foreignId('merged_into')->nullable()->constrained('patients');
            $t->dateTime('consent_at')->nullable();
            $t->unique(['org_id', 'code']);
            $t->index(['org_id', 'phone_hash']);
            $t->index(['org_id', 'is_known']);
        });
        // Search without readable names: keyed hashes of the beginnings of words and of a phone number.
        Schema::create('patient_tokens', function (Blueprint $t) {
            $t->unsignedBigInteger('org_id');
            $t->char('token', 16);
            $t->unsignedBigInteger('patient_id');
            $t->primary(['org_id', 'token', 'patient_id']);
            $t->index(['org_id', 'patient_id']);
        });
        $this->tenant('shifts', function (Blueprint $t) {
            $t->foreignId('counter_id')->constrained();
            $t->foreignId('member_id')->constrained();
            $t->date('day');
            $t->dateTime('opened_at');
            $t->unsignedInteger('float_amount')->default(0);
            $t->dateTime('closed_at')->nullable();
            $t->json('counted')->nullable();
            $t->json('expected')->nullable();
            $t->string('reason', 500)->nullable();
        });
        $this->tenant('bills', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('counter_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->unsignedInteger('seq');
            $t->string('no', 14);
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('shift_id')->nullable()->constrained();
            $t->date('day');
            $t->string('state', 16)->default('final');
            $t->unsignedInteger('gross');
            $t->unsignedInteger('discount')->default(0);
            $t->unsignedInteger('net');
            $t->integer('paid')->default(0);
            $t->string('discount_reason', 300)->nullable();
            $t->foreignId('discount_by')->nullable()->constrained('members');
            $t->string('source', 12)->default('self');
            $t->unsignedBigInteger('referrer_id')->nullable();
            $t->unsignedBigInteger('corporate_id')->nullable();
            $t->string('price_list', 20)->default('general');
            $t->boolean('urgent')->default(false);
            $t->boolean('pregnant')->nullable();
            $t->dateTime('promised_at')->nullable();
            $t->char('link_hash', 64)->nullable()->unique();
            $t->text('link_token')->nullable();               // enc, to show the same link again
            $t->text('receipt_code')->nullable();             // enc
            $t->unsignedTinyInteger('link_failed')->default(0);
            $t->dateTime('link_until')->nullable();
            $t->dateTime('link_revoked_at')->nullable();
            $t->unsignedInteger('printed')->default(0);
            $t->boolean('practice')->default(false);
            $t->foreignId('member_id')->constrained();
            $t->unique(['org_id', 'uuid']);
            $t->unique(['org_id', 'counter_id', 'seq']);
            $t->unique(['org_id', 'no']);
            $t->index(['org_id', 'day', 'patient_id', 'state', 'practice']);
            $t->index(['org_id', 'patient_id']);
        });
        $this->tenant('bill_lines', function (Blueprint $t) {
            $t->foreignId('bill_id')->constrained();
            $t->string('item_type', 8);
            $t->unsignedBigInteger('item_id')->nullable();
            $t->string('name');
            $t->string('dept', 20);
            $t->unsignedInteger('price');
            $t->unsignedInteger('discount')->default(0);
            $t->dateTime('cancelled_at')->nullable();
            $t->string('cancel_reason', 300)->nullable();
            $t->index(['org_id', 'bill_id']);
        });
        $this->tenant('payments', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('bill_id')->constrained();
            $t->foreignId('shift_id')->nullable()->constrained();
            $t->string('method', 10);
            $t->integer('amount');
            $t->string('ref', 60)->nullable();
            $t->foreignId('member_id')->constrained();
            $t->foreignId('entry_id')->constrained();
            $t->unique(['org_id', 'uuid']);
            $t->index(['org_id', 'bill_id']);
            $t->index(['org_id', 'created_at']);
        });
        // Asked for by the desk, decided by the owner.
        $this->tenant('requests', function (Blueprint $t) {
            $t->string('kind', 20);
            $t->foreignId('bill_id')->nullable()->constrained();
            $t->json('data');
            $t->string('reason', 500);
            $t->string('state', 10)->default('open');
            $t->foreignId('asked_by')->constrained('members');
            $t->foreignId('decided_by')->nullable()->constrained('members');
            $t->dateTime('decided_at')->nullable();
            $t->index(['org_id', 'state']);
        });
        $this->tenant('tokens', function (Blueprint $t) {
            $t->date('day');
            $t->string('line', 12);
            $t->unsignedInteger('no');
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('bill_id')->nullable()->constrained();
            $t->unsignedTinyInteger('priority')->default(0);
            $t->string('state', 10)->default('waiting');
            $t->dateTime('called_at')->nullable();
            $t->unique(['org_id', 'branch_id', 'day', 'line', 'no']);
        });

        $this->tenant('machines', function (Blueprint $t) {
            $t->string('name');
            $t->string('model')->nullable();
            $t->string('serial', 60)->nullable();
            $t->string('dept', 20);
            $t->json('map')->nullable();
            $t->json('test_ids')->nullable();
            $t->date('calibrated_on')->nullable();
            $t->date('calibrate_by')->nullable();
            $t->dateTime('down_since')->nullable();
            $t->boolean('active')->default(true);
            $t->char('connector_hash', 64)->nullable()->unique();
            $t->char('pairing_hash', 64)->nullable()->unique();
            $t->dateTime('pairing_until')->nullable();
            $t->dateTime('last_seen_at')->nullable();
        });
        $this->tenant('machine_notes', function (Blueprint $t) {
            $t->foreignId('machine_id')->constrained();
            $t->string('kind', 16);
            $t->string('note', 1000);
            $t->date('next_on')->nullable();
            $t->foreignId('member_id')->constrained();
        });
        $this->tenant('samples', function (Blueprint $t) {
            $t->string('barcode', 14);
            $t->foreignId('bill_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->string('specimen', 20);
            $t->string('tube', 20)->nullable();
            $t->string('dept', 20);
            $t->string('state', 10)->default('waiting');
            foreach (['taken', 'sent', 'received', 'stored', 'discarded', 'rejected'] as $step) {
                $t->dateTime("{$step}_at")->nullable();
            }
            $t->foreignId('taken_by')->nullable()->constrained('members');
            $t->foreignId('received_by')->nullable()->constrained('members');
            $t->string('reject_reason', 20)->nullable();
            $t->foreignId('replaces_id')->nullable()->constrained('samples');
            $t->string('rack', 20)->nullable();
            $t->unsignedSmallInteger('rack_slot')->nullable();
            $t->string('shelf', 60)->nullable();
            $t->date('keep_until')->nullable();
            $t->unique(['org_id', 'barcode']);
            $t->index(['org_id', 'state', 'created_at']);
            $t->index(['org_id', 'taken_at']);
            $t->index(['org_id', 'bill_id']);
        });
        $this->tenant('orders', function (Blueprint $t) {
            $t->foreignId('bill_id')->constrained();
            $t->foreignId('bill_line_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('test_id')->constrained();
            $t->foreignId('sample_id')->nullable()->constrained();
            $t->string('state', 10)->default('billed');
            $t->boolean('urgent')->default(false);
            $t->dateTime('promised_at')->nullable();
            $t->unsignedTinyInteger('run')->default(1);
            $t->foreignId('machine_id')->nullable()->constrained();
            $t->unsignedBigInteger('outside_id')->nullable();
            $t->text('comment')->nullable();                  // enc
            $t->foreignId('entered_by')->nullable()->constrained('members');
            $t->dateTime('entered_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('members');
            $t->dateTime('verified_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('members');
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('delivered_at')->nullable();
            $t->index(['org_id', 'state', 'created_at']);
            $t->index(['org_id', 'approved_at']);
            $t->index(['org_id', 'bill_id']);
            $t->index(['org_id', 'patient_id', 'test_id']);
        });
        $this->tenant('results', function (Blueprint $t) {
            $t->foreignId('order_id')->constrained();
            $t->foreignId('sample_id')->constrained();
            $t->foreignId('field_id')->constrained('test_fields');
            $t->foreignId('patient_id')->constrained();
            $t->unsignedTinyInteger('run')->default(1);
            $t->boolean('current')->default(true);
            $t->text('value');                                // enc
            $t->string('flag', 5);
            $t->json('range')->nullable();
            $t->string('source', 10);
            $t->foreignId('machine_id')->nullable()->constrained();
            $t->string('method')->nullable();
            $t->string('unit', 30)->nullable();
            $t->string('formula', 200)->nullable();
            $t->text('note')->nullable();                     // enc: why there is no number, or why a delta was accepted
            $t->string('delta', 12)->nullable();
            $t->boolean('delta_open')->default(false);
            $t->foreignId('member_id')->nullable()->constrained();
            $t->foreignId('second_by')->nullable()->constrained('members');
            $t->dateTime('sample_at');
            $t->index(['org_id', 'order_id', 'current']);
            $t->index(['org_id', 'patient_id', 'field_id', 'sample_at']);
        });
        // The two blind entries of a blood group, before they become a result.
        $this->tenant('double_entries', function (Blueprint $t) {
            $t->foreignId('order_id')->constrained();
            $t->unsignedTinyInteger('run')->default(1);
            $t->foreignId('member_id')->constrained();
            $t->text('values');                               // enc
            $t->unique(['org_id', 'order_id', 'run', 'member_id']);
        });
        $this->tenant('criticals', function (Blueprint $t) {
            $t->foreignId('order_id')->constrained();
            $t->foreignId('result_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->string('state', 10)->default('found');
            $t->dateTime('found_at');
            $t->dateTime('told_at')->nullable();
            $t->dateTime('escalated_at')->nullable();
            $t->index(['org_id', 'state']);
        });
        $this->tenant('critical_calls', function (Blueprint $t) {
            $t->foreignId('critical_id')->constrained();
            $t->text('told_to');                              // enc
            $t->text('phone')->nullable();                    // enc
            $t->boolean('reached');
            $t->boolean('read_back')->default(false);
            $t->foreignId('member_id')->constrained();
        });
        $this->tenant('controls', function (Blueprint $t) {
            $t->foreignId('machine_id')->constrained();
            $t->foreignId('field_id')->constrained('test_fields');
            $t->string('level', 20);
            $t->string('lot', 40);
            $t->date('expires_on')->nullable();
            $t->string('mean', 20);
            $t->string('sd', 20);
            $t->string('source', 300);
            $t->boolean('active')->default(true);
        });
        $this->tenant('control_runs', function (Blueprint $t) {
            $t->foreignId('machine_id')->constrained();
            $t->foreignId('field_id')->constrained('test_fields');
            $t->json('values');
            $t->string('verdict', 10);
            $t->string('rule', 6)->nullable();
            $t->dateTime('run_at');
            $t->foreignId('member_id')->constrained();
            $t->string('fix_note', 1000)->nullable();
            $t->foreignId('fixed_by')->nullable()->constrained('members');
            $t->dateTime('fixed_at')->nullable();
            $t->index(['org_id', 'machine_id', 'field_id', 'run_at']);
        });
        $this->tenant('machine_messages', function (Blueprint $t) {
            $t->foreignId('machine_id')->constrained();
            $t->char('hash', 64);
            $t->longText('raw');                              // enc, exactly as it came
            $t->string('protocol', 6);
            $t->string('error', 300)->nullable();
            $t->unique(['org_id', 'machine_id', 'hash']);
        });
        $this->tenant('machine_results', function (Blueprint $t) {
            $t->foreignId('message_id')->constrained('machine_messages');
            $t->foreignId('machine_id')->constrained();
            $t->string('sample_no', 40)->nullable();
            $t->foreignId('sample_id')->nullable()->constrained();
            $t->text('results');                              // enc
            $t->string('state', 10)->default('waiting');
            $t->foreignId('handled_by')->nullable()->constrained('members');
            $t->index(['org_id', 'state']);
        });
        $this->tenant('reports', function (Blueprint $t) {
            $t->foreignId('order_id')->constrained();
            $t->foreignId('bill_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->unsignedInteger('no');
            $t->unsignedSmallInteger('version')->default(1);
            $t->string('state', 10);
            $t->longText('snapshot');                         // enc: everything that is printed
            $t->char('hash', 64);
            $t->char('check_code', 24)->unique();
            $t->foreignId('previous_id')->nullable()->constrained('reports');
            $t->string('reason', 500)->nullable();
            $t->boolean('own_entry')->default(false);
            $t->foreignId('approved_by')->constrained('members');
            $t->dateTime('approved_at');
            $t->dateTime('signed_at')->nullable();
            $t->string('scan_path')->nullable();
            $t->dateTime('scanned_at')->nullable();
            $t->dateTime('delivered_at')->nullable();
            $t->unsignedInteger('printed')->default(0);
            $t->unique(['org_id', 'no', 'version']);
            $t->index(['org_id', 'order_id']);
            $t->index(['org_id', 'state', 'approved_at']);
            $t->index(['org_id', 'approved_at']);
        });
        $this->tenant('deliveries', function (Blueprint $t) {
            $t->foreignId('report_id')->constrained();
            $t->string('way', 10);
            $t->text('taken_by')->nullable();                 // enc
            $t->foreignId('member_id')->nullable()->constrained();
            $t->dateTime('told_correction_at')->nullable();
        });
        // Every look at and print of a report.
        $this->tenant('views', function (Blueprint $t) {
            $t->foreignId('patient_id')->constrained();
            $t->string('subject_type', 16);
            $t->unsignedBigInteger('subject_id');
            $t->string('way', 10);
            $t->string('reason', 300)->nullable();
            $t->foreignId('member_id')->nullable()->constrained();
            $t->index(['org_id', 'patient_id']);
            $t->index(['org_id', 'created_at']);
        });
        $this->tenant('outside_labs', function (Blueprint $t) {
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->json('rates')->nullable();
            $t->boolean('active')->default(true);
        });
        $this->tenant('outside_jobs', function (Blueprint $t) {
            $t->foreignId('outside_lab_id')->constrained();
            $t->foreignId('order_id')->constrained();
            $t->unsignedInteger('cost');
            $t->dateTime('sent_at');
            $t->dateTime('due_at')->nullable();
            $t->dateTime('back_at')->nullable();
            $t->string('file_path')->nullable();
        });
        $this->tenant('referrers', function (Blueprint $t) {
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->string('kind', 12)->default('doctor');
            $t->boolean('active')->default(true);
        });
        $this->tenant('corporates', function (Blueprint $t) {
            $t->string('name');
            $t->string('contact')->nullable();
            $t->bigInteger('credit_limit')->default(0);
            $t->date('valid_until')->nullable();
            $t->boolean('active')->default(true);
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
        throw new RuntimeException('Restore a backup instead.');
    }
};
