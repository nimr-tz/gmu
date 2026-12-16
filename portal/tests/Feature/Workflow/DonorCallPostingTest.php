<?php

namespace Tests\Feature\Workflow;

use App\Models\CallInterest;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\User;
use App\Support\CallDates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsGrantFixtures;
use Tests\TestCase;

/**
 * Posting a donor call and taking interest (the owner, 15-16 Dec 2026): GMU's own interest
 * deadline, a held call until its opening date, reminders 3, 2 and 1 days before, notices
 * when an open call changes, "lead it as PI" or "join a team", and the coordinator's
 * reason when more want to lead than there are places.
 */
class DonorCallPostingTest extends TestCase
{
    use RefreshDatabase, BuildsGrantFixtures;

    private User $planning;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-11 09:00')); // a Monday
        $this->planning = $this->user('planning_officer');
    }

    private function postCall(array $fields = []): FundingCall
    {
        $this->actingAs($this->planning)->post(route('calls.store'), $fields + [
            'title' => 'Vector control trials', 'donor_id' => $this->donor()->id, 'currency' => 'USD',
            'deadline' => '2027-04-21', 'interest_deadline' => '2027-01-18',
            'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return FundingCall::latest('id')->first();
    }

    private function told(User $user, string $type): int
    {
        return GmuNotification::where('user_id', $user->id)->where('type', $type)->count();
    }

    public function test_suggested_dates_share_the_time_in_order_with_spare_at_the_end(): void
    {
        $dates = CallDates::suggest('2027-01-11', '2027-04-21'); // 100 days

        $this->assertSame(array_keys(CallDates::STEPS), array_keys($dates));
        $sorted = $dates;
        sort($sorted);
        $this->assertSame(array_values($dates), $sorted, 'Steps run in order.');
        $this->assertSame('2027-01-16', $dates['interest_deadline']); // 5 days, more than 3 working days
        $this->assertSame('2027-04-11', $dates['dg_due']);            // 10 days spare
        $this->assertLessThanOrEqual('2027-04-21', $dates['dg_due']);

        // Short calls still give interest, the DRCP and the DG three working days each, or say there is too little time.
        $short = CallDates::suggest('2027-01-11', '2027-02-10');
        $this->assertGreaterThanOrEqual('2027-01-14', $short['interest_deadline']);
        $this->assertNull(CallDates::suggest('2027-01-11', '2027-01-20'));

        $this->actingAs($this->planning)->getJson(route('calls.suggest-dates', ['deadline' => '2027-04-21']))
            ->assertOk()->assertJsonPath('dates.dg_due', '2027-04-11');
        $this->actingAs($this->user('pi'))->getJson(route('calls.suggest-dates', ['deadline' => '2027-04-21']))->assertForbidden();
    }

    public function test_the_step_dates_must_run_in_order(): void
    {
        $this->actingAs($this->planning)->post(route('calls.store'), [
            'title' => 'Out of order', 'donor_id' => $this->donor()->id, 'currency' => 'USD',
            'deadline' => '2027-04-21', 'interest_deadline' => '2027-02-01', 'team_due' => '2027-01-20',
            'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
        ])->assertSessionHasErrors('team_due');

        $this->assertSame(0, FundingCall::count());
    }

    public function test_an_open_call_goes_to_staff_at_once(): void
    {
        $staff = $this->user('pi');
        $call = $this->postCall();

        $this->assertNotNull($call->announced_at);
        $this->assertSame(1, $this->told($staff, 'new_call'));
        $this->actingAs($staff)->get(route('calls.show', $call))->assertOk()->assertSee('Lead it as PI');
    }

    public function test_a_call_with_a_later_opening_date_is_held_until_that_day(): void
    {
        $staff = $this->user('pi');
        $call = $this->postCall(['open_date' => '2027-01-13', 'interest_deadline' => '2027-01-20']);

        $this->assertNull($call->announced_at);
        $this->assertSame(0, $this->told($staff, 'new_call'));
        $this->actingAs($staff)->get(route('calls.show', $call))->assertForbidden();
        $this->actingAs($staff)->get(route('calls.index'))->assertDontSee('Vector control trials');
        $this->actingAs($this->planning)->get(route('calls.show', $call))->assertOk()->assertSee('Held until 13 Jan 2027');

        $this->travelTo(Carbon::parse('2027-01-13 06:50'));
        $this->artisan('gmu:donor-call-notices')->assertSuccessful();
        $this->artisan('gmu:donor-call-notices')->assertSuccessful();

        $this->assertSame(1, $this->told($staff, 'new_call'), 'Told once, on the opening date.');
        $this->actingAs($staff)->get(route('calls.show', $call))->assertOk();
    }

    public function test_staff_not_yet_interested_are_reminded_3_2_and_1_days_before(): void
    {
        [$quiet, $keen] = [$this->user('pi'), $this->user('pi')];
        $call = $this->postCall(['interest_deadline' => '2027-01-18']);
        CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $keen->id, 'capacity' => 'lead', 'motivation' => str_repeat('fits ', 12), 'relevant_experience' => str_repeat('done ', 8), 'status' => 'pending']);

        foreach (['2027-01-14' => 0, '2027-01-15' => 1, '2027-01-16' => 2, '2027-01-17' => 3, '2027-01-18' => 3] as $day => $expected) {
            $this->travelTo(Carbon::parse($day . ' 06:50'));
            $this->artisan('gmu:donor-call-notices')->assertSuccessful();
            $this->artisan('gmu:donor-call-notices')->assertSuccessful(); // twice a day changes nothing
            $this->assertSame($expected, $this->told($quiet, 'call_interest_closing'), $day);
        }

        $this->assertSame(0, $this->told($keen, 'call_interest_closing'));
    }

    public function test_interest_closes_at_the_end_of_the_interest_deadline(): void
    {
        $staff = $this->user('pi');
        $call = $this->postCall(['interest_deadline' => '2027-01-18']);
        $interest = ['capacity' => 'lead', 'motivation' => str_repeat('This call fits my work. ', 4), 'relevant_experience' => str_repeat('Two studies. ', 4)];

        $this->travelTo(Carbon::parse('2027-01-18 23:30'));
        $this->actingAs($staff)->post(route('calls.interest', $call), $interest)->assertSessionHas('success');

        $this->travelTo(Carbon::parse('2027-01-19 00:10'));
        $this->actingAs($this->user('pi'))->post(route('calls.interest', $call), $interest)->assertForbidden();
        $this->actingAs($this->user('pi'))->get(route('calls.show', $call))->assertSee('Interest closed on 18 Jan 2027');
    }

    public function test_the_interest_deadline_can_be_extended_not_brought_forward_and_staff_are_told(): void
    {
        $staff = $this->user('pi');
        $call = $this->postCall(['interest_deadline' => '2027-01-18']);
        $fields = fn (array $change) => $change + [
            'title' => $call->title, 'donor_id' => $call->donor_id, 'currency' => 'USD', 'deadline' => '2027-04-21',
            'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
        ];

        $this->actingAs($this->planning)->put(route('calls.update', $call), $fields(['interest_deadline' => '2027-01-15']))->assertSessionHasErrors('interest_deadline');
        $this->assertSame(0, $this->told($staff, 'call_changed'));

        $this->actingAs($this->planning)->put(route('calls.update', $call), $fields(['interest_deadline' => '2027-01-25']))->assertSessionHasNoErrors();
        $this->assertSame('2027-01-25', $call->fresh()->interest_deadline->toDateString());
        $this->assertSame(1, $this->told($staff, 'call_changed'));
    }

    public function test_after_the_interest_deadline_only_those_interested_hear_of_changes(): void
    {
        [$keen, $other] = [$this->user('pi'), $this->user('pi')];
        $call = $this->postCall(['interest_deadline' => '2027-01-18']);
        CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $keen->id, 'capacity' => 'join', 'contributions' => ['lab'], 'motivation' => str_repeat('fits ', 12), 'relevant_experience' => str_repeat('done ', 8), 'status' => 'pending']);

        $this->travelTo(Carbon::parse('2027-01-20 10:00'));
        $this->actingAs($this->planning)->put(route('calls.update', $call), [
            'title' => $call->title, 'donor_id' => $call->donor_id, 'currency' => 'USD', 'deadline' => '2027-04-28',
            'interest_deadline' => '2027-01-18', 'initiation_type' => 'gmu_posted', 'status' => 'open', 'proposals_allowed' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->told($keen, 'call_changed'));
        $this->assertSame(0, $this->told($other, 'call_changed'));
    }

    public function test_joining_a_team_needs_what_they_would_bring_and_joiners_are_not_picked_as_pi(): void
    {
        $coordinator = $this->user('coordinator');
        $joiner = $this->user('pi');
        $call = $this->postCall();
        $why = ['motivation' => str_repeat('This call fits my work. ', 4), 'relevant_experience' => str_repeat('Two studies. ', 4)];

        $this->actingAs($joiner)->post(route('calls.interest', $call), $why)->assertSessionHasErrors('capacity');
        $this->actingAs($joiner)->post(route('calls.interest', $call), $why + ['capacity' => 'join'])->assertSessionHasErrors('contributions');
        $this->actingAs($joiner)->post(route('calls.interest', $call), $why + ['capacity' => 'join', 'contributions' => ['lab', 'field']])->assertSessionHas('success');
        $this->assertSame('Laboratory work, Field work', CallInterest::sole()->bringsText());

        $this->actingAs($coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$joiner->id]]);
        $this->assertSame('pending', CallInterest::sole()->status);
        $this->assertSame(0, $call->proposals()->count());
    }

    public function test_the_reason_for_a_contested_pick_is_kept_for_gmu_not_shown_to_staff(): void
    {
        $coordinator = $this->user('coordinator');
        [$a, $b] = [$this->user('pi'), $this->user('pi')];
        $call = $this->postCall();
        foreach ([$a, $b] as $u) {
            CallInterest::create(['funding_call_id' => $call->id, 'user_id' => $u->id, 'capacity' => 'lead', 'motivation' => str_repeat('fits ', 12), 'relevant_experience' => str_repeat('done ', 8), 'status' => 'pending']);
        }

        $this->actingAs($coordinator)->get(route('calls.show', $call))->assertSee('Why you chose them');
        $this->actingAs($coordinator)->post(route('calls.select-team', $call), ['selected_user_ids' => [$a->id], 'pick_reason' => 'Ran the pilot in Muheza.'])->assertSessionHas('success');

        $this->actingAs($coordinator)->get(route('calls.show', $call))->assertSee('Ran the pilot in Muheza.');
        $this->actingAs($a)->get(route('calls.show', $call))->assertDontSee('Ran the pilot in Muheza.');
        $this->actingAs($b)->get(route('calls.show', $call))->assertDontSee('Ran the pilot in Muheza.');
    }
}
