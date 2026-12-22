<?php

namespace App\Support;

/**
 * The roles in words: their names, order and groups, what each may do, and a person's initials.
 * Each role's colour and mark are in components/role-mark and role-chip. Role names come from the
 * roles table (the applicant role, key "pi", shows as Staff).
 */
class RoleLook
{
    /** Every role, in the order the portal lists them, and the group each belongs to on the role cards. */
    public const GROUPS = [
        'Research'       => ['pi', 'research_scientist'],
        'GMU office'     => ['coordinator', 'planning_officer', 'finance_officer', 'legal_officer', 'secretary'],
        'Approval'       => ['drcp', 'dg'],
        'Administration' => ['admin'],
    ];

    public static function order(?string $role): int
    {
        $at = array_search($role, array_merge(...array_values(self::GROUPS)), true);

        return $at === false ? 99 : $at;
    }

    /** The role in a few words: on its card, and in the role switcher. */
    public static function about(?string $role): string
    {
        return match ($role) {
            'admin'              => 'Accounts and roles',
            'coordinator'        => 'Runs the calls and decisions',
            'planning_officer'   => 'Runs the calls with the Coordinator',
            'finance_officer'    => 'Budgets and spending on donor awards',
            'legal_officer'      => 'Contracts and compliance on donor awards',
            'secretary'          => 'Office support on donor awards',
            'drcp'               => 'Clears proposals for the Director General',
            'dg'                 => 'Gives the final approval',
            'pi'                 => 'Applies for grants and leads projects',
            'research_scientist' => 'Applies, and checks the science of donor proposals',
            'reviewer'           => 'Marks the applications GMU sends',
            default              => 'Their own pages',
        };
    }

    /** The role's name as the design shows it: "DRCP" rather than its full title. */
    public static function label(?string $role, ?string $displayName): string
    {
        return $role === 'drcp' ? 'DRCP' : ($displayName ?? 'No role');
    }

    public static function isApprover(?string $role): bool
    {
        return in_array($role, ['drcp', 'dg'], true);
    }

    /** @return string[] */
    public static function abilities(?string $role): array
    {
        return match ($role) {
            'admin'              => ['Adds people and gives out every role, the Coordinator\'s included', 'Reads the audit register', 'Takes no part in calls, reviews or decisions'],
            'coordinator'        => ['Runs every call: screening, reviewers, decisions and agreements', 'GMU sign-off on recommended proposals', 'Adds people and sets their roles, except System administrator', 'Reads the audit register'],
            'planning_officer'   => ['Runs every call: screening, reviewers, decisions and agreements', 'GMU sign-off on recommended proposals'],
            'drcp'               => ['Clears recommended proposals for the Director General'],
            'dg'                 => ['Final approval of recommended proposals, with or without conditions'],
            'pi'                 => ['Applies to open calls as lead applicant', 'Reviews concept notes and proposals when GMU assigns them'],
            'research_scientist' => ['Applies to open calls as lead applicant', 'Reviews concept notes and proposals when GMU assigns them', 'Checks the science of donor proposals'],
            'finance_officer'    => ['Checks proposal budgets before the Coordinator signs off', 'Follows budgets, spending and financial reports on awards'],
            'legal_officer'      => ['Checks contracts and agreements with donors', 'Follows compliance on awards'],
            'secretary'          => ['Helps the office with donor proposals and awards'],
            'reviewer'           => ['Marks the concept notes and proposals GMU sends them', 'Reads each concept note without the applicant’s name', 'Never reviews in a call they have applied to'],
            null, ''             => ['Nothing yet: an account without a role sees no grant data'],
            default              => ['Reviews when GMU assigns them'],
        };
    }

    public static function initials(string $name): string
    {
        return mb_strtoupper(collect(explode(' ', preg_replace('/^(Dr|Prof|Mr|Ms|Mrs|Miss)\.?\s+/i', '', $name)))
            ->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }

    /** An avatar's tint, fixed per person. */
    public static function avatar(int $id): string
    {
        return ['bg-blue-50 text-ok-ink', 'bg-violet-50 text-violet-700', 'bg-sky-100 text-sky-700', 'bg-pink-100 text-pink-700', 'bg-warn-soft text-warn-ink'][$id % 5];
    }
}
