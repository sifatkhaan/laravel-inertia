<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Lets through users who may use the admin panel (admins and moderators).
 * Individual admin actions are further limited with `permission:` middleware.
 */
class AdminMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->canAccessAdminPanel()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Access denied.');
        }

        return redirect()->route('index')->withErrors(['access' => __('You do not have access to that page.')]);
    }
}
