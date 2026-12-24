<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One version of a document in a donor application. Older versions are kept. */
class DonorFile extends Model
{
    protected $guarded = ['id'];

    public function application() { return $this->belongsTo(DonorApplication::class, 'donor_application_id'); }
}
