<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- imaging, cultures, tissue
        $this->tenant('report_templates', function (Blueprint $t) {
            $t->string('dept', 20);
            $t->foreignId('test_id')->nullable()->constrained();
            $t->foreignId('member_id')->nullable()->constrained();
            $t->string('name');
            $t->json('sections');
            $t->json('phrases')->nullable();
            $t->boolean('is_normal')->default(false);
            $t->boolean('active')->default(true);
        });
        $this->tenant('studies', function (Blueprint $t) {
            $t->foreignId('order_id')->unique()->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->string('state', 12)->default('waiting');
            $t->dateTime('scheduled_at')->nullable();
            $t->dateTime('taken_at')->nullable();
            $t->foreignId('taken_by')->nullable()->constrained('members');
            $t->foreignId('reader_id')->nullable()->constrained('members');
            $t->foreignId('template_id')->nullable()->constrained('report_templates');
            $t->longText('sections')->nullable();             // enc
            $t->longText('measures')->nullable();             // enc
            $t->boolean('seen_all')->default(false);
            $t->json('pictures')->nullable();
            $t->json('films')->nullable();
            $t->string('dose', 60)->nullable();
            $t->boolean('pregnancy_asked')->default(false);
            $t->text('pregnancy')->nullable();                // enc: basis, first day, weeks, due date
            $t->string('pacs_id', 120)->nullable();
            $t->index(['org_id', 'state']);
        });
        $this->tenant('cultures', function (Blueprint $t) {
            $t->foreignId('order_id')->unique()->constrained();
            $t->string('guideline')->nullable();
            $t->boolean('final')->default(false);
            $t->longText('organisms');                        // enc
        });
        $this->tenant('tissues', function (Blueprint $t) {
            $t->foreignId('order_id')->unique()->constrained();
            $t->string('lab_no', 20);
            $t->json('blocks');
            $t->json('pictures')->nullable();
            $t->unique(['org_id', 'lab_no']);
        });

        // ---------------------------------------------------------------- doctors
        $this->tenant('doctors', function (Blueprint $t) {
            $t->foreignId('member_id')->constrained();
            $t->string('speciality')->nullable();
            $t->unsignedInteger('fee_new')->default(0);
            $t->unsignedInteger('fee_old')->default(0);
            $t->unsignedInteger('fee_report')->default(0);
            $t->unsignedSmallInteger('old_days')->default(30);
            $t->string('centre_percent', 8)->default('0');
            $t->string('tax_percent', 8)->default('0');
            $t->unsignedSmallInteger('minutes')->default(10);
            $t->unsignedSmallInteger('daily_limit')->default(40);
            $t->json('hours');                                // weekday => [from, to]
            $t->json('away')->nullable();                     // days off
            $t->unsignedSmallInteger('late_minutes')->default(0);
            $t->date('late_on')->nullable();
            $t->boolean('online')->default(false);
            $t->longText('own')->nullable();                  // favourite medicines, templates, letterhead
            $t->boolean('active')->default(true);
            $t->unique(['org_id', 'member_id']);
        });
        $this->tenant('serials', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('doctor_id')->constrained();
            $t->foreignId('patient_id')->constrained();
            $t->date('day');
            $t->unsignedSmallInteger('no');
            $t->string('kind', 8)->default('new');
            $t->unsignedInteger('fee')->default(0);
            $t->foreignId('bill_id')->nullable()->constrained();
            $t->string('state', 10)->default('taken');
            $t->unsignedTinyInteger('priority')->default(0);
            $t->string('via', 8)->default('desk');
            $t->char('link_hash', 64)->nullable()->unique();
            foreach (['arrived', 'inside', 'done'] as $step) {
                $t->dateTime("{$step}_at")->nullable();
            }
            $t->unique(['org_id', 'uuid']);
            $t->unique(['org_id', 'doctor_id', 'day', 'no']);
        });
        $this->tenant('visits', function (Blueprint $t) {
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('doctor_id')->constrained();
            $t->foreignId('serial_id')->nullable()->constrained();
            foreach (['complaints', 'examination', 'vitals', 'diagnosis', 'advice'] as $column) {
                $t->text($column)->nullable();                // enc
            }
            $t->longText('medicines')->nullable();            // enc
            $t->json('test_ids')->nullable();
            $t->foreignId('bill_id')->nullable()->constrained();
            $t->date('follow_up')->nullable();
            $t->dateTime('follow_told_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->unsignedInteger('printed')->default(0);
            $t->index(['org_id', 'patient_id']);
            $t->index(['org_id', 'follow_up']);
        });
        $this->tenant('earnings', function (Blueprint $t) {
            $t->foreignId('member_id')->constrained();
            $t->string('kind', 12);
            $t->string('ref_type', 16);
            $t->unsignedBigInteger('ref_id');
            $t->date('day');
            $t->unsignedInteger('gross');
            $t->unsignedInteger('centre')->default(0);
            $t->unsignedInteger('tax')->default(0);
            $t->unsignedInteger('amount');
            $t->foreignId('entry_id')->constrained();
            $t->foreignId('paid_entry_id')->nullable()->constrained('entries');
            $t->unique(['org_id', 'kind', 'ref_type', 'ref_id']);
        });

        // ---------------------------------------------------------------- the small clinic
        $this->tenant('beds', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained();
            $t->string('ward');
            $t->string('label', 20);
            $t->string('kind', 10)->default('bed');
            $t->unsignedInteger('rate')->default(0);
            $t->unsignedTinyInteger('col')->default(1);
            $t->unsignedTinyInteger('row')->default(1);
            $t->string('state', 10)->default('free');
            $t->boolean('active')->default(true);
        });
        $this->tenant('packages', function (Blueprint $t) {
            $t->string('name');
            $t->unsignedInteger('price');
            $t->text('includes');
            $t->text('excludes');
            $t->boolean('active')->default(true);
        });
        $this->tenant('admissions', function (Blueprint $t) {
            $t->string('no', 14);
            $t->foreignId('patient_id')->constrained();
            $t->foreignId('doctor_id')->constrained('members');
            $t->foreignId('bed_id')->nullable()->constrained();
            $t->foreignId('package_id')->nullable()->constrained();
            $t->foreignId('mother_id')->nullable()->constrained('admissions');
            $t->string('state', 18)->default('admitted');
            $t->text('guardian')->nullable();                 // enc
            $t->text('guardian_phone')->nullable();           // enc
            $t->text('reason')->nullable();                   // enc
            $t->json('consents')->nullable();
            $t->dateTime('admitted_at');
            $t->dateTime('ended_at')->nullable();
            $t->text('discharge')->nullable();                // enc
            $t->foreignId('discharge_by')->nullable()->constrained('members');
            $t->dateTime('discharge_at')->nullable();
            $t->unique(['org_id', 'no']);
            $t->index(['org_id', 'state']);
        });
        $this->tenant('stays', function (Blueprint $t) {
            $t->foreignId('admission_id')->constrained();
            $t->foreignId('bed_id')->constrained();
            $t->dateTime('from_at');
            $t->dateTime('to_at')->nullable();
            $t->unsignedInteger('rate');
        });
        $this->tenant('charges', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('admission_id')->constrained();
            $t->date('day');
            $t->string('kind', 10);
            $t->string('name');
            $t->unsignedInteger('qty')->default(1);
            $t->integer('amount');
            $t->string('ref', 40)->nullable();
            $t->boolean('in_package')->default(false);
            $t->foreignId('member_id')->nullable()->constrained();
            $t->foreignId('entry_id')->nullable()->constrained();
            $t->unique(['org_id', 'uuid']);
            $t->unique(['org_id', 'admission_id', 'ref']);
        });
        $this->tenant('admission_payments', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('admission_id')->constrained();
            $t->string('method', 10);
            $t->integer('amount');
            $t->foreignId('shift_id')->nullable()->constrained();
            $t->foreignId('member_id')->constrained();
            $t->foreignId('entry_id')->constrained();
            $t->unique(['org_id', 'uuid']);
        });
        $this->tenant('ward_orders', function (Blueprint $t) {
            $t->foreignId('admission_id')->constrained();
            $t->string('kind', 8);
            $t->text('text');                                 // enc
            $t->json('times')->nullable();
            $t->foreignId('item_id')->nullable();
            $t->foreignId('member_id')->constrained();
            $t->dateTime('stopped_at')->nullable();
        });
        $this->tenant('ward_logs', function (Blueprint $t) {
            $t->foreignId('admission_id')->constrained();
            $t->foreignId('ward_order_id')->nullable()->constrained();
            $t->string('kind', 10);
            $t->text('data');                                 // enc
            $t->foreignId('member_id')->constrained();
            $t->dateTime('at');
            $t->index(['org_id', 'admission_id', 'at']);
        });
        $this->tenant('operations', function (Blueprint $t) {
            $t->foreignId('admission_id')->constrained();
            $t->text('name');                                 // enc
            $t->dateTime('starts_at');
            $t->unsignedSmallInteger('minutes')->default(60);
            $t->foreignId('surgeon_id')->constrained('members');
            $t->foreignId('assistant_id')->constrained('members');
            $t->foreignId('anaesthetist_id')->constrained('members');
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->json('used')->nullable();
            $t->text('note')->nullable();                     // enc
            $t->unsignedInteger('surgeon_fee')->default(0);
            $t->string('state', 10)->default('planned');
        });
        $this->tenant('births', function (Blueprint $t) {
            $t->foreignId('admission_id')->constrained();
            $t->foreignId('baby_id')->constrained('patients');
            $t->string('pair_code', 12);
            $t->dateTime('born_at');
            $t->unsignedSmallInteger('grams');
            $t->string('way', 12);
            $t->text('details')->nullable();                  // enc: names of the parents for the birth paper
            $t->unique(['org_id', 'pair_code']);
        });

        // ---------------------------------------------------------------- stock
        $this->tenant('suppliers', function (Blueprint $t) {
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->boolean('active')->default(true);
        });
        $this->tenant('items', function (Blueprint $t) {
            $t->string('name');
            $t->string('kind', 10)->default('reagent');
            $t->string('unit', 20)->default('test');
            $t->boolean('controlled')->default(false);
            $t->unsignedSmallInteger('open_days')->nullable();
            $t->string('temperature', 40)->nullable();
            $t->unsignedSmallInteger('lead_days')->default(7);
            $t->unsignedInteger('sell')->default(0);
            $t->boolean('active')->default(true);
        });
        $this->tenant('lots', function (Blueprint $t) {
            $t->foreignId('item_id')->constrained();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->string('lot', 40);
            $t->date('expires_on')->nullable();
            $t->unsignedInteger('bought');
            $t->unsignedInteger('cost');                      // of the whole lot, in paisa
            $t->date('opened_on')->nullable();
        });
        // Only added to: what came, what was used and why.
        $this->tenant('stock_moves', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('item_id')->constrained();
            $t->foreignId('lot_id')->constrained();
            $t->string('kind', 8);
            $t->integer('qty');
            $t->unsignedInteger('cost')->default(0);
            $t->string('ref_type', 16)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->date('day');
            $t->text('note')->nullable();                     // enc
            $t->foreignId('member_id')->nullable()->constrained();
            $t->unique(['org_id', 'uuid']);
            $t->index(['org_id', 'item_id', 'day']);
        });
        $this->tenant('test_items', function (Blueprint $t) {
            $t->foreignId('test_id')->constrained();
            $t->foreignId('item_id')->constrained();
            $t->unsignedInteger('qty')->default(1);
            $t->unique(['org_id', 'test_id', 'item_id']);
        });
        $this->tenant('stock_counts', function (Blueprint $t) {
            $t->foreignId('item_id')->constrained();
            $t->date('day');
            $t->date('since');
            $t->json('sums');
            $t->unsignedInteger('counted');
            $t->unsignedInteger('machine_count')->nullable();
            $t->string('note', 500)->nullable();
            $t->foreignId('member_id')->constrained();
        });
        $this->tenant('purchases', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->foreignId('supplier_id')->constrained();
            $t->string('invoice', 60)->nullable();
            $t->date('day');
            $t->unsignedInteger('total');
            $t->foreignId('entry_id')->constrained();
            $t->unique(['org_id', 'uuid']);
        });
        $this->tenant('contracts', function (Blueprint $t) {
            $t->foreignId('machine_id')->constrained();
            $t->string('kind', 10);
            $t->unsignedInteger('monthly')->default(0);
            $t->unsignedInteger('min_tests')->default(0);
            $t->unsignedInteger('profit_per_test')->default(0);
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->string('terms', 1000)->nullable();
        });
        $this->tenant('waste', function (Blueprint $t) {
            $t->date('day');
            $t->string('kind', 12);
            $t->unsignedInteger('grams');
            $t->string('taken_by');
            $t->string('manifest', 60)->nullable();
            $t->foreignId('member_id')->constrained();
        });

        // ---------------------------------------------------------------- referral, money, staff
        $this->tenant('referral_rules', function (Blueprint $t) {
            $t->foreignId('referrer_id')->nullable()->constrained();
            $t->foreignId('test_id')->nullable()->constrained();
            $t->string('dept', 20)->nullable();
            $t->string('percent', 8)->nullable();
            $t->unsignedInteger('amount')->nullable();
            $t->boolean('active')->default(true);
        });
        $this->tenant('referral_fees', function (Blueprint $t) {
            $t->foreignId('referrer_id')->constrained();
            $t->foreignId('order_id')->unique()->constrained();
            $t->unsignedInteger('amount');
            $t->date('day');
            $t->boolean('to_patient')->default(false);
            $t->foreignId('entry_id')->constrained();
            $t->foreignId('paid_entry_id')->nullable()->constrained('entries');
        });
        $this->tenant('expenses', function (Blueprint $t) {
            $t->uuid('uuid');
            $t->string('account', 10);
            $t->date('day');
            $t->unsignedInteger('amount');
            $t->string('method', 10);
            $t->string('dept', 20)->nullable();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->string('note', 300)->nullable();
            $t->foreignId('entry_id')->constrained();
            $t->foreignId('member_id')->constrained();
            $t->unique(['org_id', 'uuid']);
        });
        $this->tenant('partners', function (Blueprint $t) {
            $t->string('name');
            $t->string('share', 8);
            $t->boolean('active')->default(true);
        });
        $this->tenant('jobs_of_staff', function (Blueprint $t) {
            $t->foreignId('member_id')->constrained();
            $t->unsignedInteger('salary')->default(0);
            $t->string('shift_from', 5)->default('09:00');
            $t->string('shift_to', 5)->default('17:00');
            $t->unique(['org_id', 'member_id']);
        });
        $this->tenant('attendances', function (Blueprint $t) {
            $t->foreignId('member_id')->constrained();
            $t->date('day');
            $t->dateTime('in_at')->nullable();
            $t->dateTime('out_at')->nullable();
            $t->string('kind', 8)->default('present');
            $t->unique(['org_id', 'member_id', 'day']);
        });
        $this->tenant('payslips', function (Blueprint $t) {
            $t->foreignId('member_id')->constrained();
            $t->char('month', 7);
            $t->unsignedInteger('salary');
            $t->unsignedInteger('cut')->default(0);
            $t->unsignedInteger('advance')->default(0);
            $t->unsignedInteger('net');
            $t->foreignId('entry_id')->constrained();
            $t->unique(['org_id', 'member_id', 'month']);
        });
        $this->tenant('cards', function (Blueprint $t) {
            $t->string('code', 12);
            $t->string('kind', 8);
            $t->text('name');                                 // enc
            $t->char('phone_hash', 32)->nullable();
            $t->string('percent', 8);
            $t->date('until');
            $t->foreignId('approved_by')->constrained('members');
            $t->boolean('active')->default(true);
            $t->unique(['org_id', 'code']);
        });

        // ---------------------------------------------------------------- licences, rights, mistakes
        $this->tenant('licences', function (Blueprint $t) {
            $t->string('kind', 16);
            $t->string('no', 80)->nullable();
            $t->string('address')->nullable();
            $t->json('categories')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on');
            $t->string('file_path')->nullable();
            $t->unsignedSmallInteger('told')->nullable();
        });
        $this->tenant('papers', function (Blueprint $t) {
            $t->string('subject_type', 16);
            $t->unsignedBigInteger('subject_id');
            $t->string('name');
            $t->string('file_path');
            $t->foreignId('member_id')->constrained();
            $t->index(['org_id', 'subject_type', 'subject_id']);
        });
        $this->tenant('incidents', function (Blueprint $t) {
            $t->string('kind', 12);
            $t->dateTime('at');
            $t->text('what');                                 // enc
            $t->text('cause')->nullable();                    // enc
            $t->text('changed')->nullable();                  // enc
            $t->string('state', 8)->default('open');
            $t->foreignId('member_id')->constrained();
        });
        $this->tenant('wishes', function (Blueprint $t) {
            $t->foreignId('patient_id')->constrained();
            $t->string('kind', 8);
            $t->text('what');                                 // enc
            $t->string('state', 8)->default('open');
            $t->text('answer')->nullable();                   // enc
            $t->foreignId('member_id')->constrained();
            $t->dateTime('answered_at')->nullable();
        });
        $this->tenant('notices', function (Blueprint $t) {
            $t->date('day');
            $t->string('disease', 60);
            $t->unsignedSmallInteger('cases');
            $t->foreignId('member_id')->constrained();
            $t->dateTime('sent_at');
            $t->unique(['org_id', 'day', 'disease']);
        });
        $this->tenant('home_visits', function (Blueprint $t) {
            $t->foreignId('bill_id')->constrained();
            $t->foreignId('member_id')->nullable()->constrained();
            $t->text('address');                              // enc
            $t->dateTime('at');
            $t->string('state', 10)->default('planned');
        });
        $this->tenant('imports', function (Blueprint $t) {
            $t->string('kind', 10);
            $t->string('name');
            $t->string('state', 10)->default('ready');
            $t->longText('rows');                             // enc
            $t->json('map')->nullable();
            $t->json('made')->nullable();
            $t->json('errors')->nullable();
            $t->foreignId('member_id')->constrained();
        });
        $this->tenant('messages', function (Blueprint $t) {
            $t->string('channel', 10);
            $t->string('kind', 20);
            $t->text('phone');                                // enc
            $t->text('text');                                 // enc
            $t->string('state', 10)->default('waiting');
            $t->unsignedInteger('cost')->default(0);
            $t->string('error', 200)->nullable();
            $t->string('ref', 60)->nullable();
            $t->unique(['org_id', 'channel', 'ref']);
        });
        $this->tenant('supports', function (Blueprint $t) {
            $t->foreignId('member_id')->constrained();
            $t->dateTime('until');
            $t->dateTime('ended_at')->nullable();
            $t->unsignedInteger('looked')->default(0);
        });
        Schema::table('bills', function (Blueprint $t) {
            $t->unsignedBigInteger('card_id')->nullable()->after('corporate_id');
            $t->boolean('fee_to_patient')->default(false)->after('referrer_id'); // the referral fee was given to the patient as a discount
            $t->foreignId('admission_id')->nullable()->after('card_id')->constrained();
        });
        Schema::table('corporates', function (Blueprint $t) {
            $t->date('check_on')->nullable();
        });
        $this->tenant('corporate_people', function (Blueprint $t) {
            $t->foreignId('corporate_id')->constrained();
            $t->string('staff_no', 40);
            $t->text('name');                                 // enc
            $t->unique(['org_id', 'corporate_id', 'staff_no']);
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
