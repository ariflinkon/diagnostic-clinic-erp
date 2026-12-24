<?php

namespace App\Services;

use App\Domain\Digits;
use App\Domain\Money;
use App\Exceptions\Refused;
use App\Models\Bill;
use App\Models\Message;
use App\Models\Org;
use App\Models\Serial;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Throwable;

/** The words for a patient, in one place so that no test, result or illness can slip in, and the queue of what the software sends by itself. */
final class Messenger
{
    /** What an owner may let the software send. */
    public const KINDS = ['receipt', 'ready', 'due', 'serial'];

    /** @return array{phone: string, receipt: string, ready: string, due: string} */
    public static function words(Bill $bill): array
    {
        $org = Tenant::org();
        $link = route('patient.link', $bill->link_token);

        return ['phone' => '88'.$bill->patient->phone, 'receipt' => "{$org->name}\nবিল নম্বর: {$bill->no}\nমোট ".Money::show($bill->net).', বাকি '.Money::show($bill->due())."\n$link", 'ready' => "{$org->name}\nবিল নম্বর {$bill->no}: আপনার রিপোর্ট তৈরি।\n$link\nখুলতে ফোনের শেষ ৪ সংখ্যা ও রসিদের কোড লাগবে।",
            'due' => "{$org->name}\nবিল নম্বর {$bill->no}: বাকি ".Money::show($bill->due()).'।'];
    }

    /** Whether the owner lets this go out by itself, and by which channel. */
    public static function channel(string $kind): ?string
    {
        $auto = Tenant::org()->setting('auto') ?? [];

        return in_array($kind, $auto['kinds'] ?? [], true) && in_array($auto['channel'] ?? '', Channels::of(Tenant::org()), true) && $auto['channel'] !== 'email' ? $auto['channel'] : null;
    }

    /** After something happened to a bill. Says nothing when the owner or an administrator has it off. */
    public static function about(Bill $bill, string $kind): ?Message
    {
        if ($bill->practice || $bill->patient->phone === null || ($channel = self::channel($kind)) === null) {
            return null;
        }
        $words = self::words($bill);

        return self::send($channel, $kind, $words['phone'], $words[$kind], "$kind:$bill->id");
    }

    public static function serial(Serial $serial): ?Message
    {
        if ($serial->patient->phone === null || ($channel = self::channel('serial')) === null) {
            return null;
        }
        $org = Tenant::org();

        return self::send($channel, 'serial', '88'.$serial->patient->phone, "{$org->name}\nসিরিয়াল ".Digits::bn((string) $serial->no).', '.Digits::bn($serial->day->format('d/m/Y')).'।', "serial:$serial->id");
    }

    /** What is still owed three days after the bill, once, in the morning. */
    public static function dues(): void
    {
        if (now()->hour !== 10 || self::channel('due') === null) {
            return;
        }
        foreach (Bill::with('patient')->where('practice', false)->where('day', now()->subDays(3)->format('Y-m-d'))->where('state', '!=', 'cancelled')->whereNull('corporate_id')->get() as $bill) {
            $bill->due() > 0 && self::about($bill, 'due');
        }
    }

    /** Asked for over the API or by the software. A closed channel refuses. The same reference goes out once. */
    public static function send(string $channel, string $kind, string $to, string $text, string $ref): Message
    {
        $org = Tenant::org();
        in_array($channel, Channels::AUTO, true) && Channels::open($org, $channel) || throw new Refused('এই পথে বার্তা পাঠানো যায় না।', 'CHANNEL_OFF', status: 403);
        if ($was = Message::where('channel', $channel)->where('ref', $ref)->first()) {
            return $was;
        }
        $room = Channels::take($org, $channel);
        $parts = $channel === 'sms' ? Channels::parts($text) : 1;

        return Message::create(['channel' => $channel, 'kind' => $kind, 'phone' => $to, 'text' => $text, 'ref' => $ref, 'state' => $room ? 'waiting' : 'refused', 'error' => $room ? null : 'QUOTA', 'parts' => $parts, 'cost' => $room ? $parts * Channels::now()[$channel]['cost'] : 0, 'test' => Channels::testing($channel)]);
    }

    /** Runs every minute. A message that was only tried out ends here and reaches nobody. */
    public static function flush(int $seconds = 40): int
    {
        $until = now()->addSeconds($seconds);
        $n = 0;
        foreach (Message::where('state', 'waiting')->orderBy('id')->limit(200)->get() as $m) {
            // One server at a time, also when the minute before is still busy.
            if (now()->gt($until) || Message::whereKey($m->id)->where('state', 'waiting')->update(['state' => 'sending']) !== 1) {
                continue;
            }
            [$state, $error] = $m->created_at->lt(now()->subHours(6)) ? ['failed', 'OLD'] : ($m->test ? ['sent', null] : (! Channels::open(Tenant::org(), $m->channel) ? ['refused', 'CHANNEL_OFF'] : self::hand($m)));
            // The words are not needed any more once they are gone.
            $m->update(['state' => $state, 'error' => $error, 'text' => '-']);
            $n++;
        }

        return $n;
    }

    /** @return array{0: string, 1: ?string} */
    private static function hand(Message $m): array
    {
        try {
            return Carrier::send($m->channel, $m->phone, $m->text);
        } catch (Throwable $e) {
            return ['failed', class_basename($e)];
        }
    }

    /** For the administrator: how many and what they cost, by centre. No number and no text of anybody. @return list<array<string, mixed>> */
    public static function report(string $month): array
    {
        $from = CarbonImmutable::createFromFormat('!Y-m', $month);
        $orgs = Org::with('owner')->get()->keyBy('id');

        return Message::withoutGlobalScope('org')->where('created_at', '>=', $from)->where('created_at', '<', $from->addMonth())->groupBy('org_id', 'channel')
            ->selectRaw("org_id, channel, sum(state = 'sent' and test = 0) as messages, sum(if(state = 'sent' and test = 0, parts, 0)) as parts, sum(if(state = 'sent' and test = 0, cost, 0)) as cost, sum(test) as test, sum(state = 'failed') as failed")->get()
            ->map(fn ($r) => ['agency' => $orgs[$r->org_id]->name, 'owner' => $orgs[$r->org_id]->owner->name, 'owner_id' => $orgs[$r->org_id]->owner->hub_id, 'plan' => $orgs[$r->org_id]->access['plan'] ?? null, 'channel' => $r->channel, 'messages' => (int) $r->messages, 'parts' => (int) $r->parts, 'cost' => (int) $r->cost, 'test' => (int) $r->test, 'failed' => (int) $r->failed])->all();
    }
}
