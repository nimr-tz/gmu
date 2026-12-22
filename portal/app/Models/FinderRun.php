<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One list of found calls, from the daily search or a file someone uploaded (requested_by): the calls still to check, how many were kept, and which were
 * left out and why. Its status is waiting, running, done or failed.
 */
class FinderRun extends Model
{
    /** One call takes at most a few minutes: a run that has not moved for this long was cut short. */
    public const QUIET_MINUTES = 10;

    protected $fillable = ['started_at', 'finished_at', 'status', 'requested_by', 'calls', 'found', 'kept', 'filtered', 'error'];

    protected $casts = [
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
        'calls'       => 'array',
        'filtered'    => 'array',
    ];

    public function foundCalls() { return $this->hasMany(FoundCall::class); }
    public function requestedBy() { return $this->belongsTo(User::class, 'requested_by'); }

    /** Waiting to be checked, or being checked now. */
    public function scopeUnderWay(Builder $query): void
    {
        $query->whereIn('status', ['waiting', 'running']);
    }

    /** Free to check: waiting, or cut short on the way. */
    public function scopeFree(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('status', 'waiting')
            ->orWhere(fn ($r) => $r->where('status', 'running')->where('updated_at', '<', now()->subMinutes(self::QUIET_MINUTES))));
    }

    /** Takes the run for this process alone; false when another has it or it is finished. */
    public function claim(): bool
    {
        $mine = static::whereKey($this->id)->free()->update(['status' => 'running', 'updated_at' => now()]) === 1;
        $this->refresh();

        return $mine;
    }
}
