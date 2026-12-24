<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One point a reviewer raised, and what the lead changed. */
class DonorComment extends Model
{
    protected $guarded = ['id'];

    public function review() { return $this->belongsTo(DonorReview::class, 'donor_review_id'); }
}
