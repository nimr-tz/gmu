<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A donor call a staff member saw and told GMU about. GMU answers either way, within 2 working days. */
class CallTip extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['answer_by' => 'date', 'answered_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
    public function call() { return $this->belongsTo(FundingCall::class, 'funding_call_id'); }

    public function host(): string { return preg_replace('/^www\./', '', (string) parse_url($this->link, PHP_URL_HOST)) ?: $this->link; }
}
