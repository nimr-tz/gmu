<?php

namespace App\Http\Controllers;

use App\Support\RoleSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** A person's own settings: the roles they hold, the one they start in, and how they sign in. */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.settings', ['user' => $request->user(), 'roles' => RoleSwitch::options($request->user())]);
    }

    /** The role to open in after signing in: one they hold. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['starts_as' => ['required', Rule::in(array_filter(array_keys(RoleSwitch::options($request->user()))))]],
            ['starts_as.*' => 'Choose one of your roles.'],
        );
        $request->user()->forceFill($data)->save();

        return redirect()->route('settings.edit')->with('success', 'Saved. You will start as ' . RoleSwitch::options($request->user())[$data['starts_as']]['label'] . ' the next time you sign in.');
    }

    /** Take up another of their roles, from the switcher or here. */
    public function workAs(Request $request, string $role): RedirectResponse
    {
        abort_unless($request->user()->heldRoles()->contains('name', $role), 404);
        RoleSwitch::choose($request->user(), $role);

        return redirect()->route('dashboard');
    }
}
