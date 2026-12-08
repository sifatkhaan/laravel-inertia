<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language for this request: the visitor's choice in this session,
 * then the signed-in user's saved language, then the site default (Bangla).
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = collect([$request->session()->get('locale'), $request->user()?->locale])
            ->first(fn ($value) => Locale::isSupported($value)) ?? Locale::default();

        app()->setLocale($locale);

        return $next($request);
    }
}
