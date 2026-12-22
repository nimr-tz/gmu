<?php

namespace App\Http\Middleware;

use App\Support\RoleSwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Someone with several roles works in one at a time: put it in hand before anything is checked. */
class UseWorkingRole
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($user = $request->user()) {
            RoleSwitch::apply($user, $request);
        }
        $response = $next($request);
        // Anything but "try this page again with another role" ends the search for one.
        if ($user && ! $response->isRedirect($request->fullUrl())) {
            RoleSwitch::opened();
        }

        return $response;
    }
}
