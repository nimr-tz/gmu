<?php

namespace App\Models;

use App\Support\Days;
use Illuminate\Database\Eloquent\Model;

/** A reviewer's comments on a donor application. They comment and never decide (the owner, 24 Dec 2026). */
class DonorReview extends Model
{
    /** What each reviewer reads: kind => [its name, the page's title, the documents they open]. */
    public const KINDS = [
        'science' => ['Science', 'Comment on the science', ['proposal', 'cvs']],
        'budget'  => ['Budget', 'Comment on the budget', ['budget', 'proposal']],
    ];

    protected $guarded = ['id'];

    protected $casts = ['due_on' => 'date', 'sent_at' => 'datetime', 'left_at' => 'datetime'];

    public function application() { return $this->belongsTo(DonorApplication::class, 'donor_application_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewer_id'); }
    public function comments() { return $this->hasMany(DonorComment::class); }

    public function kindName(): string { return self::KINDS[$this->kind][0]; }

    public function isOpen(): bool { return $this->sent_at === null && $this->left_at === null && $this->application->status === DonorApplication::REVIEWING; }

    public function isLate(): bool { return $this->isOpen() && Days::isPast($this->due_on); }
}
