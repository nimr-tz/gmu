<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone GMU can write to, in the portal or not, known by their email address. user_id ties the
 * entry to a portal account, when there is one (App\Services\Email\AddressBook::sync).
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
}
