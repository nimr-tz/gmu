<?php

namespace App\Support;

use App\Models\Award;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * How a donor funding notification shows in the portal and in its email: the page it
 * opens, what the button says, the reference and key facts, and why the person got it.
 * The email reuses the seed grant's email (Mail\SeedGrantNotice), so both parts of the
 * portal write to people the same way.
 */
final class DonorNotice
{
    public static function handles(?Model $related): bool
    {
        return $related instanceof Proposal || $related instanceof FundingCall
            || $related instanceof Award || $related instanceof Report || $related instanceof \App\Models\SharedCall
            || $related instanceof \App\Models\FinderRun;
    }

    public static function url(?Model $related): ?string
    {
        return match (true) {
            $related instanceof Proposal    => route('proposals.show', $related),
            $related instanceof FundingCall => route('calls.show', $related),
            $related instanceof Award       => route('awards.show', $related),
            $related instanceof Report      => route('reports.show', $related),
            // GMU acts on the shared-by-staff list; the sharer reads theirs on the share page.
            $related instanceof \App\Models\SharedCall => $related->funding_call_id ? route('calls.show', $related->funding_call_id)
                : ($related->status === 'new' ? route('calls.index') . '#shared' : route('shared-calls.create')),
            $related instanceof \App\Models\FinderRun => route('calls.index') . '#found',
            default                         => null,
        };
    }

    public static function button(?Model $related): string
    {
        return match (true) {
            $related instanceof Proposal    => 'Open the proposal',
            $related instanceof FundingCall => 'Read the call',
            $related instanceof Award       => 'Open the award',
            $related instanceof Report      => 'Open the report',
            $related instanceof \App\Models\SharedCall => $related->funding_call_id ? 'Read the call' : 'See the shared call',
            $related instanceof \App\Models\FinderRun => 'See the found calls',
            default                         => 'Open',
        };
    }

    public static function reference(?Model $related): string
    {
        return match (true) {
            $related instanceof Proposal    => $related->reference(),
            $related instanceof FundingCall => $related->reference(),
            $related instanceof Award       => $related->reference(),
            $related instanceof Report      => $related->award?->reference() ?? 'Report',
            default                         => 'NIMR Grants',
        };
    }

    /** @return array<int, array{0:string,1:string}> */
    public static function facts(?Model $related): array
    {
        if ($related instanceof Proposal) {
            return array_values(array_filter([
                ['Proposal', $related->title],
                $related->fundingCall?->donor ? ['Donor', $related->fundingCall->donor->name] : null,
                $related->fundingCall?->deadline ? ['Call deadline', $related->fundingCall->deadline->format('j M Y')] : null,
            ]));
        }

        if ($related instanceof \App\Models\FinderRun) {
            return [['Searched', $related->started_at->format('j M Y H:i')], ['Calls read', (string) $related->found], ['New for GMU', (string) $related->kept]];
        }

        if ($related instanceof \App\Models\SharedCall) {
            return [['Call', $related->title], ['Donor', $related->donor_name], ["Donor's deadline", $related->deadline->format('j M Y')], ['Shared by', $related->sharedBy?->name ?? '—']];
        }

        if ($related instanceof FundingCall) {
            return array_values(array_filter([
                $related->donor ? ['Donor', $related->donor->name] : null,
                $related->deadline ? ['Deadline', $related->deadline->format('j M Y') . ', end of day EAT'] : null,
            ]));
        }

        return [];
    }

    /** Why this person got it, for the email's footer. */
    public static function why(User $user, ?Model $related): string
    {
        if ($related instanceof Proposal) {
            return match (true) {
                $user->id === $related->lead_pi_id                        => 'You are receiving this as the lead PI on ' . $related->reference() . '.',
                $user->hasRole('coordinator')                             => 'You are receiving this as the GMU coordinator: every proposal passes through you.',
                $user->hasRole('planning_officer')                        => 'You are receiving this as GMU planning officer.',
                $user->hasAnyRole(['drcp', 'dg'])                         => $user->hasRole('dg') ? 'You are receiving this as the Director General.' : 'You are receiving this as the DRCP.',
                ($track = $related->trackFor($user)) !== null              => 'You are receiving this because GMU named you for its ' . strtolower($track->trackName()) . '.',
                default                                                   => 'You are receiving this as a member of the proposal team.',
            };
        }

        if ($related instanceof \App\Models\FinderRun) {
            return 'You are receiving this as GMU: the call finder searches for calls every week.';
        }

        if ($related instanceof \App\Models\SharedCall) {
            return $user->id === $related->shared_by ? 'You are receiving this because you shared this call with GMU.' : 'You are receiving this as GMU: staff share calls with you.';
        }

        return $related instanceof FundingCall ? 'You are receiving this as NIMR staff.' : 'You are receiving this because you take part in this grant.';
    }
}
