<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who a lead needs, as staff read it on Teams looking for people. */
class DonorRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reply_by' => 'date', 'closed_at' => 'datetime'];

    public function application() { return $this->belongsTo(DonorApplication::class, 'donor_application_id'); }

    public function scopeOpen($query) { return $query->whereNull('closed_at')->whereDate('reply_by', '>=', today()); }

    /** One line on who is asking. A consortium's donor and call are never named, nor is the person. */
    public function about(): string
    {
        return $this->application->isConsortium() ? 'A NIMR colleague needs someone with these skills.' : 'A NIMR team is applying to ' . ($this->application->donor_name ?: 'a donor') . '.';
    }
}
