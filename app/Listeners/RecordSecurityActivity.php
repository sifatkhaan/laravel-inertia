<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Permission\Events\RoleAttached;
use Spatie\Permission\Events\RoleDetached;
use Spatie\Permission\Models\Role;

/** Sign-ins, failed sign-ins, password resets and role changes go to the "security" log. */
class RecordSecurityActivity
{
    public function login(Login $event): void
    {
        $this->record('login', $event->user, $event->user);
    }

    public function logout(Logout $event): void
    {
        if ($event->user) {
            $this->record('logout', $event->user, $event->user);
        }
    }

    public function failed(Failed $event): void
    {
        // Only the name typed in, never the password.
        $login = $event->credentials['email'] ?? $event->credentials['phone'] ?? $event->credentials['login'] ?? null;
        $this->record('login failed', $event->user, null, ['login' => $login]);
    }

    public function passwordReset(PasswordReset $event): void
    {
        $this->record('password reset', $event->user, $event->user);
    }

    public function roleAttached(RoleAttached $event): void
    {
        $this->record('role added', $event->model, auth()->user(), ['roles' => $this->roleNames($event->rolesOrIds)]);
    }

    public function roleDetached(RoleDetached $event): void
    {
        $this->record('role removed', $event->model, auth()->user(), ['roles' => $this->roleNames($event->rolesOrIds)]);
    }

    private function record(string $event, ?Model $subject, ?Model $causer, array $properties = []): void
    {
        $request = request();
        $logger = activity('security')
            ->event($event)
            ->withProperties($properties + [
                'ip' => $request?->ip(),
                'agent' => Str::limit((string) $request?->userAgent(), 120, ''),
            ]);

        if ($subject) {
            $logger->performedOn($subject);
        }
        $causer ? $logger->causedBy($causer) : $logger->causedByAnonymous();

        $logger->log($event);
    }

    /** @return list<string> */
    private function roleNames(mixed $rolesOrIds): array
    {
        $items = collect(is_iterable($rolesOrIds) ? $rolesOrIds : [$rolesOrIds]);
        $ids = $items->map(fn ($role) => $role instanceof Role ? $role->id : $role)->filter(fn ($id) => is_numeric($id));
        $names = $items->filter(fn ($role) => $role instanceof Role)->pluck('name')
            ->merge(Role::whereIn('id', $ids)->pluck('name'))
            ->merge($items->filter(fn ($role) => is_string($role) && !is_numeric($role)));

        return $names->unique()->values()->all();
    }
}
