<?php

namespace Database\Seeders;

use App\Models\CallTip;
use App\Models\Donor;
use App\Models\DonorApplication as A;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\RegularCall;
use App\Models\Role;
use App\Models\User;
use App\Services\DonorFunding\Applying;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

/**
 * Donor applications at every stage, to try "I'm applying" on (24 Dec 2026). Each one is played
 * through App\Services\DonorFunding\Applying on the days it would have happened, so the dates and
 * messages are the real ones. Run it after DemoDataSeeder, on a demo database only:
 *   php artisan db:seed --class=DonorApplyingDemoSeeder
 * Its own people use @demo.nimr.or.tz and the password "demo-password".
 */
class DonorApplyingDemoSeeder extends Seeder
{
    private Applying $does;

    private CarbonImmutable $today;

    /** @var array<string, User> */
    private array $who = [];

    public function run(Applying $applying): void
    {
        Mail::fake();
        $this->does = $applying;
        $this->today = CarbonImmutable::today()->setTime(10, 0);
        $this->people();

        $vaccines = $this->fund('Cold chain and vaccine delivery in rural districts', 'The Global Fund', 'Vaccines', 70, 5, 850000, 'USD', 2);
        $malaria = $this->fund('New tools against malaria vectors', 'National Institutes of Health', 'Malaria', 65, 22, 1200000, 'USD', null);
        $lab = $this->fund('Stronger laboratories for epidemic alert', 'Wellcome Trust', 'Laboratories', 50, 42, 640000, 'GBP', null);
        $tb = $this->fund('Shorter treatment for drug-resistant TB', 'European & Developing Countries Clinical Trials Partnership', 'Tuberculosis', 41, 62, 900000, 'EUR', 3);
        $mothers = $this->fund('Healthier pregnancies: anaemia and high blood pressure', 'Bill & Melinda Gates Foundation', 'Maternal health', 16, 72, 750000, 'USD', 3);
        $climate = $this->fund('Climate change and dengue in coastal towns', 'Wellcome Trust', 'Climate and health', 38, 6, 500000, 'GBP', 1);
        $young = $this->fund('Keeping young people with HIV in care', 'Bill & Melinda Gates Foundation', 'HIV', 9, 90, 600000, 'USD', null);

        // Choosing a team, with people to choose from; staff can still offer.
        $a = $this->start('fatuma', $vaccines, 3, needs: ['needs' => '1 biostatistician and 1 field coordinator', 'time' => 'About 2 days a week', 'reply_by' => $this->today->addDays(5)->toDateString()]);
        $this->at(2, fn () => $this->does->offer($a, $this->who['juma'], 'I ran the data for two cold chain studies in Dodoma, and I can start in January.'));
        $this->at(1, fn () => $this->does->offer($a, $this->who['asha'], 'Field coordinator for eight years, with teams in Kigoma and Rukwa.'));

        // Writing the draft: one document still to add.
        $b = $this->start('zawadi', $malaria, 20, ['juma', 'peter']);
        $this->at(14, fn () => $this->does->startDraft($b->refresh()));
        $this->at(6, function () use ($b) {
            $this->does->upload($b, $b->lead, 'proposal', $this->pdf('Proposal'));
            $this->does->upload($b->refresh(), $b->lead, 'cvs', $this->pdf('CVs of the team'));
            $b->update(['title' => 'Attractive sugar baits against outdoor biting in Kagera', 'amount' => 410000, 'years' => 3]);
        });

        // With GMU: reviewers to choose.
        $this->toGmu($this->start('halima', $lab, 40, ['peter']), 1, 'Same-day cholera testing in lake zone laboratories', 380000, 2);
        // With the reviewers: the scientist has it, the finance officer has it.
        $c = $this->toReview($this->start('juma', $lab, 41, ['asha']), 3, 'A shared alert system for ten regional laboratories', 295000, 3);
        // Both have commented: GMU passes the comments on.
        $d = $this->toReview($this->start('asha', $malaria, 21, ['halima']), 5, 'House screening and malaria in under-fives in Tanga', 520000, 3);
        $this->comment($d, 1);
        // The lead answers the comments.
        $e = $this->toReview($this->start('baraka', $tb, 58, ['halima']), 14, 'Six months instead of eighteen: treatment for resistant TB at Kibong’oto', 870000, 4);
        $this->comment($e, 5);
        $this->at(2, fn () => $this->does->passOnComments($e->refresh(), 'Both reviewers liked the question. Please look at the sample size first.'));
        // Every comment answered: GMU checks.
        $f = $this->toReview($this->start('peter', $tb, 60, ['asha']), 20, 'Finding resistant TB early in mining communities', 640000, 3);
        $this->answered($f, 1);
        // Two for one call at the DRCP.
        $g = $this->toReview($this->start('halima', $mothers, 70, ['asha', 'juma']), 34, 'Iron by injection for anaemia late in pregnancy', 480000, 3);
        $this->answered($g, 6);
        $this->at(3, fn () => $this->does->sendUp($g->refresh()));
        $h = $this->toReview($this->start('emmanuel', $mothers, 68, ['peter']), 33, 'Home blood pressure checks after birth in Mwanza', 350000, 2);
        $this->answered($h, 5);
        $this->at(2, fn () => $this->does->sendUp($h->refresh()));
        // At the Director General.
        $i = $this->toReview($this->start('juma', $young, 88, ['fatuma']), 45, 'Peer supporters for young people starting HIV treatment', 420000, 3);
        $this->answered($i, 18);
        $this->at(14, fn () => $this->does->sendUp($i->refresh()));
        $this->at(6, fn () => $this->does->approve($i->refresh(), $this->who['drcp'], 'drcp'));
        // Approved: the signed letter to add.
        $j = $this->approved($this->start('emmanuel', $young, 88, ['halima']), 'School holidays and missed HIV medicines', 280000, 2, 1);
        // Everything handed over: the lead can apply.
        $k = $this->approved($this->start('zawadi', $young, 87, ['peter']), 'Text reminders and home delivery for adolescents with HIV', 365000, 3, 4);
        $this->at(2, function () use ($k) {
            $this->does->upload($k->refresh(), $this->who['gmu'], 'letter', $this->pdf('Signed letter of support'));
            $this->does->handOut($k->refresh());
        });

        // Two want to lead, and the donor accepts one.
        $this->start('asha', $climate, 4, ['peter']);
        $this->start('emmanuel', $climate, 2, needs: ['needs' => '1 entomologist', 'time' => 'About 1 day a week', 'reply_by' => $this->today->addDays(4)->toDateString()]);

        // In a consortium: only GMU sees it. One waits for GMU, one still looks for a person.
        CarbonImmutable::setTestNow($this->today->subDays(8));
        $m = $this->does->consortium($this->who['scientist'], ['call_title' => 'Regional network on antimicrobial resistance', 'consortium_lead' => 'Makerere University', 'nimr_part' => 'NIMR tests samples from four hospitals and trains twelve laboratory staff.', 'closes_on' => $this->today->addDays(25)->toDateString()]);
        $this->at(1, function () use ($m) {
            $this->does->upload($m, $m->lead, 'work', $this->pdf('What NIMR will do'));
            $this->does->upload($m->refresh(), $m->lead, 'nimr_budget', $this->pdf('NIMR budget'));
            $this->does->sendPart($m->refresh());
        });
        CarbonImmutable::setTestNow($this->today->subDays(2));
        $this->does->consortium($this->who['baraka'], ['call_title' => 'Better use of digital X-ray', 'consortium_lead' => 'University of Nairobi', 'nimr_part' => 'NIMR reads the X-rays from three districts.', 'closes_on' => $this->today->addDays(44)->toDateString()],
            request: ['needs' => '1 radiographer', 'topic' => 'Reading chest X-rays', 'time' => 'About 1 day a week', 'reply_by' => $this->today->addDays(9)->toDateString()]);

        // Calls colleagues saw.
        CarbonImmutable::setTestNow($this->today->subDay());
        $this->does->tell($this->who['fatuma'], 'https://www.example.org/funding/neglected-tropical-diseases-2027');
        CarbonImmutable::setTestNow($this->today->subDays(9));
        $tip = $this->does->tell($this->who['zawadi'], 'https://www.example.com/grants/small-equipment');
        $this->at(7, fn () => $this->does->answerTip($tip, $this->who['gmu'], null, 'The donor only accepts universities, so NIMR cannot apply this time.'));

        CarbonImmutable::setTestNow();
        foreach ([['Research project grants', 'National Institutes of Health', [2, 6, 10]], ['Clinical trials in sub-Saharan Africa', 'European & Developing Countries Clinical Trials Partnership', [3]], ['Career development fellowships', 'Wellcome Trust', [4, 11]], ['Small grants for outbreak response', 'The Global Fund', null], ['Travel and training grants', 'Wellcome Trust', null]] as [$title, $donor, $months]) {
            RegularCall::firstOrCreate(['title' => $title], ['donor_name' => $donor, 'months' => $months]);
        }
        RegularCall::first()->watchers()->syncWithoutDetaching([$this->who['fatuma']->id]);
        GmuNotification::where('type', 'like', 'donor\_%')->where('created_at', '<', $this->today->subDays(3))->update(['read_at' => now()]);
        $this->command?->info(A::count() . ' donor applications added, one or more at every stage.');
    }

