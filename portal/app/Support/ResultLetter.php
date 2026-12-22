<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use Illuminate\Support\Collection;

/**
 * What an applicant reads when GMU releases the concept note results, in the email and in the portal.
 * Polite, warm and professional, never emotional (the owner, 22 Dec 2026): thanks, the result, that the
 * selection was very tight (in every no, whatever the numbers), the comments, and apply again. Comments and
 * a note from GMU are mentioned only when there are any. No scores, no ranks, no promise of a next call's date.
 */
final class ResultLetter
{
    /** How both letters end, under the button. */
    public const CLOSING = "With warm regards,\nGrants Management Unit\nNational Institute for Medical Research";

    /**
     * @param  string  $due  the full proposal's deadline, as words
     * @param  array{0: int, 1: int}|null  $counts  how many were shortlisted, of how many reviewed (Shortlist::counts)
     * @return array{0: string, 1: list<string>}  the headline, and the letter's paragraphs
     */
    public static function for(SeedApplication $a, string $choice, ?string $note, string $due, ?array $counts = null): array
    {
        $call = $a->call;
        $comments = self::hasComments($a);
        $title = '“' . $a->title . '”';
        $fromGmu = filled($note) ? 'A note from GMU: ' . trim($note) : null;
        $email = config('gmu.contact_email');
        [$in, $of] = $counts ?? [0, 0];

        if ($choice === 'advance') {
            $documents = self::documents($a);

            return ['Congratulations, you are shortlisted: ' . $a->reference, self::clean([
                'Congratulations! We are pleased to tell you that your concept note, ' . $title . ', has been shortlisted in the ' . $call->title . '.',
                $in > 0 && $in < $of ? 'Two reviewers read and marked each concept note. Of the ' . $of . ' they read, yours is ' . ($in === 1 ? 'the one' : 'one of the ' . $in) . ' going forward.' : null,
                'We now invite you to write the full proposal. Please submit it in the portal by the end of ' . $due . ', East Africa Time, with ' . collect(['a detailed budget'])->concat($documents)->join(', ', ' and ') . '.',
                'You can start today. The portal keeps your draft, so you can come back to it as often as you need.' . ($documents->isNotEmpty() ? ' Documents can take time to collect, so please ask for them early.' : ''),
                $comments ? 'The reviewers left comments on your concept note. Please read them before you start: they can help you write a stronger full proposal.' : null,
                $fromGmu,
                'Full proposals are reviewed and scored before the final decision, so being shortlisted is not yet an award. If anything is unclear while you write, ask us at ' . $email . '. We look forward to reading your proposal.',
            ])];
        }

        return ['The result of your concept note: ' . $a->reference, self::clean([
            'Thank you for applying to the ' . $call->title . ', and for the work you put into ' . $title . '.',
            'Unfortunately, your concept note was not shortlisted, so we are not able to invite you to write a full proposal in this call. The selection was very tight.',
            $comments ? 'The reviewers left comments on your concept note. Please read them: they can help you develop the idea further.' : null,
            $fromGmu,
            'We encourage you to apply again when a new call opens. Calls that are open to you are on the Calls page in the portal.',
            'If you have a question about this result, write to us at ' . $email . '.',
        ])];
    }

    /** The reviewers wrote something for the applicant on the latest concept round. */
    public static function hasComments(SeedApplication $a): bool
    {
        return (bool) $a->latestRound('concept')?->reviews->contains(fn ($review) => $review->isSubmitted() && filled($review->comments));
    }

    /** What this call asks for with the full proposal: "your mentor commitment letter", "your CV". */
    private static function documents(SeedApplication $a): Collection
    {
        return collect($a->call->form()->documents())->filter(fn ($doc) => $doc[1])->map(fn ($doc) => 'your ' . self::lower($doc[0]))->values();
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
