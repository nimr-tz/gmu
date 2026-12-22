<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person's copy of a message, and what became of it. */
class EmailRecipient extends Model
{
    protected $fillable = ['email_message_id', 'email_contact_id', 'name', 'email', 'status', 'was_new', 'notified', 'error', 'sent_at'];

    protected $casts = ['was_new' => 'boolean', 'notified' => 'boolean', 'sent_at' => 'datetime'];

    public function message()
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }

    public function contact()
    {
        return $this->belongsTo(EmailContact::class, 'email_contact_id');
    }
}
