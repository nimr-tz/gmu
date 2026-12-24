<?php

namespace App\Models\Seed;

use App\Models\User;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** One screening GMU recorded, kept for good: the audit trail of screening. */
class SeedScreening extends Model
{
    use LogsActivity;

    public const RESULTS = ['eligible' => 'eligible', 'return' => 'returned for correction', 'ineligible' => 'not eligible'];

    /**
     * GMU's judgements, in short words for the history. The first three are
     * asked today; the rest are the ticks of screenings recorded before the
     * portal checked eligibility itself, kept so old records still read.
     */
    public const CHECKS = [
        'mentor'   => 'mentor',
        'pages'    => 'within the page limit',
        'scope'    => 'fits the call',
        'staff'    => 'NIMR staff',
        'service'  => 'years at NIMR',
        'prior'    => 'earlier grants disclosed',
        'complete' => 'sections complete',
        'budget'   => 'budget range',
    ];

    protected $fillable = ['submitted_at', 'result', 'checks', 'reasons', 'sections', 'note', 'screened_by'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'checks' => 'array', 'reasons' => 'array', 'sections' => 'array'];
    }

    public function application()
    {
        return $this->belongsTo(SeedApplication::class, 'seed_application_id');
    }

    public function screener()
    {
        return $this->belongsTo(User::class, 'screened_by');
    }

    /** The checks GMU left unticked, in short words. */
    public function unticked(): array
    {
        return collect($this->checks ?? [])->reject(fn ($ok) => (bool) $ok)
            ->keys()->map(fn ($key) => self::CHECKS[$key] ?? $key)->values()->all();
    }

    /** The sections GMU asked to have corrected, in the call document's words ("A · Applicant and mentor"). */
    public function sectionLabels(): array
    {
        $options = self::sectionOptions($this->application->call->form());

        return collect($this->sections ?? [])->map(fn ($key) => $options[$key] ?? $key)->values()->all();
    }

    /**
     * The parts of a concept note GMU can send back, lettered as the call
     * document letters them: A, the questions of B by number, C, D and E.
     *
     * @return array<string,string>
     */
    public static function sectionOptions(\App\Support\CallForm $form): array
    {
        $options = ['A' => 'A · Applicant and mentor'];
        foreach ($form->sections('concept') as [$heading]) {
            if (preg_match('/^(\d+)\.\s*(.+)$/u', $heading, $m)) {
                $options['B' . $m[1]] = 'B' . $m[1] . ' · ' . $m[2];
            } elseif (preg_match('/^([A-Z])\.\s*(.+)$/u', $heading, $m)) {
                $options[$m[1]] = $m[1] . ' · ' . \Illuminate\Support\Str::ucfirst($m[2]);
            }
        }
        $options['D'] = 'D · Budget';
        $options['E'] = 'E · Declaration';

        return $options;
    }

    public function auditLabel(): string
    {
        return 'Internal grant screening for ' . ($this->application?->reference ?? '#' . $this->seed_application_id);
    }
}
