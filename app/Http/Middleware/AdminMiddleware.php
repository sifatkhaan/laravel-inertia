<?php

namespace App\Http\Middleware;

use App\Services\StaffTwoStep;
use Closure;
use Illuminate\Http\Request;

/**
 * Lets through users who may use the admin panel (admins and moderators), once they have confirmed this
 * sign-in with the emailed code (step 6.4). Individual admin actions are further limited with `permission:`.
 */
class AdminMiddleware
{
    public function __construct(private readonly StaffTwoStep $twoStep) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user?->canAccessAdminPanel()) {
            if ($this->twoStep->passed($request, $user)) {
                return $next($request);
            }
            if ($request->expectsJson() && !$request->header('X-Inertia')) {
                abort(403, 'Confirm your sign-in first.');
            }
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('staff.verify');
        }

        if ($request->expectsJson()) {
            abort(403, 'Access denied.');
        }

        return redirect()->route('index')->withErrors(['access' => __('You do not have access to that page.')]);
    }
}
