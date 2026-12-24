<?php

namespace App\Models;

use App\Support\NotificationLook;
use Illuminate\Database\Eloquent\Model;

class GmuNotification extends Model
{
    protected $fillable = ['user_id', 'type', 'title', 'message', 'related_id', 'related_type', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    public function related() { return $this->morphTo(); }

    /** The page where the person acts on this, the same one the email's button opens. */
    public function actionUrl(): ?string
    {
        if ($this->type === 'gmu_message') {
            return $this->related?->button_url;
        }

        if (\App\Support\DonorNotice::is($this->type)) {
            return $this->related ? \App\Support\DonorNotice::url($this) : null;
        }

        return $this->user ? NotificationLook::url($this->type, $this->user, NotificationLook::subject($this)) : null;
    }

    public function markAsRead(): void
    {
        $this->update(['read_at' => now()]);
    }
}
