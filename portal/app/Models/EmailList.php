<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named group in the address book: "Mwanza Centre", "Reviewers 2026/27". */
class EmailList extends Model
{
    protected $fillable = ['name'];

    public function contacts()
    {
        return $this->belongsToMany(EmailContact::class);
    }
}
