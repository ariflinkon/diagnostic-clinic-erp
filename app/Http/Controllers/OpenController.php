<?php

namespace App\Http\Controllers;

use App\Domain\Digits;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Org;
use App\Models\Report;
use App\Services\Paper;
use App\Services\PriceList;
use App\Services\Queue;
use App\Services\ReportDesk;
use App\Support\Brand;
use App\Support\Files;
use App\Support\StoreFonts;
use App\Support\Tenant;
use App\Support\Trail;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Pages without an account: the link of a patient, checking a paper, and the television. */
class OpenController extends Controller
{
    private const TRIES = 5;

    private function found(string $token): ?Bill
    {
        $bill = Bill::withoutGlobalScope('org')->where('link_hash', hash('sha256', $token))->first();

        return $bill !== null && ! $bill->practice && $bill->link_revoked_at === null && $bill->link_until?->isFuture() && $bill->link_failed < self::TRIES ? $bill : null;
    }

    /** @param Closure(Bill, Org): mixed $work */
    private function inside(string $token, Closure $work): mixed
    {
        $bill = $this->found($token);
        $org = $bill === null ? null : Org::find($bill->org_id);
        if ($org === null || ! $org->setting('link')) {
            return $this->page('open.closed', [], 404);
        }

        return Tenant::run($org, fn () => $work($bill, $org));
    }

    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view($view, $data, $status)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    public function link(Request $request, string $token): Response
    {
        return $this->inside($token, function (Bill $bill, Org $org) use ($request, $token) {
            if (! $this->opened($request, $bill)) {
                return $this->page('open.door', ['org' => $org, 'bill' => $bill, 'token' => $token, 'phone' => $bill->patient->phone !== null, 'left' => self::TRIES - $bill->link_failed]);
            }
            Trail::seen($bill, $bill->patient_id, 'link');

            return $this->page('open.reports', ['org' => $org, 'bill' => $bill->load(['patient', 'orders.test']), 'token' => $token, 'rows' => $this->rows($bill)]);
        });
    }

    /** The last four digits of the phone and the code of the receipt. Five wrong answers close the link. */
    public function open(Request $request, string $token): Response|RedirectResponse
    {
        return $this->inside($token, function (Bill $bill) use ($request, $token) {
            $phone = $bill->patient->phone;
            $right = hash_equals((string) $bill->receipt_code, Digits::en(trim((string) $request->input('code')))) && ($phone === null || hash_equals(substr($phone, -4), Digits::en(trim((string) $request->input('last4')))));
            if (! $right) {
                Bill::whereKey($bill->id)->increment('link_failed');

                return $bill->link_failed + 1 >= self::TRIES ? $this->page('open.closed', [], 404) : redirect()->route('patient.link', $token)->with('wrong', true);
            }
            $bill->link_failed > 0 && Bill::whereKey($bill->id)->update(['link_failed' => 0]);
            $request->session()->put("open_link.{$bill->id}", ['until' => now()->addMinutes(30)->timestamp, 'hash' => $bill->link_hash]);

            return redirect()->route('patient.link', $token);
        });
    }

    private function opened(Request $request, Bill $bill): bool
    {
        $pass = $request->session()->get("open_link.{$bill->id}");

        return $pass !== null && $pass['until'] > time() && hash_equals($bill->link_hash, $pass['hash']);
    }

    /** What the patient may read here: reports that are signed. A special test is only handed over at the desk, and is not named. */
    private function rows(Bill $bill): array
    {
        $reports = Report::where('bill_id', $bill->id)->whereIn('state', ['approved', 'signed', 'scanned', 'delivered'])->orderBy('id')->get()->keyBy('order_id');

        return $bill->orders->where('state', '!=', 'cancelled')->map(function ($o) use ($reports) {
            $r = $reports[$o->id] ?? null;
            $ready = $r !== null && self::readable($r);

            return $o->test->secret ? ['name' => 'বিশেষ পরীক্ষা', 'state' => 'desk', 'id' => null, 'rows' => []]
                : ['name' => $o->test->name, 'state' => $ready ? 'ready' : ($r !== null ? 'signing' : 'waiting'), 'id' => $ready ? $r->id : null, 'version' => $r?->version, 'rows' => $ready ? $r->snapshot['rows'] : []];
        })->values()->all();
    }

    /** Under the rule of a signature by hand only the scanned paper goes online. */
    private static function readable(Report $r): bool
    {
        return $r->scan_path !== null || ($r->snapshot['rule']['electronic'] ?? false);
    }

