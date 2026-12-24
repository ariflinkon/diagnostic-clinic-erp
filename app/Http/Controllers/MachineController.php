<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\Org;
use App\Services\MachineDesk;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MachineController extends Controller
{
    /** A code from the settings, good once, becomes a key that stays on the computer beside the machine. */
    public function pair(Request $request): JsonResponse
    {
        $machine = Machine::withoutGlobalScope('org')->where('pairing_hash', hash('sha256', strtoupper(trim((string) $request->input('code')))))->where('pairing_until', '>', now())->first();
        if ($machine === null) {
            return response()->json(['message' => 'The code is wrong or older than ten minutes. Make a new one in the settings.'], 404);
        }
        $key = Str::random(64);
        Tenant::run(Org::findOrFail($machine->org_id), fn () => $machine->update(['connector_hash' => hash('sha256', $key), 'pairing_hash' => null, 'pairing_until' => null]));

        return response()->json(['key' => $key, 'machine' => $machine->name]);
    }

    public function results(Request $request): JsonResponse
    {
        $key = (string) $request->bearerToken();
        $machine = $key === '' ? null : Machine::withoutGlobalScope('org')->where('connector_hash', hash('sha256', $key))->where('active', true)->first();
        if ($machine === null) {
            return response()->json(['message' => 'This connector is not paired.'], 401);
        }
        $raw = base64_decode((string) $request->input('raw'), true);
        if ($raw === false || $raw === '' || strlen($raw) > 400_000) {
            return response()->json(['message' => 'The message is empty or too long.'], 422);
        }
        $taken = Tenant::run(Org::findOrFail($machine->org_id), fn () => app(MachineDesk::class)->take($machine, $raw));

        return response()->json(['new' => $taken['new']]);
    }

    public function version(): JsonResponse
    {
        $file = public_path('connector/version.json');

        return response()->json(is_file($file) ? json_decode(file_get_contents($file), true) : ['version' => null]);
    }
}