    private function people(): void
    {
        foreach (['fatuma' => 'f.mchome', 'baraka' => 'b.ngowi', 'zawadi' => 'z.lyimo', 'scientist' => 'scientist', 'finance' => 'finance', 'gmu' => 'coordinator', 'drcp' => 'drcp', 'dg' => 'dg'] as $key => $handle) {
            $this->who[$key] = User::where('email', $handle . '@nimr.or.tz')->firstOrFail();
        }
        foreach (['juma' => ['Dr Juma Kileo', 'Dodoma Centre'], 'asha' => ['Dr Asha Mrema', 'Tanga Centre'], 'peter' => ['Dr Peter Sanga', 'Mbeya Centre'], 'halima' => ['Dr Halima Othman', 'Mwanza Centre'], 'emmanuel' => ['Dr Emmanuel Lukumay', 'Muhimbili Centre'], 'rose' => ['Dr Rose Temba', 'Tabora Centre']] as $key => [$name, $centre]) {
            $this->who[$key] = User::firstOrCreate(['email' => $key . '@demo.nimr.or.tz'], ['name' => $name, 'password' => 'demo-password', 'is_active' => true, 'research_center' => $centre, 'role_id' => Role::where('name', 'pi')->value('id')]);
        }
    }

    private function fund(string $title, string $donor, string $theme, int $closesIn, int $opened, int $money, string $currency, ?int $allowed): FundingCall
    {
        CarbonImmutable::setTestNow($this->today->subDays($opened));
        $call = FundingCall::create(['title' => $title, 'donor_id' => Donor::where('name', $donor)->value('id'), 'posted_by' => $this->who['gmu']->id, 'theme' => $theme, 'estimated_budget' => $money, 'currency' => $currency, 'applications_allowed' => $allowed,
            'description' => 'The donor funds research that can change practice within three to five years, led from the country where it is done. ' . $theme . ' is the focus of this round.', 'eligibility' => 'Research institutions in sub-Saharan Africa. The lead must have a PhD and at least five years of research.',
            'link' => 'https://www.example.org/calls/' . \Illuminate\Support\Str::slug($title), 'open_date' => today(), 'deadline' => $this->today->addDays($closesIn)->toDateString(), 'initiation_type' => 'gmu_posted', 'status' => 'open']);

        return $call->load('donor');
    }

