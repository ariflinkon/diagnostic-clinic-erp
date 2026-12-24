<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Services\Channels;
use App\Services\Overview;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The page of the owner: today, the time a report takes, quality, and income. */
class OverviewController extends Controller
{
    public function __construct(private readonly Overview $overview) {}

    public function today(): JsonResponse
    {
        return response()->json($this->overview->today());
    }

    /** The day in words, for the WhatsApp of the owner. The browser opens it; nothing is sent from here. */
    public function words(): JsonResponse
    {
        $org = Tenant::org();
        Channels::open($org, Channels::SHARE) && $org->setting('whatsapp_share') || throw new Refused('WhatsApp-এ শেয়ার বন্ধ আছে।', 'CLOSED', status: 403);

        return response()->json(['text' => $this->overview->words()]);
    }

    /** @return array{0: string, 1: string} */
    private function days(Request $request): array
    {
        $d = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        CarbonImmutable::parse($d['from'])->diffInDays(CarbonImmutable::parse($d['to'])) > 400 && throw new Refused('একবারে এক বছরের বেশি দেখা যায় না।', 'TOO_LONG');

        return [$d['from'], $d['to']];
    }

    public function times(Request $request): JsonResponse
    {
        return response()->json($this->overview->times(...$this->days($request)));
    }

    public function quality(): JsonResponse
    {
        return response()->json($this->overview->quality());
    }

    public function income(Request $request): JsonResponse
    {
        $by = $request->validate(['by' => 'required|in:test,dept,doctor,branch,hour'])['by'];

        return response()->json($this->overview->income(...[...$this->days($request), $by]));
    }
}
