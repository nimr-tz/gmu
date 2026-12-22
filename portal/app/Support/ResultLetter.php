<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;

/**
 * What an applicant reads when GMU releases the concept note results, in the email and in the
 * portal: congratulations with the full proposal's deadline, or a plain, kind no. The words follow
 * what there is to read: the reviewers' comments, a note from GMU, both or neither.
 */
final class ResultLetter
{
    /**
     * @param  string  $due  the full proposal's deadline, as words
     * @return array{0: string, 1: list<string>}  the headline, and the letter's paragraphs
     */
    public static function for(SeedApplication $a, string $choice, ?string $note, string $due): array
    {
        $call = $a->call;
        $comments = self::hasComments($a);
        $title = '“' . $a->title . '”';
        $fromGmu = filled($note) ? 'A note from GMU: ' . trim($note) : null;

        if ($choice === 'advance') {
            return ['Congratulations, you are shortlisted: ' . $a->reference, self::clean([
                'We are pleased to tell you that your concept note, ' . $title . ', has been shortlisted in the ' . $call->title . '.',
                'You are now invited to write the full proposal. Submit it in the portal by the end of ' . $due . ', East Africa Time' . self::with($a) . '. You can start today, and the portal keeps your draft.',
                $fromGmu,
                $comments ? 'The reviewers left comments on your concept note. Read them before you start, and take them into account in the full proposal.' : null,
                'Being shortlisted does not guarantee an award. Full proposals are reviewed and scored before a final decision is made.',
            ])];
        }

        return ['The result of your concept note: ' . $a->reference, self::clean([
            'Thank you for applying to the ' . $call->title . ', and for the work you put into ' . $title . '.',
            'Unfortunately, your concept note was not shortlisted, so you will not be invited to write a full proposal in this call.',
            $fromGmu,
            $comments
                ? 'The reviewers left comments on your concept note. We hope they help you to develop the idea further.'
                : 'If you would like to know more about this decision, write to GMU at ' . config('gmu.contact_email') . '.',
            'You are welcome to apply again. Calls that are open to you are on the Calls page in the portal.',
        ])];
    }

    /** The reviewers wrote something for the applicant on the latest concept round. */
    public static function hasComments(SeedApplication $a): bool
    {
        return (bool) $a->latestRound('concept')?->reviews->contains(fn ($review) => $review->isSubmitted() && filled($review->comments));
    }

    /** ", with a detailed budget, the mentor commitment letter and …": what this call asks for. */
    private static function with(SeedApplication $a): string
    {
        $asked = collect($a->call->form()->documents())->filter(fn ($doc) => $doc[1])->map(fn ($doc) => 'your ' . self::lower($doc[0]))->values();

        return ', with ' . collect(['a detailed budget'])->concat($asked)->join(', ', ' and ');
    }

    /** Lower case at the start, unless it is an abbreviation (CV). */
    private static function lower(string $label): string
    {
        $label = str_replace('Applicant ', '', $label);

        return preg_match('/^\p{Lu}{2}/u', $label) ? $label : lcfirst($label);
    }

    private static function clean(array $paragraphs): array
    {
        return array_values(array_filter($paragraphs));
    }
}
