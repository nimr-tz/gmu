<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One weekly search by the call finder: what it found, what the portal filtered out and why. */
class FinderRun extends Model
{
    protected $fillable = ['started_at', 'finished_at', 'status', 'searches', 'found', 'kept', 'filtered', 'error', 'input_tokens', 'output_tokens'];

    protected $casts = [
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
        'filtered'    => 'array',
    ];

    public function foundCalls() { return $this->hasMany(FoundCall::class); }
}
