<?php

// Makes a big database out of the demonstration, to measure the speed of section 5: half a million patients and three million results in one centre.
// php tools/load.php <copies>   It writes only to a database whose name ends in _load, which must be a copy of the demonstration:
// mysqldump demo | mysql demo_load && DB_DATABASE=demo_load php tools/load.php 280
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
(require __DIR__.'/../bootstrap/app.php')->make(Kernel::class)->bootstrap();
str_ends_with(DB::getDatabaseName(), '_load') || exit("Only for a database whose name ends in _load.\n");

$copies = (int) ($argv[1] ?? 280);
$org = DB::table('orgs')->where('kind', 'diagnostic')->value('id');
$tables = ['patients', 'bills', 'bill_lines', 'samples', 'orders', 'results', 'payments', 'entries', 'entry_lines', 'reports'];
$max = collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->max('id')])->all();
$points = ['patient_id' => 'patients', 'bill_id' => 'bills', 'bill_line_id' => 'bill_lines', 'sample_id' => 'samples', 'order_id' => 'orders', 'entry_id' => 'entries', 'replaces_id' => 'samples', 'previous_id' => 'reports', 'merged_into' => 'patients'];
$own = ['code' => "concat('P', k.n, substr(code, 2))", 'uuid' => 'uuid()', 'no' => "concat(left(no, 2), seq + k.n * 10000)", 'seq' => 'seq + k.n * 10000', 'barcode' => 'concat(k.n, barcode)', 'link_hash' => 'null',
    'check_code' => "left(md5(concat(check_code, '-', k.n)), 24)", 'snapshot' => "''", 'phone_hash' => "md5(concat(phone_hash, '-', k.n))"];
DB::unprepared('set foreign_key_checks = 0; set unique_checks = 0');
$plain = fn (string $t) => array_column(array_filter(Schema::getColumns($t), fn ($c) => $c['generation'] === null), 'name');
foreach ($tables as $t) {
    $start = microtime(true);
    $into = $out = [];
    foreach ($plain($t) as $c) {
        $into[] = "`$c`";
        $out[] = match (true) {
            $c === 'id' => "id + k.n * {$max[$t]}", isset($points[$c]) => "`$c` + k.n * {$max[$points[$c]]}",
            $c === 'no' && in_array($t, ['reports', 'entries'], true) => "no + k.n * {$max[$t]}", isset($own[$c]) => $own[$c],
            // The copies lie in the four years before.
            in_array($c, ['day', 'created_at', 'updated_at', 'sample_at', 'approved_at', 'taken_at', 'received_at', 'promised_at', 'entered_at', 'verified_at', 'delivered_at'], true) => "`$c` - interval (1 + k.n % 4) year", default => "`$c`",
        };
    }
    for ($from = 1; $from <= $copies; $from += 20) {
        $to = min($copies, $from + 19);
        DB::statement("insert into $t (".implode(',', $into).') select '.implode(',', $out)." from $t join (select seq as n from seq_{$from}_to_{$to}) k where org_id = $org and id <= {$max[$t]}");
    }
    echo str_pad($t, 14), str_pad((string) DB::table($t)->count(), 10, ' ', STR_PAD_LEFT), '  ', round(microtime(true) - $start), " s\n";
}
// Beginnings of names stay common to many, phones and codes belong to one.
DB::table('account_days')->where('org_id', $org)->delete();
DB::statement("insert into account_days (org_id, account_id, day, branch_id, debit, credit, created_at, updated_at) select l.org_id, l.account_id, e.day, coalesce(e.branch_id, 0), sum(l.debit), sum(l.credit), now(), now() from entry_lines l join entries e on e.id = l.entry_id where l.org_id = $org group by l.org_id, l.account_id, e.day, coalesce(e.branch_id, 0)");
$few = DB::table('patient_tokens')->where('org_id', $org)->groupBy('token')->havingRaw('count(*) <= 12')->pluck('token');
DB::statement('create temporary table few (token char(32) primary key)');
$type = Schema::getColumnType('patient_tokens', 'token', true);
DB::statement("alter table few modify token $type character set ascii collate ascii_bin");
$few->chunk(2000)->each(fn ($c) => DB::table('few')->insert($c->map(fn ($x) => ['token' => $x])->all()));
$was = DB::table('patient_tokens')->where('org_id', $org)->where('patient_id', '<=', $max['patients']);
DB::statement('create temporary table base as '.$was->toRawSql());
for ($from = 1; $from <= $copies; $from += 10) {
    $to = min($copies, $from + 9);
    DB::statement("insert ignore into patient_tokens (org_id, token, patient_id) select b.org_id, if(f.token is null, b.token, left(md5(concat(b.token, k.n)), length(b.token))), b.patient_id + k.n * {$max['patients']} from base b left join few f on f.token = convert(b.token using ascii) collate ascii_bin join (select seq as n from seq_{$from}_to_{$to}) k");
}
echo 'patient_tokens ', DB::table('patient_tokens')->count(), "\n";
foreach ([...$tables, 'patient_tokens'] as $t) {
    DB::statement("analyze table $t");
}
