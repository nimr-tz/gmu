<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone on a donor application's team, asked to join it, suggested by GMU, or offering to. */
class DonorPerson extends Model
{
    protected $table = 'donor_people';

    protected $guarded = ['id'];

    public function application() { return $this->belongsTo(DonorApplication::class, 'donor_application_id'); }
    public function call() { return $this->belongsTo(FundingCall::class, 'funding_call_id'); }
    public function user() { return $this->belongsTo(User::class); }
}
