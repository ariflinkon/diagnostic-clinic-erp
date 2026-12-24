<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Entry;
use App\Models\Member;
use App\Models\Patient;
use App\Models\User;
use App\Services\Overview;
use App\Services\ReportDesk;
use App\Support\Platform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Learning and help: F113 and F115. */
class LearnTest extends TestCase
{
    use RefreshDatabase;

    private function web(Member $m): static
    {
        return $this->flushSession()->actingAs(User::findOrFail($m->user_id));
    }

    public function test_a_practice_tube_goes_through_the_laboratory_and_into_no_figure(): void
    {
        $this->org();
        $tech = $this->member(['technologist']);
        $tube = $this->web($tech)->postJson('/api/practice', ['desk' => 'lab'])->assertCreated()->json();
        $bill = Bill::firstOrFail();
        $this->assertTrue($bill->practice);
        $this->assertSame('received', $bill->samples()->firstOrFail()->state);
        $this->assertTrue($this->web($tech)->getJson('/api/samples/'.$tube['barcode'])->assertOk()->json('practice'));
        $this->assertSame([0, 0], [Entry::count(), app(Overview::class)->today()['bills']]);

        // The next one uses the same invented patient, and nobody else's.
        $this->web($tech)->postJson('/api/practice', ['desk' => 'samples'])->assertCreated();
        $this->assertSame([2, 1], [Bill::count(), Patient::count()]);
        $this->assertSame('waiting', Bill::latest('id')->firstOrFail()->samples()->firstOrFail()->state);

        $this->web($this->member(['accountant']))->postJson('/api/practice', ['desk' => 'lab'])->assertForbidden();
    }

    public function test_the_paper_of_a_practice_report_says_so(): void
    {
        $this->org();
        $order = $this->verified($this->practice('hiv'), 'hiv', ['HIV' => 'Non-reactive']);
        $data = (new \ReflectionMethod(ReportDesk::class, 'snapshot'))->invoke(app(ReportDesk::class), $order);
        $this->assertTrue($data['practice']);
        $this->assertStringContainsString('NOT A REPORT', view('paper.report', ['r' => $data, 'small' => false, 'pictures' => [], 'names' => [], 'paper' => null])->render());
    }

    private function practice(string $code): Bill
    {
        $bill = $this->bill([$code], ['practice' => true]);
        $this->receive($bill);

        return $bill;
    }

    public function test_help_has_the_number_an_administrator_set_and_no_word_without_one(): void
    {
        $this->org();
        $owner = Member::firstOrFail();
        $this->web($owner)->get('/learn/reception')->assertInertia(fn (AssertableInertia $p) => $p->where('work.support', null));
        Platform::put('settings', ['support_phone' => '01000-000000']);
        $this->web($owner)->get('/learn/reception')->assertInertia(fn (AssertableInertia $p) => $p->where('work.support', '8801000000000'));
    }
}
