<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Services\Auth\NreimsOAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UsersController extends Controller
{
    /**
     * The roles this person may give: every role for the System administrator, every
     * role but that one for the Coordinator.
     */
    private function assignableRoles(User $by)
    {
        return Role::all()->sortBy(fn (Role $role) => \App\Support\RoleLook::order($role->name))
            ->reject(fn (Role $role) => $role->name === Role::ADMIN && ! $by->isSystemAdmin())
            ->values();
    }

    /** The rules for the ticked roles, by name: as many as the person needs, each one this person may give. */
    private function roleRules(User $by): array
    {
        return [
            'roles'       => ['nullable', 'array', function ($attribute, $names, $fail) {
                if (is_array($names) && User::signsOffTwice(array_filter($names, 'is_string'))) {
                    $fail(User::SIGN_OFF_RULE);
                }
            }],
            'roles.*'     => ['string', \Illuminate\Validation\Rule::in($this->assignableRoles($by)->pluck('name')->all())],
            'is_reviewer' => ['nullable', 'boolean'],
        ];
    }

    private const ROLE_MESSAGES = ['roles.*.in' => 'Only a System administrator can give that role.'];

    /** True when $user is the only active System administrator left. */
    private function isLastAdmin(User $user): bool
    {
        return $user->isSystemAdmin() && $user->is_active
            && User::where('is_active', true)->holding(Role::ADMIN)->count() === 1;
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        // Everyone, one role (or Reviewer), those with no role yet, or the deactivated.
        $show = $request->query('role');
        $inactive = $request->query('status') === 'inactive';
        $noRole = fn ($q) => $q->where('is_active', true)->whereNull('role_id')->where('is_reviewer', false);

        $users = User::with(['role', 'otherRoles'])
            ->when($inactive, fn ($q) => $q->where('is_active', false))
            ->when($show === 'none', $noRole)
            ->when($show === 'reviewer', fn ($q) => $q->where('is_reviewer', true))
            ->when($show && ! in_array($show, ['none', 'reviewer'], true), fn ($q) => $q->holding($show))
            ->when($request->query('search'), fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")->orWhere('department', 'like', "%{$term}%")->orWhere('research_center', 'like', "%{$term}%")))
            ->orderBy('name')->paginate(25)->withQueryString();

        // Active people by role: someone with several is counted under each.
        $active = User::with(['role', 'otherRoles'])->where('is_active', true)->get();
        $byRole = $active->flatMap(fn (User $u) => $u->heldRoles()->pluck('name'))->countBy();

        return view('admin.users.index', [
            'users'    => $users,
            'show'     => $show,
            'inactive' => $inactive,
            'sso'      => app(NreimsOAuth::class)->enabled(),
            'roles'    => Role::all()->sortBy(fn (Role $r) => \App\Support\RoleLook::order($r->name))->map(fn (Role $r) => [$r->name, \App\Support\RoleLook::label($r->name, $r->display_name), $byRole[$r->name] ?? 0])
                ->push(['reviewer', 'Reviewer', $active->where('is_reviewer', true)->count()])->values(),
            'counts'   => [
                'total'    => User::count(),
                'none'     => User::where($noRole)->count(),
                'inactive' => User::where('is_active', false)->count(),
                'several'  => $active->filter(fn (User $u) => $u->heldRoles()->count() + (int) $u->is_reviewer > 1)->count(),
            ],
        ]);
    }

    public function create()
    {
        $this->authorize('create', User::class);

        $roles = $this->assignableRoles(auth()->user());
        $sso   = app(NreimsOAuth::class)->enabled();

        return view('admin.users.create', compact('roles', 'sso'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', User::class);

        // With NREIMS on, people sign in there: GMU adds them by email and the
        // account links on their first NREIMS sign-in. A local password is only
        // needed when NREIMS is off, or for a fallback administrator.
        $sso = app(NreimsOAuth::class)->enabled();

        $data = $request->validate($this->roleRules($request->user()) + [
            'name'            => 'required|string|max:255',
            'email'           => 'required|email|unique:users,email',
            'password'        => [$sso ? 'nullable' : 'required', 'string', \Illuminate\Validation\Rules\Password::defaults(), 'confirmed'],
            'phone'           => 'nullable|string|max:20',
            'department'      => 'nullable|string|max:255',
            'research_center' => 'nullable|string|max:255',
            'is_active'       => 'nullable|boolean',
        ], self::ROLE_MESSAGES);
        $roles = \Illuminate\Support\Arr::pull($data, 'roles') ?? [];

        $data['email']     = mb_strtolower(trim($data['email']));
        $data['is_active'] = $request->boolean('is_active', true);
        $data['is_reviewer'] = $request->boolean('is_reviewer');

        $localPassword = filled($data['password'] ?? null);

        if ($localPassword) {
            $data['password'] = Hash::make($data['password']);
            // The Coordinator picked this password, so the user must replace it (H4).
            $data['must_change_password'] = true;
        } else {
            // Nobody knows this password: the person signs in through NREIMS.
            $data['password'] = Hash::make(Str::random(64));
            $data['must_change_password'] = false;
        }

        $user = User::create($data);

        $user->giveRoles(Role::whereIn('name', $roles)->get());

        return redirect()->route('admin.users.index')
            ->with('success', $localPassword
                ? 'Account created. Hand over the password in person.'
                : $user->name . ' is added. Their account links the first time they sign in with NREIMS using ' . $user->email . '.');
    }

    public function show(User $user)
    {
        $this->authorize('view', $user);

        return view('admin.users.show', compact('user'));
    }

    public function edit(User $user)
    {
        $this->authorize('update', $user);

        $roles = $this->assignableRoles(auth()->user());
        return view('admin.users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorize('update', $user);

        $data = $request->validate($this->roleRules($request->user()) + [
            'name'            => 'required|string|max:255',
            'email'           => 'required|email|unique:users,email,' . $user->id,
            'phone'           => 'nullable|string|max:20',
            'department'      => 'nullable|string|max:255',
            'research_center' => 'nullable|string|max:255',
            'is_active'       => 'nullable|boolean',
            'password'        => ['nullable', 'string', \Illuminate\Validation\Rules\Password::defaults(), 'confirmed'],
        ], self::ROLE_MESSAGES);
        $roles = \Illuminate\Support\Arr::pull($data, 'roles') ?? [];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($data['password']);
            $data['must_change_password'] = true;
        } else {
            unset($data['password']);
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['is_reviewer'] = $request->boolean('is_reviewer');

        // Someone must always be able to give out roles.
        if ($this->isLastAdmin($user) && (! $data['is_active'] || ! in_array(Role::ADMIN, $roles, true))) {
            return back()->withInput()->with('error', $user->name . ' is the only active System administrator. Make someone else System administrator first, then change this account.');
        }

        $user->update($data);
        $user->giveRoles(Role::whereIn('name', $roles)->get());

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'Saved. ' . $user->name . ' has ' . ($n = $user->heldRoles()->count() + (int) $user->is_reviewer) . ' ' . Str::plural('role', $n) . '.');
    }

    public function destroy(User $user)
    {
        $this->authorize('delete', $user);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($this->isLastAdmin($user)) {
            return back()->with('error', $user->name . ' is the only active System administrator. Make someone else System administrator first.');
        }

        $user->update(['is_active' => false]);

        return redirect()->route('admin.users.index')
            ->with('success', $user->name . ' is deactivated and can no longer sign in.');
    }
}
