<?php

namespace Database\Seeders;

use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\CallForm;
use Illuminate\Support\Carbon;

/**
 * A call to try the shortlist on: its concept notes are closed and every one is reviewed and marked,
 * three are shortlisted, three are not, and two are not picked: they go out as not shortlisted. Run it after
 * SeedGrantDemoSeeder, on demonstration data only:
 *
 *   php artisan db:seed --class=ShortlistDemoSeeder
 */
class ShortlistDemoSeeder extends SeedGrantDemoSeeder
{
    private const NOTES = [
        // Name, centre, title, how the two reviewers mark it, GMU's decision (null: not picked) and its note.
        ['Dr Agnes Mollel', 'Tanga Centre', 'Village boat transfers to improve emergency obstetric care in Pangani', ['strong', 'strong'], 'advance', 'Please show in the budget who pays for the boats after the study ends.'],
        ['Dr Hashim Kombo', 'Mwanza Centre', 'Pharmacy counselling to improve antimalarial completion in Ukerewe', ['strong', 'fair'], 'advance', null],
        ['Dr Lilian Mushi', 'Dodoma Centre', 'Youth peer educators to improve HIV testing in Bahi', ['strong', 'fair'], 'advance', null],
        ['Dr Rajabu Selemani', 'Amani Centre', 'School-based deworming records to improve coverage in Muheza', ['fair', 'fair'], null, null],
        ['Dr Faustina Kimario', 'Mbeya Medical Research Centre', 'Nurse-led wound clinics to shorten healing time in Mbeya', ['fair', 'strong'], null, null],
        ['Dr Omary Shabani', 'Tabora Centre', 'Mobile money refunds to improve clinic delivery in Urambo', ['fair', 'weak'], 'decline', 'The study does not say which implementation outcome it will measure.'],
        ['Dr Stella Ngowi', 'Tukuyu Centre', 'A new herbal syrup for childhood cough in Rungwe', ['weak', 'weak'], 'decline', null],
        ['Dr Idrissa Mwinyi', 'Muhimbili Centre', 'A national survey of diabetes in adults', ['weak', 'weak'], 'decline', null],
    ];

    public function run(Workflow $workflow): void
    {
        if (SeedCall::where('code', '2627HS')->exists()) {
            $this->command?->warn('The shortlist demo call is already there; nothing added.');

            return;
        }
        $this->workflow = $workflow;
        $this->gmu = User::where('email', 'coordinator@demo.nimr.or.tz')->first() ?? User::holding('coordinator')->where('is_active', true)->orderBy('id')->firstOrFail();
        $pair = User::where('is_reviewer', true)->where('is_active', true)->where('email', 'like', '%@demo.nimr.or.tz')->orderBy('id')->take(2)->get();

        $call = SeedCall::create([
            'title' => 'Health Systems Small Grant', 'code' => '2627HS', 'fiscal_year' => '2026/27',
            'summary' => 'Small studies on making everyday health services work better in districts.',
            'min_amount' => 2_000_000, 'max_amount' => 10_000_000, 'envelope' => 20_000_000, 'duration_months' => 12, 'equipment_cap_percent' => 20,
            'status' => 'open', 'concept_deadline' => now()->addDay()->toDateString(), 'proposal_deadline' => now()->addWeeks(6)->toDateString(), 'config' => CallForm::defaults(),
        ]);
        $call->forceFill(['opened_at' => now()->subWeeks(5)])->save();

        try {
            foreach (self::NOTES as $i => [$name, $centre, $title, $says, $decision, $note]) {
                Carbon::setTestNow(now()->startOfDay()->subDays(12)->addHours(9 + $i));
                $app = $workflow->start($this->person($name, 'hs.' . ($i + 1), 'pi', $centre, 1 + $i % 4), $call);
                $this->writeConcept($app, $title);
                $workflow->submitConcept($app->fresh());
                Carbon::setTestNow(now()->addDays(2));
                $workflow->screen($app->fresh(), $this->gmu, ['mentor' => true, 'pages' => true, 'scope' => true], 'eligible', null);
                $workflow->sendToReviewers($app->fresh(), ['A' => $pair[$i % 2]->id, 'B' => $pair[1 - $i % 2]->id], $this->gmu);
                Carbon::setTestNow(now()->addDay());
                $this->reviewAll($app, 2, $says);
                $this->markMentorship($app);
                Carbon::setTestNow(now()->addDay());
                if ($decision) {
                    $workflow->decide($app->fresh(), $this->gmu, $decision, $note);
                }
                Carbon::setTestNow();
            }
        } finally {
            Carbon::setTestNow();
        }
        $call->update(['concept_deadline' => now()->subDays(9)->toDateString()]);

        $this->command?->info('Shortlist demo call added: 2627HS, 8 concept notes, 2 not picked.');
    }
}
