<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\TeamAccessChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Who is on the team (needs "manage users" and a fresh password). Moderators are added and removed here.
 * Admins are only shown: an admin can do everything with money, so making one stays off the website.
 */
class TeamController extends Controller
{
    public function index()
    {
        $people = fn (Role $role) => User::role($role->value)->orderBy('name')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'last_login_at' => $u->last_login_at?->toIso8601String()]);

        return inertia('Admin/Team', ['admins' => $people(Role::Admin), 'moderators' => $people(Role::Moderator)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        DB::transaction(function () use ($data) {
            $user = User::where('email', Str::lower(trim($data['email'])))->lockForUpdate()->first();
            $why = match (true) {
                !$user => __('No account has this email. Ask the person to sign up first.'),
                $user->isBlocked() => __('This account is blocked.'),
                $user->canAccessAdminPanel() => __('This person is already on the team.'),
                // The sign-in code goes to this address, so it must be theirs.
                !$user->hasVerifiedEmail() => __('This person has to verify their email first.'),
                // A moderator reviews artworks; an artist would be reviewing their own and their rivals' work.
                $user->artistProfile()->exists() => __('An artist can\'t be a moderator. Use a separate account.'),
                default => null,
            };
            if ($why) {
                throw ValidationException::withMessages(['email' => $why]);
            }
            $user->assignRole(Role::Moderator->value);
            $user->notify(new TeamAccessChanged(true));
        });

        return back()->with('success', __('Moderator added.'));
    }

    public function destroy(User $user)
    {
        abort_if(!$user->hasRole(Role::Moderator->value) || $user->hasRole(Role::Admin->value), 404);
        DB::transaction(function () use ($user) {
            $user->removeRole(Role::Moderator->value);
            if (!$user->hasRole(Role::Customer->value)) {
                $user->assignRole(Role::Customer->value);
            }
            // Their notices about the team's work go with the access.
            $user->notifications()->where('data->url', 'like', '/admin%')->delete();
            $user->notify(new TeamAccessChanged(false));
        });

        return back()->with('success', __('Moderator removed.'));
    }
}
