<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser protections sent with every response. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'DENY');                  // no framing (clickjacking)
        $headers->set('X-Content-Type-Options', 'nosniff');        // files are only what they say they are
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin'); // no full URLs to other sites
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self)');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');
        header_remove('X-Powered-By'); // PHP adds this itself (shows the PHP version); also set expose_php=Off on the server

        if ($request->isSecure()) {
            // Only over HTTPS (on the live server): browsers then refuse plain HTTP for a year.
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Pages with personal or money details are never stored by shared caches or the back button.
        if ($request->user()) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
