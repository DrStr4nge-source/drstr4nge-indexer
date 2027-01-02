<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Schutz-Angaben für den Browser. X-Frame-Options und nosniff setzt schon nginx. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $res = $next($request);
        foreach ([
            'Referrer-Policy' => 'same-origin', // fremde Seiten erfahren nicht, woher ein Klick kam
            'Content-Security-Policy' => "base-uri 'self'; object-src 'none'; frame-ancestors 'self'",
        ] as $name => $value) {
            if (!$res->headers->has($name)) {
                $res->headers->set($name, $value);
            }
        }
        return $res;
    }
}
