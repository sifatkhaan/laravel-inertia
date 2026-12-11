<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Browser protections sent with every response. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // A fresh random value for each page: only our own script tags carry it (step 6.4).
        Vite::useCspNonce();

        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'DENY');                  // no framing (clickjacking)
        $headers->set('X-Content-Type-Options', 'nosniff');        // files are only what they say they are
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin'); // no full URLs to other sites
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self)');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');
        header_remove('X-Powered-By'); // PHP adds this itself (shows the PHP version); also set expose_php=Off on the server

        if (str_contains((string) $headers->get('Content-Type'), 'text/html')) {
            $headers->set('Content-Security-Policy', $this->policy());
        }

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

    /**
     * What a page may load (step 6.4). Scripts only from this site with the page's nonce, so injected script
     * never runs; no plugins; no framing; forms post only here. Styles allow inline (the UI library writes them).
     * Pictures and videos may be blob: (previews before upload) and data:. While "npm run dev" runs, the Vite
     * dev server is allowed too.
     */
    private function policy(): string
    {
        $nonce = Vite::cspNonce();
        $dev = '';
        if (is_file(public_path('hot'))) {
            $origin = rtrim(trim((string) file_get_contents(public_path('hot'))), '/');
            $dev = ' ' . $origin . ' ' . preg_replace('#^http#', 'ws', $origin);
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'wasm-unsafe-eval'" . $dev,
            "style-src 'self' 'unsafe-inline'" . $dev,
            "img-src 'self' data: blob:",
            "media-src 'self' blob:",
            "font-src 'self' data:",
            "connect-src 'self' blob: data:" . $dev,
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
