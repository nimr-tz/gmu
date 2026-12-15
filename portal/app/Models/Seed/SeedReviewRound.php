<?php

namespace App\Models\Seed;

use App\Models\User;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class SeedReviewRound extends Model
{
    use LogsActivity;

    public const DECISIONS = ['revise' => 'Revise', 'advance' => 'Advance', 'decline' => 'Decline'];

    protected $fillable = ['stage', 'number', 'due_at', 'decision', 'decision_note', 'response_due_at',
        'decided_by', 'decided_at', 'response', 'responded_at', 'snapshot'];

    protected function casts(): array
    {
        return ['due_at' => 'date', 'response_due_at' => 'date', 'decided_at' => 'datetime', 'responded_at' => 'datetime', 'snapshot' => 'array'];
    }

    public function application()
    {
        return $this->belongsTo(SeedApplication::class, 'seed_application_id');
    }

    public function reviews()
    {
        return $this->hasMany(SeedReview::class);
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isOpen(): bool
    {
        return $this->decision === null;
    }

    /** Reviews are due by the end of the due date, the same rule as the call deadlines. */
    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_at !== null && $this->due_at->copy()->endOfDay()->isPast();
    }

    public function auditLabel(): string
    {
        return ucfirst($this->stage) . ' review round ' . $this->number . ' on ' . ($this->application?->reference ?? '#' . $this->seed_application_id);
    }
}
