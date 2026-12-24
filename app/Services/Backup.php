<?php

namespace App\Services;

use App\Models\Org;
use App\Models\Report;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * An encrypted copy of the database, a row on each line, made without a shell because a shared host may refuse one. Patients are encrypted a second
 * time inside it, so PATIENT_KEY is needed as well to read them. The papers of patients are encrypted files already; they are copied to the second place as they are.
 */
final class Backup
{
    private const SKIP = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'migrations'];

    private const PIECE = 1_048_576;

    public static function run(): string
    {
        self::key();
        $temp = tempnam(sys_get_temp_dir(), 'dx');
        $out = fopen($temp, 'wb');
        [$text, $n] = ['', 0];
        // One moment for every table, though work goes on at the counters.
        DB::transactionLevel() === 0 && DB::statement('set transaction isolation level repeatable read');
        DB::transaction(function () use (&$text, &$n, $out) {
            foreach (self::tables() as $table) {
                $id = Schema::hasColumn($table, 'id') ? 'id' : null;
                foreach ($id === null ? DB::table($table)->cursor() : DB::table($table)->lazyById(500) as $row) {
                    $text .= json_encode([$table, $row], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                    if (strlen($text) > self::PIECE) {
                        fwrite($out, self::seal($text, $n++, false));
                        $text = '';
                    }
                }
            }
        });
        fwrite($out, self::seal($text, $n, true));
        fclose($out);
        $name = 'backups/diagnostic-'.now()->format('Ymd-His').'.bak';
        $second = null;
        foreach (array_unique(array_filter([config('clinic.backup.disk'), config('clinic.copy.disk')])) as $disk) {
            $in = fopen($temp, 'rb');
            $ok = Storage::disk($disk)->put($name, $in);
            is_resource($in) && fclose($in);
            $ok || throw new RuntimeException("The disk $disk did not take the backup.");
            $disk === config('clinic.copy.disk') && $second = $disk;
            self::prune($disk);
        }
        $second !== null && self::papers($second);
        Platform::put('backup', ['name' => $name, 'at' => now()->toDateTimeString(), 'bytes' => (int) filesize($temp), 'second' => $second]);
        unlink($temp);

        return $name;
    }

    /** @return array{name: string, at: string, bytes: int, second: ?string, old: bool}|null */
    public static function last(): ?array
    {
        $b = Platform::get('backup');

        return $b === null ? null : $b + ['old' => now()->subHours(26)->gt($b['at'])];
    }

    /** The whole file is read and proved before anything is written. Only into empty tables, unless it is forced. */
    public static function restore(string $name, bool $force = false, ?string $disk = null): int
    {
        $disk ??= config('clinic.backup.disk');
        foreach (self::rows($disk, $name) as $row) {
            // Every piece is whole, in its place and made with our key.
        }
        $force || DB::table('orgs')->doesntExist() || throw new RuntimeException('This database is not empty. Restore into an empty one, or use --force.');
        $count = 0;
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($disk, $name, &$count) {
                foreach (self::tables() as $table) {
                    DB::table($table)->delete();
                }
                [$last, $wait] = [null, []];
                $put = function () use (&$last, &$wait) {
                    $wait === [] || DB::table($last)->insert($wait);
                    $wait = [];
                };
                foreach (self::rows($disk, $name) as [$table, $row]) {
                    ($table !== $last || count($wait) === 100) && $put();
                    $last = $table;
                    $wait[] = $row;
                    $count++;
                }
                $put();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
            cache()->flush();
        }

        return $count;
    }

    /** Every chain of the books and every signed report, against the hash it was written with. @return list<string> what does not fit */
    public static function prove(): array
    {
        $wrong = [];
        foreach (Org::lazyById() as $org) {
            Tenant::run($org, function () use ($org, &$wrong) {
                ($no = Ledger::broken()) !== null && $wrong[] = "org $org->id: entry $no of the books";
                foreach (Report::lazyById(200) as $r) {
                    hash_equals($r->hash, ReportDesk::hash($r->snapshot)) || $wrong[] = "org $org->id: report $r->no";
                }
            });
        }

        return $wrong;
    }

    /** @return list<string> */
    private static function tables(): array
    {
        return array_values(array_diff(Schema::getTableListing(Schema::getCurrentSchemaListing(), false), self::SKIP));
    }

    /** @return iterable<array{0: string, 1: array<string, mixed>}> */
    private static function rows(string $disk, string $name): iterable
    {
        $in = Storage::disk($disk)->readStream($name) ?? throw new RuntimeException('There is no such backup.');
        $end = false;
        try {
            for ($n = 0; strlen($size = (string) fread($in, 4)) === 4; $n++) {
                $end && throw new RuntimeException('Something follows after the end of the backup.');
                $box = (string) stream_get_contents($in, unpack('N', $size)[1]);
                $open = fn (string $mark) => openssl_decrypt(substr($box, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($box, 0, 12), substr($box, 12, 16), $mark);
                $plain = $open("$n");
                if ($plain === false) {
                    $plain = $open("$n.end");
                    $end = true;
                }
                $plain !== false || throw new RuntimeException('The key is wrong or the backup is damaged.');
                foreach (array_filter(explode("\n", (string) gzdecode($plain))) as $line) {
                    yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                }
            }
        } finally {
            is_resource($in) && fclose($in);
        }
        $end || throw new RuntimeException('The backup is cut short.');
    }

    /** The place of a piece is signed with it, so none can be left out, moved or cut off the end. */
    private static function seal(string $plain, int $n, bool $last): string
    {
        $iv = random_bytes(12);
        $body = openssl_encrypt((string) gzencode($plain), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $n.($last ? '.end' : ''));

        return pack('N', 28 + strlen($body)).$iv.$tag.$body;
    }

    private static function key(): string
    {
        $key = base64_decode(preg_replace('/^base64:/', '', (string) config('clinic.backup.key')), true);

        return is_string($key) && strlen($key) === 32 ? $key : throw new RuntimeException('BACKUP_KEY must be 32 bytes in Base64. Make one with: php artisan clinic:key --backup');
    }

    private static function prune(string $disk): void
    {
        foreach (Storage::disk($disk)->files('backups') as $f) {
            Storage::disk($disk)->lastModified($f) < now()->subDays((int) config('clinic.backup.days'))->timestamp && Storage::disk($disk)->delete($f);
        }
    }

    /** Papers never change once written, so only new ones travel. */
    private static function papers(string $second): void
    {
        $from = Storage::disk(config('clinic.disk'));
        $to = Storage::disk($second);
        foreach (array_diff($from->allFiles('orgs'), $to->allFiles('orgs')) as $f) {
            try {
                $to->writeStream($f, $from->readStream($f));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
