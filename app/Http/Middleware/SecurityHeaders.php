<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers for every web response.
 */
class SecurityHeaders
{
    /**
     * Pages that are full email HTML (written in the builder / pasted code blocks). They are
     * shown as a sandboxed document: no scripts, no forms, no same-origin access to the app.
     */
    public const EMAIL_CSP = "sandbox allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation; "
        ."default-src 'none'; img-src * data:; style-src 'unsafe-inline' https://fonts.googleapis.com; "
        ."font-src https://fonts.gstatic.com data:; base-uri 'none'; form-action 'none'";

    /** Routes other sites may show in an iframe (the hosted signup form). */
    private const FRAMEABLE = ['public.form'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        if (! in_array($request->route()?->getName(), self::FRAMEABLE, true)) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
            if (! $headers->has('Content-Security-Policy')) {
                $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
            }
        }

        if ($request->isSecure() && app()->environment('production')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $headers->remove('X-Powered-By');

        return $response;
    }
}
