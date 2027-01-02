<?php
namespace App\Providers;

use App\Support\RuntimeSettings;
use Illuminate\Support\ServiceProvider;

/** DrStr4nge Indexer: Einstellungen aus dem Admin anwenden. In bootstrap/providers.php eingetragen (install.sh/update.sh). */
class IndexerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        // Link in der Mail "Passwort vergessen" fest aus APP_URL (siehe SiteUrl)
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn ($user, string $token) => \App\Support\SiteUrl::route('password.reset',
            ['token' => $token, 'email' => $user->getEmailForPasswordReset()]));
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->prependMiddleware(\App\Http\Middleware\SecurityHeaders::class)->prependMiddleware(\App\Http\Middleware\AllowedHost::class);
        // Gesperrte Accounts überall abmelden (bootstrap/app.php bleibt unverändert)
        $this->app['router']->pushMiddlewareToGroup('web', \App\Http\Middleware\BlockBanned::class);
        // Nach einem neuen Passwort alle anderen Sitzungen beenden (auch die eines Angreifers)
        $this->app['router']->pushMiddlewareToGroup('web', \Illuminate\Session\Middleware\AuthenticateSession::class);
        $this->app['router']->pushMiddlewareToGroup('web', \App\Http\Middleware\ProtectAccount::class);
        // Passwörter für Usenet, Mail, MEGA und IRC genau so speichern, wie eingegeben (Leerzeichen am Rand gehören dazu)
        if (method_exists(\Illuminate\Foundation\Http\Middleware\TrimStrings::class, 'except')) {
            $secrets = array_keys(array_filter(RuntimeSettings::FIELDS, fn ($f) => $f[1] === 'secret'));
            \Illuminate\Foundation\Http\Middleware\TrimStrings::except(array_merge($secrets, ['mega_pass', 'irc_password']));
        }
        try {
            \App\Support\CustomCategories::apply();   // Kategorien aus Admin > Kategorien
        } catch (\Throwable $e) {
            // Datenbank noch nicht eingerichtet: nur die Standard-Kategorien
        }
        try {
            RuntimeSettings::apply();
        } catch (\Throwable $e) {
            // z.B. Datenbank noch nicht eingerichtet: dann gilt nur die .env
        }
    }
}