    public function file(Request $request, string $token, int $report): Response
    {
        return $this->inside($token, function (Bill $bill) use ($request, $report) {
            abort_unless($this->opened($request, $bill), 403);
            $report = Report::with('order.test')->where('bill_id', $bill->id)->whereIn('state', ['approved', 'signed', 'scanned', 'delivered'])->findOrFail($report);
            abort_if($report->order->test->secret || ! self::readable($report), 404);
            Trail::seen($report, $bill->patient_id, 'link');
            [$bytes, $type] = $report->scan_path !== null ? [Files::read($report->scan_path), Files::type($report->scan_path)] : [app(Paper::class)->reports(collect([$report]), true), 'application/pdf'];

            return response($bytes)->withHeaders(['Content-Type' => $type, 'Content-Disposition' => 'inline; filename="report-'.$report->no.'"', 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
        });
    }

    // ------------------------------------------------------------------ is this paper real?

    /** Whose centre, which number, which day, and whether it still counts. Never a result. */
    public function check(string $code): Response
    {
        $report = preg_match('/^[0-9a-f]{24}$/', $code) ? Report::withoutGlobalScope('org')->where('check_code', $code)->first() : null;
        if ($report === null) {
            return $this->page('open.check', ['r' => null], 404);
        }
        $org = Org::findOrFail($report->org_id);

        return Tenant::run($org, fn () => $this->page('open.check', ['r' => ['org' => $org->name, 'address' => $org->address, 'demo' => $org->is_demo, 'no' => $report->no, 'version' => $report->version, 'at' => $report->approved_at, 'state' => $report->state,
            'initials' => implode(' ', array_map(fn ($w) => mb_substr($w, 0, 1).'.', preg_split('/\s+/u', trim($report->snapshot['patient']['name'])))), 'intact' => ReportDesk::hash($report->snapshot) === $report->hash]]));
    }

    // ------------------------------------------------------------------ television

    /** @param Closure(Branch): mixed $work */
    private function television(string $key, Closure $work): mixed
    {
        [$id, $sign] = array_pad(explode('-', $key, 2), 2, '');
        $branch = ctype_digit($id) ? Branch::withoutGlobalScope('org')->find((int) $id) : null;
        abort_if($branch === null || ! hash_equals(self::tvKey($branch), $key), 404);

        return Tenant::run(Org::findOrFail($branch->org_id), fn () => $work($branch));
    }

    public static function tvKey(Branch $branch): string
    {
        return $branch->id.'-'.substr(hash_hmac('sha256', "tv\n{$branch->org_id}\n{$branch->id}\n".(Org::find($branch->org_id)->setting('tv_turn') ?? 0), config('app.key')), 0, 24);
    }

    public function tv(string $key): Response
    {
        return $this->television($key, fn (Branch $b) => $this->page('open.tv', ['org' => Tenant::org(), 'key' => $key, 'lines' => app(Queue::class)->board($b->id), 'sounds' => array_keys(Tenant::org()->setting('sounds') ?? [])]));
    }

    public function tvData(string $key): JsonResponse
    {
        return $this->television($key, fn (Branch $b) => response()->json(app(Queue::class)->board($b->id))->header('Cache-Control', 'no-store'));
    }

    public function sound(string $key, string $name): Response
    {
        return $this->television($key, fn () => response(Files::read(Tenant::org()->setting('sounds')[$name] ?? abort(404)))->withHeaders(['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'private, max-age=86400']));
    }

    public function fees(string $key): Response
    {
        return $this->television($key, fn (Branch $b) => $this->page('open.fees', ['org' => Tenant::org(), 'groups' => PriceList::board($b->id)]));
    }

    // ------------------------------------------------------------------ the look of the product

    /** An SVG opened by itself runs under a policy that allows nothing. */
    public function picture(string $name): Response
    {
        $f = Brand::file($name) ?? abort(404);

        return response($f['body'])->withHeaders(['Content-Type' => $f['type'], 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"]);
    }

    /** The built-in sign in any two colours. */
    public function mark(string $main, string $accent): Response
    {
        return response(strtr((string) file_get_contents(public_path('mark.svg')), [Brand::COLOURS['main'] => "#$main", Brand::COLOURS['accent'] => "#$accent"]))->withHeaders(['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    /** Puts the desk on the screen of a phone or computer with the name and icon that count now. */
    public function manifest(): JsonResponse
    {
        $b = Brand::now();
        $icon = $b['pictures']['icon'] ?? $b['pictures']['mark'];
        $png = $b['pictures']['app'] === null ? [] : [['src' => $b['pictures']['app'], 'sizes' => '512x512', 'type' => 'image/png']];

        return response()->json(['name' => $b['title'], 'short_name' => $b['name'], 'start_url' => url('/').'/', 'scope' => url('/').'/', 'display' => 'standalone', 'background_color' => $b['colours']['ground'], 'theme_color' => $b['colours']['main'],
            'icons' => [...$png, ['src' => $icon, 'sizes' => 'any', 'type' => str_ends_with($icon, '.png') ? 'image/png' : 'image/svg+xml']]])->withHeaders(['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    public function fonts(): Response
    {
        return response(StoreFonts::css())->withHeaders(['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
