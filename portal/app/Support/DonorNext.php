<?php

namespace App\Support;

use App\Models\DonorApplication as A;
use App\Models\User;
use Illuminate\Support\Collection;

/** One donor application as staff see it outside its own page: whether it needs them, what is next and by when. */
final class DonorNext
{
    /** Theirs: they lead it, are on the team, or are asked to join or to lead. */
    public static function mine(User $user): Collection
    {
        return config('gmu.external_grants') ? A::with(['call', 'people', 'files', 'lead:id,name'])->where('status', '!=', A::CLOSED)
            ->where(fn ($q) => $q->where('lead_id', $user->id)->orWhere('next_lead_id', $user->id)
                ->orWhereHas('people', fn ($p) => $p->where('user_id', $user->id)->whereIn('state', ['on', 'asked'])))->latest('id')->get() : collect();
    }

    /** @return array{needs: bool, words: string, more: string, button: ?string} */
    public static function of(A $a, User $user): array
    {
        $by = $a->due_on ? 'by ' . $a->due_on->format('j M Y') : '';
        if ($a->next_lead_id === $user->id) {
            return ['needs' => true, 'words' => 'Say whether you can lead it', 'more' => '', 'button' => 'Answer'];
        }
        if (! $a->includes($user)) {
            return ['needs' => true, 'words' => $a->lead->name . ' asks you to join', 'more' => $by, 'button' => 'Answer yes or no'];
        }
        $do = $a->lead_id !== $user->id ? null : [
            A::TEAM => ['Choose your team', 'Open your team'], A::DRAFT => [$a->missing() ? 'Add ' . $a->missing()[0] : 'Send your draft to GMU', 'Carry on with the draft'],
            A::ANSWERING => ['Answer the comments', 'Read the comments'], A::READY => ['Apply to the donor', 'Open it'], A::PART => ['Send NIMR’s part to GMU', 'Add NIMR’s part'],
        ][$a->status] ?? null;
        if ($do) {
            return ['needs' => true, 'words' => $do[0], 'more' => $by, 'button' => $do[1]];
        }

        return ['needs' => false, 'words' => match ($a->status) {
            A::TEAM => 'The lead is choosing the team', A::DRAFT => 'Write the draft with your team', A::ANSWERING => 'Your team answers the comments',
            A::READY => 'Ready for the lead to apply', A::APPLIED => 'With the donor since ' . $a->applied_at?->format('j M Y'), A::PART => 'The lead prepares NIMR’s part', default => $a->statusLabel(),
        }, 'more' => $a->status === A::APPLIED ? '' : $by, 'button' => null];
    }

    /** For x-work-card, on My grants. */
    public static function row(A $a, User $user): array
    {
        $next = self::of($a, $user);

        return ['part' => 'donor', 'call' => $a->funding_call_id, 'application' => null, 'title' => $a->name(), 'reference' => $a->reference(), 'under' => $a->isConsortium() ? 'Consortium, seen only by GMU' : ($a->donor_name ?: 'Donor funding'),
            'detail' => collect([$a->title ? $a->call_title : null, 'closes ' . $a->closes()->format('j M Y'), $a->lead_id !== $user->id ? 'led by ' . $a->lead->name : null])->filter()->implode(' · '),
            'hue' => 'tint-4', 'url' => route('donor.applications.show', $a), 'status' => $a->statusLabel(), 'tone' => $a->statusTone(), 'steps' => $a->steps(), 'step' => $a->step(),
            'done' => $a->status === A::APPLIED, 'over' => $a->status === A::APPLIED, 'needs' => $next['needs'], 'next' => [$next['words'], $next['more']],
            'button' => $next['button'], 'nextUrl' => route('donor.applications.show', $a)];
    }
}
