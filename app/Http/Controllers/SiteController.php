<?php

namespace App\Http\Controllers;

use App\Exceptions\Refused;
use App\Models\Org;
use App\Models\User;
use App\Services\OrgSetup;
use App\Support\Brand;
use App\Support\StoreFonts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What the website asks this tool. Every call is signed (docs/online-tools.md there). */
class SiteController extends Controller
{
    /** Whether the customer has everything before their plan or trial starts, and else the questions, which the website shows. */
    public function setup(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $org = $this->own($user);
        $member = $org === null && $user->memberships()->isNotEmpty();
        if ($org !== null || ($member && $request->input('access') === null)) {
            return response()->json(['ready' => true]);
        }
        $en = $request->input('locale') === 'en';

        return response()->json(['ready' => false, 'member' => $member, 'fields' => [
            ['name' => 'company', 'type' => 'text', 'label' => $en ? 'Name of the centre' : 'প্রতিষ্ঠানের নাম', 'max' => 120, 'hint' => $en ? 'As it stands on reports and bills. You can change it later.' : 'রিপোর্ট ও রসিদে যেভাবে ছাপা হবে। পরে বদলানো যাবে।'],
            ['name' => 'kind', 'type' => 'choice', 'label' => $en ? 'What kind of centre is it?' : 'কী ধরনের প্রতিষ্ঠান?', 'value' => 'diagnostic', 'options' => $en ? ['diagnostic' => 'Diagnostic centre', 'lab' => 'Laboratory only', 'chamber' => 'Doctor\'s chamber', 'both' => 'Diagnostic centre and clinic', 'clinic' => 'Clinic only']
                : ['diagnostic' => 'ডায়াগনস্টিক সেন্টার', 'lab' => 'শুধু ল্যাব', 'chamber' => 'ডাক্তারের চেম্বার', 'both' => 'ডায়াগনস্টিক ও ক্লিনিক', 'clinic' => 'শুধু ক্লিনিক']],
        ]]);
    }

    /** Saves the answers. The website sends the same ones again when it missed the reply. */
    public function save(Request $request): JsonResponse
    {
        $user = $this->user($request);
        if ($this->own($user) === null) {
            $a = $request->validate(['answers.company' => 'required|string|min:2|max:120', 'answers.kind' => 'required|in:'.implode(',', Org::KINDS)])['answers'];
            app(OrgSetup::class)->create($user, trim($a['company']), $a['kind']);
        }

        return response()->json(['ok' => true]);
    }

    /** Somebody bought, renewed or was stopped: ask for the plan when it is needed next. */
    public function changed(Request $request): JsonResponse
    {
        Org::whereHas('owner', fn ($q) => $q->where('hub_id', (int) $request->input('user')))->update(['access_at' => null]);

        return response()->json(['ok' => true]);
    }

    /** They signed out of the website, so they are signed out here too. */
    public function leave(Request $request): JsonResponse
    {
        $id = User::where('hub_id', (int) $request->input('user'))->value('id');
        $id !== null && DB::table(config('session.table'))->where('user_id', $id)->delete();

        return response()->json(['ok' => true]);
    }

    public function fonts(Request $request): JsonResponse
    {
        StoreFonts::take($request->all());

        return response()->json(['ok' => true]);
    }

    /** The product's own name and look, for the page where a customer chooses a plan. */
    public function face(): JsonResponse
    {
        $b = Brand::now();

        return response()->json(['name' => $b['name'], 'name_en' => $b['name_en'], 'pictures' => $b['pictures'], 'colours' => Brand::COLOURS]);
    }

    private function own(User $user): ?Org
    {
        return Org::where('owner_id', $user->id)->where('is_demo', false)->first();
    }

    private function user(Request $request): User
    {
        $p = $request->validate(['user.id' => 'required|integer|min:1', 'user.name' => 'nullable|string|max:255', 'user.email' => 'nullable|string|max:255'])['user'];
        blank($p['name'] ?? null) && throw new Refused('Your account has no name.', 'NAME');

        return User::updateOrCreate(['hub_id' => $p['id']], ['name' => $p['name'], 'email' => $p['email'] ?? null, 'locale' => $request->input('user.locale') === 'en' ? 'en' : 'bn', 'two_factor' => $request->boolean('user.two_factor')]);
    }
}
