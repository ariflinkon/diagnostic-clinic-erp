<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Org;
use App\Models\User;
use App\Services\Pins;
use App\Support\Files;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Section 13. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    /** Reached without an account, and nothing else ever is. */
    private const OPEN = ['r/{token}', 'r/{token}/{report}', 'v/{code}', 'tv/{key}', 'tv/{key}/now', 'tv/{key}/sound/{name}', 'fees/{key}', 's/{key}', 'q/{token}', 'login', 'sso', 'join/{token}', 'brand/fonts.css', 'brand/{name}', 'mark/{main}-{accent}.svg', 'app.webmanifest', 'demo/{role?}', 'machine/pair', 'machine/results', 'machine/version', 'up'];

    public function test_every_address_wants_a_member_unless_it_is_on_the_short_list(): void
    {
        $this->org();
        $seen = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (in_array($uri, self::OPEN, true) || str_starts_with($uri, 'site/') || str_starts_with($uri, 'storage/') || str_starts_with($uri, '_')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $address = preg_replace_callback('/\\{(\w+)\??\}/', fn ($m) => explode('|', $route->wheres[$m[1]] ?? '1')[0] === ($route->wheres[$m[1]] ?? '1') ? '1' : explode('|', $route->wheres[$m[1]])[0], $uri);
                $status = $this->flushSession()->json($method, '/'.$address)->status();
                $this->assertContains($status, [302, 401, 403], "$method $uri answered $status to somebody unknown");
                $seen++;
            }
        }
        $this->assertGreaterThan(150, $seen);
    }

    public function test_the_doors_of_the_demonstration_and_of_the_tools_of_makers_are_shut(): void
    {
        $this->org();
        config(['clinic.demo_login' => false]);
        $this->get('/demo/owner')->assertNotFound();
        $this->assertFalse(app()->environment('production') && Route::has('inertia.devtools'));
    }

    public function test_the_open_demonstration_shows_only_invented_centres_and_is_never_emptied_beside_a_real_one(): void
    {
        $real = $this->org();
        config(['clinic.demo_login' => true, 'clinic.hub.secret' => null]);
        $this->get('/demo/owner')->assertNotFound();
        $this->artisan('clinic:demo')->expectsOutputToContain('Nothing was done')->assertFailed();
        $this->assertTrue(Org::whereKey($real->id)->exists());

        $demo = $this->org('diagnostic', 'ডেমো');
        $demo->update(['is_demo' => true]);
        $member = Member::firstOrFail();
        Pins::set($member, '975310');
        $this->get('/login')->assertRedirect(route('demo'));
        $this->get('/demo/owner')->assertRedirect(route('home'));
        Pins::check($member->fresh(), DemoSeeder::PIN);
        $this->get('/desk/owner')->assertInertia(fn (AssertableInertia $p) => $p->where('work.org.id', $demo->id)->where('work.org.walk', DemoSeeder::PIN));
        config(['clinic.demo_login' => false]);
        $this->get('/desk/owner')->assertInertia(fn (AssertableInertia $p) => $p->where('work.org.walk', null));
        $this->artisan('clinic:demo')->assertFailed();
    }

    public function test_pages_run_only_their_own_scripts(): void
    {
        $this->org();
        $page = $this->actingAs(User::findOrFail(Member::firstOrFail()->user_id))->get('/desk/owner')->assertOk();
        $policy = (string) $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertDoesNotMatchRegularExpression('/script-src[^;]*unsafe/', $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $nonce);
        preg_match_all('/<script(?![^>]*type="application\/json")([^>]*)>/', (string) $page->getContent(), $scripts);
        $this->assertNotSame([], $scripts[1]);
        foreach ($scripts[1] as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce[1].'"', $tag);
        }
        $this->assertSame('SAMEORIGIN', $page->headers->get('X-Frame-Options'));
    }

    public function test_a_file_is_taken_for_what_it_is_and_lies_encrypted_outside_the_public_folder(): void
    {
        Storage::fake(config('clinic.disk'));
        $this->org();
        $this->refused('FILE_TYPE', fn () => Files::keep(UploadedFile::fake()->createWithContent('paper.pdf', '<?php echo 1;'), 'papers'));
        $this->refused('FILE_TYPE', fn () => Files::keep(UploadedFile::fake()->createWithContent('photo.jpg', '<svg onload="x()"/>'), 'papers'));
        $path = Files::keep(UploadedFile::fake()->image('photo.png', 40, 40), 'papers');
        $this->assertStringNotContainsString('PNG', (string) Storage::disk(config('clinic.disk'))->get($path));
        $this->assertStringContainsString('PNG', Files::read($path));
        $this->assertStringStartsNotWith(public_path(), Storage::disk('local')->path($path));
    }

    public function test_a_fault_leaves_no_patient_in_the_log(): void
    {
        $this->org();
        $text = '';
        Log::listen(function ($m) use (&$text) {
            $text .= $m->message.print_r(array_map(fn ($c) => $c instanceof \Throwable ? $c->getMessage().$c->getTraceAsString() : $c, $m->context), true);
        });
        $fail = function (string $name, string $phone) {
            throw new \RuntimeException('It broke');
        };
        try {
            $fail('রহিমা বেগম', '01712345678');
        } catch (\RuntimeException $e) {
            report($e);
        }
        $this->assertStringContainsString('It broke', $text);
        $this->assertStringNotContainsString('01712345678', $text);
        $this->assertStringNotContainsString('রহিমা', $text);
    }

    public function test_a_locked_counter_shows_no_paper_and_no_answer(): void
    {
        $this->org();
        $this->actingAs(User::findOrFail(Member::firstOrFail()->user_id))->withSession(['locked' => true]);
        $this->getJson('/api/bills')->assertStatus(423);
        $this->get('/api/bills/1/receipt')->assertStatus(423);
        $this->post('/api/bills')->assertStatus(423);
        $this->get('/desk/owner')->assertOk();
    }
}
