<?php

namespace App\Support;

use App\Models\Seed\SeedCall;

/** The words a new message can start from. GMU changes them as it likes before sending. */
class EmailStarts
{
    /** Bring people in: the portal only knows someone once they have signed in with NREIMS. */
    public static function invitation(): array
    {
        $nreims = config('services.nreims.base_url');

        return [
            'subject' => 'You are invited to NIMR Grants',
            'body'    => "The Grants Management Unit now runs NIMR's grants online, in one portal called NIMR Grants. Calls, applications, reviews and decisions are all there.\n\n"
                . "To get in:\n"
                . "- Open NIMR Grants with the button below and press \"Sign in with NREIMS\".\n"
                . "- Use the NREIMS account that has this email address, so that GMU can recognise you.\n"
                . "- The first time, confirm your post, your centre and your date of first appointment.\n\n"
                . 'If you do not have a NREIMS account yet, create one first' . ($nreims ? ' at ' . $nreims : '') . ", then come back to NIMR Grants.\n\n"
                . 'Once you have signed in, GMU can send you calls and updates in the portal as well as by email.',
            'button_label' => 'Open NIMR Grants',
            'button_url'   => route('login'),
        ];
    }

    /** Tell people a seed grant call is open. */
    public static function call(SeedCall $call): array
    {
        $closes = $call->concept_deadline?->format('j M Y');

        return [
            'subject' => 'Open for applications: ' . $call->title,
            'body'    => 'The ' . $call->title . ' is open.' . ($closes ? ' Concept notes close on ' . $closes . ', at the end of the day (East Africa Time).' : '')
                . "\n\nAwards are between " . SeedGrant::tzs($call->min_amount) . ' and ' . SeedGrant::tzs($call->max_amount) . ".\n\n"
                . 'Read the call and apply in NIMR Grants. Sign in with the NREIMS account that has this email address.',
            'button_label' => 'Read the call',
            'button_url'   => route('seed.calls.show', $call),
        ];
    }

    /** The calls worth announcing. */
    public static function calls()
    {
        return SeedCall::where('status', 'open')->latest('id')->get()->filter(fn (SeedCall $c) => $c->acceptingConceptNotes())->values();
    }
}
