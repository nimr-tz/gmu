<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone GMU can write to, known by their email address. Most have never been in the portal: NREIMS
 * only tells us who a person is once they sign in. When they do, user_id ties the two together
 * (App\Services\Email\AddressBook::sync).
 */
class EmailContact extends Model
{
    protected $fillable = ['email', 'name', 'centre', 'user_id', 'opted_out_at', 'added_by'];

    protected $casts = ['opted_out_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lists()
    {
        return $this->belongsToMany(EmailList::class);
    }

    public function signedIn(): bool
    {
        return $this->user?->last_login_at !== null;
    }

    /** What to call them: their portal name, or the one GMU gave; null when nobody knows it. */
    public function displayName(): ?string
    {
        return $this->user?->name ?? $this->name;
    }

    public function centreName(): ?string
    {
        return $this->user?->research_center ?: $this->centre;
    }

    /** Leaves out people whose portal account is deactivated. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->where('is_active', true)));
    }

    /** Those GMU may email. */
    public function scopeReachable(Builder $query): Builder
    {
        return $query->current()->whereNull('opted_out_at');
    }

    public function scopeNotSignedIn(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->whereNull('last_login_at')));
    }

    public function scopeHasSignedIn(Builder $query): Builder
    {
        return $query->whereHas('user', fn ($u) => $u->whereNotNull('last_login_at'));
    }
}
