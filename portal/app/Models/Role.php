<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    /**
     * The System administrator. The setup creates this account first: it adds people
     * and gives out every role, the Coordinator's included, and takes no part in grants.
     */
    public const ADMIN = 'admin';

    protected $fillable = ['name', 'display_name', 'description'];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
