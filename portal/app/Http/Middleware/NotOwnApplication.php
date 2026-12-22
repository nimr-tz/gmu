<?php

namespace App\Http\Middleware;

use App\Models\Seed\SeedApplication;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nobody handles their own application. Someone may be Staff and also work in GMU or approve, so
 * the pages where an application is screened, reviewed, ranked or approved are closed to its lead.
 */
class NotOwnApplication
{
    public const MESSAGE = 'This is your own application, so someone else has to handle it. You can follow it from My grants, as Staff.';

    public function handle(Request $request, Closure $next): Response
    {
        $application = $request->route('application');
        if ($application !== null && ! $application instanceof SeedApplication) {
            $application = SeedApplication::find($application);
        }
        $user = $request->user();
        // Someone who may not open these pages anyway is refused as before.
        if ($application?->pi_id !== null && $application->pi_id === $user?->id && ($user->can('manage-seed-grants') || $user->can('approve-seed-grants'))) {
            return $request->ajax()
                ? response('<p class="p-6 text-[14px] text-gray-700">' . e(self::MESSAGE) . '</p>')
                : redirect()->route('dashboard')->with('error', self::MESSAGE);
        }

        return $next($request);
    }
}
