<?php
namespace App\Support;

/**
 * Adressen für Mails. Immer aus APP_URL, nie aus der aufgerufenen Adresse: Den Domainnamen einer Anfrage
 * bestimmt der Absender, ein Angreifer könnte den Link sonst auf seine eigene Seite zeigen lassen.
 */
class SiteUrl
{
    public static function to(string $path = '/'): string
    {
        return rtrim((string) config('app.url'), '/') . '/' . ltrim($path, '/');
    }

    public static function route(string $name, array $parameters = []): string
    {
        return self::to(route($name, $parameters, false));
    }
}
