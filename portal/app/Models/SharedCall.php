<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A call a staff member found and shared with GMU (the owner, 16 Dec 2026). It asks nothing
 * about interest or leading: GMU posts the call, or says why not, and the sharer is told.
 */
class SharedCall extends Model
{
    protected $fillable = [
        'shared_by', 'link', 'donor_name', 'title', 'deadline', 'why', 'document',
        'status', 'funding_call_id', 'decline_reason', 'decided_by', 'decided_at',
    ];

    protected $casts = [
        'deadline'   => 'date',
        'decided_at' => 'datetime',
    ];

    public function sharedBy() { return $this->belongsTo(User::class, 'shared_by'); }
    public function fundingCall() { return $this->belongsTo(FundingCall::class); }
    public function decidedBy() { return $this->belongsTo(User::class, 'decided_by'); }

    /**
     * A link reduced to what identifies the page, so the same call shared twice is found:
     * no scheme, no "www.", no fragment, no trailing slash, lower-case host.
     */
    public static function normalise(?string $link): string
    {
        $link = trim((string) $link);
        if ($link === '') {
            return '';
        }
        $parts = parse_url(str_contains($link, '://') ? $link : 'https://' . $link);
        $host = preg_replace('/^www\./', '', strtolower($parts['host'] ?? ''));
        $path = rtrim($parts['path'] ?? '', '/');

        return $host . $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
