<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes, LogsActivity;

    /** Roles that make up the GMU itself, as opposed to the researchers it serves. */
    public const GMU_STAFF = ['coordinator', 'planning_officer', 'finance_officer', 'legal_officer', 'secretary', 'drcp', 'dg'];

    /** Roles that lead or contribute to research. */
    public const RESEARCH_ROLES = ['pi', 'research_scientist'];

    /** Which review track each role owns in the internal review workflow. */
    public const REVIEW_TRACKS = [
        'research_scientist' => 'technical',
        'legal_officer'      => 'compliance',
        'finance_officer'    => 'budget',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name', 'email', 'password', 'role_id', 'phone', 'department', 'research_center',
        'is_active', 'is_reviewer', 'must_change_password', 'starts_as',
        'designation', 'employment_type', 'first_appointment_date',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Lead applicants must have served at NIMR for less than this many years. */
    public const MAX_SERVICE_YEARS_FOR_SEED_GRANT = 5;

    public const EMPLOYMENT_TYPES = ['permanent' => 'Permanent', 'contract' => 'Contract'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_reviewer' => 'boolean',
            'reviewer_agreed_at' => 'datetime',
            'must_change_password' => 'boolean',
            'first_appointment_date' => 'date',
            'profile_completed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** Account changes — role, activation, credentials — are audit-relevant (finding M16). */
    protected function auditableFields(): array
    {
        return ['name', 'email', 'role_id', 'phone', 'department', 'research_center', 'is_active', 'is_reviewer', 'reviewer_agreed_at',
            'designation', 'employment_type', 'first_appointment_date', 'nreims_id'];
    }

    /** Signed in through NREIMS at least once. */
    public function isNreimsLinked(): bool
    {
        return $this->nreims_id !== null;
    }

    /** The reset email in the owner's "Email" design (only local-password accounts get one). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\AdminPasswordReset($token));
    }

    /** NREIMS accounts confirm their post on first sign-in; local accounts are set up by GMU. */
    public function needsProfileCompletion(): bool
    {
        return $this->isNreimsLinked() && $this->profile_completed_at === null;
    }

    /** Whole years and months since first appointment, or null if not given. */
    public function serviceLength(): ?array
    {
        if (! $this->first_appointment_date) {
            return null;
        }
        $diff = $this->first_appointment_date->diff(now());

        return ['years' => $diff->y, 'months' => $diff->m];
    }

    /** Under the seed grant's default service limit for leading an application. */
    public function withinSeedGrantServiceLimit(): ?bool
    {
        return $this->withinServiceLimit(self::MAX_SERVICE_YEARS_FOR_SEED_GRANT);
    }

    /** Has served at NIMR for fewer than this many years; null when the appointment date is not recorded. */
    public function withinServiceLimit(int $years): ?bool
    {
        if (! $this->first_appointment_date) {
            return null;
        }

        return $this->first_appointment_date->copy()->addYears($years)->isFuture();
    }

    public function auditLabel(): string
    {
        return 'User: ' . ($this->name ?? '#' . $this->getKey()) . ' <' . $this->email . '>';
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    /** Roles held besides the main one (role_id). */
    public function otherRoles()
    {
        return $this->belongsToMany(Role::class);
    }

    /** The role they work in on this request, when they hold several (App\Support\RoleSwitch). */
    private ?string $workingAs = null;

    /** @var \Illuminate\Support\Collection<int, Role>|null */
    private $held = null;

    /** Every role they hold, in the portal's order. Reviewer is not one of these: it is is_reviewer. */
    public function heldRoles(): \Illuminate\Support\Collection
    {
        if ($this->workingAs !== null && $this->held) {
            return $this->held; // `role` is the one in hand now, not the main one
        }

        return $this->otherRoles->concat([$this->role])->filter()->unique('id')
            ->sortBy(fn (Role $r) => \App\Support\RoleLook::order($r->name))->values();
    }

    /** Work in one of their roles: until the request ends they may do only what it may. */
    public function workAs(Role $role): void
    {
        $this->held = $this->heldRoles();
        $this->workingAs = $role->name;
        $this->setRelation('role', $role);
    }

    /** The roles that sign proposals off, by level. The levels check each other, so one person is only ever at one (the owner, 22 Dec 2026). */
    public const SIGN_OFF = ['coordinator' => 'gmu', 'planning_officer' => 'gmu', 'drcp' => 'drcp', 'dg' => 'dg'];

    public const SIGN_OFF_RULE = 'GMU, the DRCP and the Director General check each other, so one person cannot hold roles in more than one of them.';

    /** Whether these roles, by name, would let one person sign the same proposal off at two levels. */
    public static function signsOffTwice(iterable $names): bool
    {
        return collect($names)->map(fn ($name) => self::SIGN_OFF[$name] ?? null)->filter()->unique()->count() > 1;
    }

    /** Give them exactly these roles. The main one stays if they still hold it. */
    public function giveRoles(\Illuminate\Support\Collection $roles): void
    {
        if (self::signsOffTwice($roles->pluck('name'))) {
            throw new \DomainException(self::SIGN_OFF_RULE);
        }

        $names = fn ($held) => $held->map(fn (Role $r) => \App\Support\RoleLook::label($r->name, $r->display_name))->implode(', ') ?: 'No role';
        $before = $names($this->heldRoles());

        $roles = $roles->sortBy(fn (Role $r) => \App\Support\RoleLook::order($r->name))->values();
        $main = $roles->firstWhere('id', $this->role_id) ?? $roles->first();
        $this->role_id = $main?->id;
        if (! $roles->contains('name', $this->starts_as) && $this->starts_as !== \App\Support\RoleSwitch::REVIEWER) {
            $this->starts_as = null;
        }
        $this->saveQuietly();
        $this->otherRoles()->sync($roles->pluck('id')->reject(fn ($id) => $id === $main?->id)->all());
        $this->unsetRelation('role')->unsetRelation('otherRoles');

        // One line in the audit register for the whole change, in words.
        if ($before !== ($after = $names($roles))) {
            $this->writeLog('updated', ['roles' => $before], ['roles' => $after]);
        }
    }

    /** People holding any of these roles, as their main role or besides it. */
    public function scopeHolding($query, string|array $names)
    {
        $named = fn ($q) => $q->whereIn('name', (array) $names);

        return $query->where(fn ($q) => $q->whereHas('role', $named)->orWhereHas('otherRoles', $named));
    }

    /** The role in hand, for the person using the portal; for anyone else, any role they hold. */
    public function hasRole(string $role): bool
    {
        return $this->hasAnyRole([$role]);
    }

    public function hasAnyRole(array $roles): bool
    {
        return $this->workingAs !== null
            ? in_array($this->workingAs, $roles, true)
            : $this->heldRoles()->contains(fn (Role $r) => in_array($r->name, $roles, true));
    }

    public function isCoordinator(): bool { return $this->hasRole('coordinator'); }

    /** The System administrator: in charge of accounts and roles, with no part in grant work. */
    public function isSystemAdmin(): bool { return $this->hasRole(Role::ADMIN); }

    /** Holds nothing but System administrator, so takes no part in grants at all. */
    public function isOnlySystemAdmin(): bool
    {
        return $this->heldRoles()->pluck('name')->all() === [Role::ADMIN];
    }

    /** Opens People and roles and the audit register: the System administrator, and the Coordinator for GMU's own people. */
    public function managesPeople(): bool { return $this->hasAnyRole([Role::ADMIN, 'coordinator']); }
    public function isPI(): bool { return $this->hasRole('pi'); }
    public function isFinanceOfficer(): bool { return $this->hasRole('finance_officer'); }
    public function isLegalOfficer(): bool { return $this->hasRole('legal_officer'); }
    public function isPlanningOfficer(): bool { return $this->hasRole('planning_officer'); }
    public function isResearchScientist(): bool { return $this->hasRole('research_scientist'); }
    public function isSecretary(): bool { return $this->hasRole('secretary'); }

    /** Works for the GMU (any officer role). */
    public function isGmuStaff(): bool
    {
        return $this->hasAnyRole(self::GMU_STAFF);
    }

    /** Leads or contributes to research rather than administering grants. */
    public function isResearcher(): bool
    {
        return $this->hasAnyRole(self::RESEARCH_ROLES);
    }

    /** The review track this user owns, or null if they review nothing. */
    public function reviewTrack(): ?string
    {
        return self::REVIEW_TRACKS[$this->role?->name] ?? null;
    }

    public function proposals()
    {
        return $this->hasMany(Proposal::class, 'lead_pi_id');
    }

    public function assignedProposals()
    {
        return $this->hasMany(Proposal::class, 'assigned_officer_id');
    }

    public function callInterests()
    {
        return $this->hasMany(CallInterest::class);
    }

    public function proposalReviews()
    {
        return $this->hasMany(ProposalReview::class, 'reviewer_id');
    }

    public function notifications()
    {
        return $this->hasMany(GmuNotification::class);
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->whereNull('read_at')->count();
    }

    public function researcherProfile()
    {
        return $this->hasOne(ResearcherProfile::class);
    }

    public function fcoiDisclosures()
    {
        return $this->hasMany(FcoiDisclosure::class);
    }
}