    /** Do something as it would have happened that many days ago. */
    private function at(int $daysAgo, callable $do): void
    {
        CarbonImmutable::setTestNow($this->today->subDays($daysAgo));
        $do();
        CarbonImmutable::setTestNow();
    }

    private function start(string $lead, FundingCall $call, int $daysAgo, array $team = [], ?array $needs = null): A
    {
        CarbonImmutable::setTestNow($this->today->subDays($daysAgo));
        $a = $this->does->lead($this->who[$lead], $call, null, array_map(fn ($key) => $this->who[$key]->id, $team), $needs ? $needs + ['topic' => $call->title] : null);
        $a->people()->where('state', 'asked')->get()->each(fn ($p) => $this->does->answerAsk($p, true));
        CarbonImmutable::setTestNow();

        return $a->refresh();
    }

    private function toGmu(A $a, int $daysAgo, string $title, int $amount, int $years): A
    {
        $began = (int) $a->started_on->diffInDays($this->today);
        $this->at(max($daysAgo, $began - 5), fn () => $this->does->startDraft($a));
        $this->at($daysAgo, function () use ($a, $title, $amount, $years) {
            $a->update(['title' => $title, 'amount' => $amount, 'years' => $years]);
            foreach (A::FILES as $kind => $name) {
                $this->does->upload($a->refresh(), $a->lead, $kind, $this->pdf($name));
            }
            $this->does->sendDraft($a->refresh());
        });

        return $a->refresh();
    }

