<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Weist Anfragen mit fremdem Domainnamen ab. Nur aktiv, wenn INDEXER_HOSTS gesetzt ist (install.sh trägt die Domain ein). */
class AllowedHost
{
    public function handle(Request $request, Closure $next)
    {
        $allowed = array_filter(array_map('trim', explode(',', strtolower((string) config('indexer.hosts')))));
        if ($allowed) {
            $allowed[] = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            $host = strtolower($request->getHost());
            if (!in_array($host, $allowed, true) && !self::internal($host)) {
                return response('Unbekannte Adresse.', 400)->header('Content-Type', 'text/plain; charset=UTF-8');
            }
        }
        return $next($request);
    }

    /** Aufruf im Heimnetz über die IP oder direkt auf dem Server */
    private static function internal(string $host): bool
    {
        $ip = trim($host, '[]');
        return $host === 'localhost' || (filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
    }
}
