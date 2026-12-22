<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role'    => \App\Http\Middleware\RoleMiddleware::class,
            'feature' => \App\Http\Middleware\EnsureFeatureEnabled::class,
            'not-own' => \App\Http\Middleware\NotOwnApplication::class,
        ]);

        // Deactivated accounts lose access immediately, on every route.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureAccountIsActive::class,
            \App\Http\Middleware\UseWorkingRole::class,
            \App\Http\Middleware\ForcePasswordChange::class,
            \App\Http\Middleware\EnsureProfileComplete::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Someone with several roles, refused in the one in hand: try the page with their others
        // before saying no (App\Support\RoleSwitch).
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            $user = $request->user();
            if ($e->getStatusCode() !== 403 || ! $user || ! $request->hasSession() || $request->ajax() || $request->expectsJson() || $user->heldRoles()->count() < 2) {
                return null;
            }
            if ($request->isMethod('GET')) {
                return \App\Support\RoleSwitch::tryAnother($user, $request) ? redirect()->to($request->fullUrl()) : null;
            }

            return back()->withInput()->with('error', 'Nothing was saved. You are working as ' . $user->role->display_name . ' now, and this needs another of your roles. Switch at the top of the side panel, then try again.');
        });
    })->create();