    private function toReview(A $a, int $daysAgo, string $title, int $amount, int $years): A
    {
        $this->toGmu($a, $daysAgo + 1, $title, $amount, $years);
        $this->at($daysAgo, fn () => $this->does->sendToReviewers($a->refresh(), ['science' => $this->who['scientist'], 'budget' => $this->who['finance']]));

        return $a->refresh();
    }

    private function comment(A $a, int $daysAgo): void
    {
        $this->at($daysAgo, function () use ($a) {
            foreach ($a->refresh()->reviews as $review) {
                $this->does->saveComments($review, $review->kind === 'science'
                    ? ['Say how the sample size was worked out. The number of sites looks small for the main question.', 'The timeline leaves one month for ethics approval. Three is more realistic.', 'Section 4 needs one paragraph on how the results will reach the district teams.']
                    : ['Transport is budgeted for two vehicles, but the plan describes three teams.', 'Add NIMR’s overhead as its own line.']);
                $this->does->sendComments($review->refresh());
            }
        });
    }

    /** Comments in, passed on, answered and sent back with a new version, that many days ago. */
    private function answered(A $a, int $daysAgo): void
    {
        $this->comment($a, $daysAgo + 8);
        $this->at($daysAgo + 7, fn () => $this->does->passOnComments($a->refresh(), null));
        $this->at($daysAgo, function () use ($a) {
            $a = $a->refresh()->load('reviews.comments');
            $said = ['We added a sample size table on page 6, and two more sites.', 'The timeline now gives ethics approval three months.', 'A new paragraph in section 4 explains the district meetings.', 'We corrected this line in the new budget.', 'It now has its own line.'];
            $this->does->saveAnswers($a, $a->comments()->values()->mapWithKeys(fn ($c, $i) => [$c->id => $said[($c->review->kind === 'budget' ? 3 : 0) + $c->position]])->all());
            foreach (['proposal', 'budget'] as $kind) {
                $this->does->upload($a->refresh(), $a->lead, $kind, $this->pdf(A::FILES[$kind] . ' version 2'));
            }
            $this->does->sendAnswers($a->refresh());
        });
    }

    private function approved(A $a, string $title, int $amount, int $years, int $daysAgo): A
    {
        $this->toReview($a, $daysAgo + 40, $title, $amount, $years);
        $this->answered($a, $daysAgo + 14);
        $this->at($daysAgo + 10, fn () => $this->does->sendUp($a->refresh()));
        $this->at($daysAgo + 5, fn () => $this->does->approve($a->refresh(), $this->who['drcp'], 'drcp'));
        $this->at($daysAgo, fn () => $this->does->approve($a->refresh(), $this->who['dg'], 'dg'));

        return $a->refresh();
    }

    /** A one-page PDF that opens, saying what it stands for. */
    private function pdf(string $title): UploadedFile
    {
        $text = 'BT /F1 22 Tf 72 740 Td (' . $title . ') Tj /F1 12 Tf 0 -28 Td (Sample document for trying the portal.) Tj ET';
        $parts = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($text) . " >>\nstream\n{$text}\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $at = [];
        foreach ($parts as $i => $part) {
            $at[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n{$part}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n" . implode('', array_map(fn ($n) => sprintf("%010d 00000 n \n", $n), $at)) . "trailer << /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return UploadedFile::fake()->createWithContent($title . '.pdf', $pdf);
    }
}
