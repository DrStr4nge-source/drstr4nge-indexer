<?php
namespace App\Http\Middleware;

use App\Support\SafeEmail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Zusätzlicher Schutz für Anmeldung und Konto. Die Seiten selbst kommen von Laravel Breeze und bleiben unverändert. */
class ProtectAccount
{
    /** "METHODE Adresse" => Versuche je Minute, pro Konto und pro IP. Gegen Durchprobieren und Mail-Fluten. */
    private const LIMITS = [
        'POST login' => 20, 'POST forgot-password' => 5, 'POST reset-password' => 10,
        'PUT password' => 6, 'POST confirm-password' => 6, 'PATCH profile' => 10, 'DELETE profile' => 6,
    ];

    /** Hier wird eine neue Adresse gespeichert oder angeschrieben */
    private const EMAIL = ['POST register', 'PATCH profile', 'POST forgot-password'];

    /** Bei eingerichteter Zwei-Faktor-Anmeldung erst mit Code: sonst reicht das Passwort, um das Konto zu übernehmen */
    private const NEEDS_2FA = ['PATCH profile', 'DELETE profile', 'PUT password', 'POST account/regenerate-key'];

    public function handle(Request $request, Closure $next)
    {
        $what = $request->method() . ' ' . $request->route()?->uri();
        $user = $request->user();

        if ($max = self::LIMITS[$what] ?? null) {
            $keys = ["konto:$what:ip:" . $request->ip()];
            if ($user) {
                $keys[] = "konto:$what:user:" . $user->id;
            }
            foreach ($keys as $key) {
                abort_if(RateLimiter::tooManyAttempts($key, $max), 429, 'Zu viele Versuche. Bitte eine Minute warten.');
                RateLimiter::hit($key, 60);
            }
        }
        if (in_array($what, self::EMAIL, true) && is_string($mail = $request->input('email')) && $mail !== '' && !SafeEmail::ok($mail)) {
            throw ValidationException::withMessages(['email' => 'Bitte eine normale E-Mail-Adresse ohne Sonderzeichen angeben.']);
        }
        if ($user && in_array($what, self::NEEDS_2FA, true) && $user->hasTwoFactor() && $request->session()->get('2fa_passed') !== $user->id) {
            return redirect()->guest(route('admin.2fa.challenge'));
        }
        // Neue E-Mail = Zugriff auf "Passwort vergessen": nur mit dem aktuellen Passwort
        if ($user && $what === 'PATCH profile' && is_string($request->input('email'))
            && mb_strtolower(trim($request->input('email'))) !== mb_strtolower((string) $user->email)
            && !Hash::check((string) (is_string($request->input('current_password')) ? $request->input('current_password') : ''), $user->password)) {
            throw ValidationException::withMessages(['email_password' => 'Für eine neue E-Mail-Adresse bitte dein aktuelles Passwort eingeben.']);
        }
        return $next($request);
    }
}
