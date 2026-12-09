<?php
namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/** Name und Logo der Seite (im Admin unter Einstellungen änderbar). */
class Brand
{
    public const THEMES = ['standard', 'ragnarok'];
    public const WIDTHS = ['voll', 'mittig'];
    public const WIDTH_NAMES = ['voll' => 'Ganze Breite', 'mittig' => 'Mittig (höchstens 1680 px)'];
    public const THEME_NAMES = ['standard' => 'Standard (dunkel, Orange)', 'ragnarok' => 'Ragnarök'];
    private const BANNER = 'img/ragnarok-banner.webp';

    public static function name(): string
    {
        return (string) Setting::get('site_name', config('app.name', 'DrStr4nge Indexer'));
    }

    public static function logoUrl(): ?string
    {
        $path = Setting::get('logo_path');
        return $path ? asset('storage/' . ltrim($path, '/')) : null;
    }

    /** Gewähltes Design: "standard" oder "ragnarok" (Admin > Einstellungen). */
    public static function theme(): string
    {
        $eigen = (string) (auth()->guard('web')->user()->theme ?? '');
        if (in_array($eigen, self::THEMES, true)) {
            return $eigen;
        }
        $t = self::siteTheme();
        return in_array($t, self::THEMES, true) ? $t : 'standard';
    }

    /** Breite des Inhalts: "voll" oder "mittig". Eigene Wahl geht vor der Vorgabe. */
    public static function width(): string
    {
        $eigen = (string) (auth()->guard('web')->user()->layout_width ?? '');
        if (in_array($eigen, self::WIDTHS, true)) {
            return $eigen;
        }
        return self::siteWidth();
    }

    public static function siteWidth(): string
    {
        $w = (string) Setting::get('layout_width', config('indexer.width', 'voll'));
        return in_array($w, self::WIDTHS, true) ? $w : 'voll';
    }

    public static function bodyClass(): string
    {
        return 'tm-theme-' . self::theme() . ' tm-width-' . self::width();
    }

    /** Vorgabe des Admins, ohne die Wahl des Nutzers. */
    public static function siteTheme(): string
    {
        $t = (string) Setting::get('theme', config('indexer.theme', 'standard'));
        return in_array($t, self::THEMES, true) ? $t : 'standard';
    }

    public static function themeClass(): string
    {
        return 'tm-theme-' . self::theme();
    }

    /**
     * Banner über dem Menü. Eigenes Bild aus dem Admin, sonst das mitgelieferte
     * Ragnarök-Banner. Beim Standard-Design gibt es keins.
     */
    public static function bannerUrl(): ?string
    {
        $path = Setting::get('banner_path');
        if ($path) {
            return asset('storage/' . ltrim($path, '/'));
        }
        return self::theme() === 'ragnarok' && file_exists(public_path(self::BANNER)) ? asset(self::BANNER) : null;
    }

    public static function version(): string
    {
        return (string) config('indexer.version', '');
    }

    /** Fehlt die Verknüpfung public/storage, sind hochgeladene Bilder nicht erreichbar. */
    public static function storageLinked(): bool
    {
        return file_exists(public_path('storage'));
    }

    /** Name für das Text-Logo: letztes Wort hervorgehoben ("DrStr4nge <b>Indexer</b>"). */
    public static function nameParts(): array
    {
        $name = self::name();
        $pos = strrpos($name, ' ');
        return $pos === false ? ['', $name] : [substr($name, 0, $pos + 1), substr($name, $pos + 1)];
    }
}
