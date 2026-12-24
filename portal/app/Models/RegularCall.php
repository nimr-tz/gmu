<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** A call that is open all year, or comes back in the same months. */
class RegularCall extends Model
{
    /** Those who asked are told this many months before it usually opens (the owner, 24 Dec 2026). */
    public const NOTICE_MONTHS = 2;

    protected $guarded = ['id'];

    protected $casts = ['months' => 'array'];

    public function watchers() { return $this->belongsToMany(User::class)->withPivot('told_on'); }

    public function allYear(): bool { return ! $this->months; }

    /** "Usually opens in March and December". */
    public function opens(): string
    {
        return 'Usually opens in ' . collect($this->months)->sort()->map(fn ($m) => CarbonImmutable::create(2026, (int) $m, 1)->format('F'))->join(', ', ' and ');
    }

    /** The first day of the month it opens next. */
    public function nextOpening(): ?CarbonImmutable
    {
        return collect($this->months)->map(function ($m) {
            $day = CarbonImmutable::today()->startOfYear()->month((int) $m);

            return $day->lt(CarbonImmutable::today()) ? $day->addYear() : $day;
        })->min();
    }
}
