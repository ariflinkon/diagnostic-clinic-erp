<?php

namespace App\Http\Controllers;

use App\Domain\Phone;
use App\Exceptions\Refused;
use App\Models\Doctor;
use App\Models\Org;
use App\Models\Serial;
use App\Services\Access;
use App\Services\DoctorDesk;
use App\Services\PatientDesk;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** The page where a patient takes a serial. It never says whether a phone number is known here. */
class SerialController extends Controller
{
    public static function key(Org $org): string
    {
        return $org->id.'-'.substr(hash_hmac('sha256', "serial\n{$org->id}", config('app.key')), 0, 20);
    }

    /** @param Closure(Org): mixed $work */
    private function inside(string $key, Closure $work): mixed
    {
        $org = Org::find((int) $key);
        abort_if($org === null || ! hash_equals(self::key($org), $key), 404);

        return Tenant::run($org, fn () => $work($org));
    }

    private function out(string $view, array $data, int $status = 200): Response
    {
        return response()->view($view, $data, $status)->withHeaders(['X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    public function page(string $key): Response
    {
        return $this->inside($key, function (Org $org) use ($key) {
            $desk = app(DoctorDesk::class);
            $doctors = Doctor::with('member')->where('active', true)->where('online', true)->get()->map(function (Doctor $d) use ($desk) {
                $days = [];
                for ($i = 0; $i < 14 && count($days) < 6; $i++) {
                    $day = CarbonImmutable::now()->addDays($i)->format('Y-m-d');
                    $on = $desk->day($d, $day);
                    $on['open'] && ($i > 0 || $on['to'] > now()->format('H:i')) && $days[$day] = $on;
                }

                return ['id' => $d->id, 'name' => $d->member->name, 'degrees' => $d->member->degrees, 'speciality' => $d->speciality, 'fee' => $d->fee_new, 'days' => $days];
            });

            return $this->out('open.serial', ['org' => $org, 'key' => $key, 'doctors' => $doctors]);
        });
    }

    public function book(Request $request, string $key): RedirectResponse
    {
        return $this->inside($key, function (Org $org) use ($request, $key) {
            $data = $request->validate(['doctor' => 'required|integer', 'day' => 'required|date_format:Y-m-d', 'name' => 'required|string|max:80', 'phone' => 'required|string|max:20', 'age' => 'nullable|string|max:8', 'uuid' => 'required|uuid']);
            $back = fn (string $why) => redirect()->route('serial.page', $key)->withInput()->with('wrong', $why);
            $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
            try {
                Access::mustBeOpen($org);
                $phone = Phone::normal($data['phone']) ?? throw new Refused('ফোন নম্বরটি ১১ সংখ্যার নয়।', 'PHONE');
                $doctor = Doctor::where('online', true)->where('active', true)->findOrFail($data['doctor']);
                Serial::where('via', 'online')->where('day', '>=', now()->format('Y-m-d'))->whereIn('state', ['taken'])->whereHas('patient', fn ($q) => $q->where('phone_hash', \App\Support\Search::phone($phone)))->count() < 3 || throw new Refused('এই ফোন থেকে আর সিরিয়াল নেওয়া যাবে না। কাউন্টারে ফোন করুন।', 'MANY');
                $patients = app(PatientDesk::class);
                $patient = $patients->alike($data['name'], $phone)->first() ?? $patients->create(['name' => $data['name'], 'phone' => $phone, 'age' => $data['age'] ?? null, 'new_for_sure' => true]);
                app(DoctorDesk::class)->book($doctor, $patient, ['uuid' => $data['uuid'], 'day' => $data['day'], 'via' => 'online', 'link_hash' => hash('sha256', $token)]);
            } catch (Refused $e) {
                return $back($e->reason === 'AGAIN' ? 'এই নাম ও ফোনে সেদিনের সিরিয়াল আগেই নেওয়া আছে।' : $e->getMessage());
            }

            return redirect()->route('serial.mine', $token);
        });
    }

    /** @param Closure(Serial, Org): mixed $work */
    private function own(string $token, Closure $work): mixed
    {
        $serial = Serial::withoutGlobalScope('org')->where('link_hash', hash('sha256', $token))->first();
        abort_if($serial === null || $serial->day->lt(now()->subDays(1)->startOfDay()), 404);
        $org = Org::findOrFail($serial->org_id);

        return Tenant::run($org, fn () => $work($serial->load('doctor.member'), $org));
    }

    public function mine(string $token): Response
    {
        return $this->own($token, function (Serial $s, Org $org) use ($token) {
            $line = app(DoctorDesk::class)->line($s->doctor, $s->day->format('Y-m-d'));

            return $this->out('open.serial-mine', ['org' => $org, 's' => $s, 'token' => $token, 'now' => $line->firstWhere('state', 'inside')?->no, 'expected' => $line->firstWhere('id', $s->id)?->getAttribute('expected')]);
        });
    }

    public function cancel(string $token): RedirectResponse
    {
        return $this->own($token, function (Serial $s) use ($token) {
            $s->state === 'taken' && $s->bill_id === null && app(DoctorDesk::class)->step($s, 'cancelled');

            return redirect()->route('serial.mine', $token);
        });
    }
}
