<?php
namespace App\Support;

/**
 * Nur gewöhnliche Adressen. Der Standard erlaubt auch Adressen in Anführungszeichen mit fast beliebigem Inhalt
 * ("');alert(1);//"@example.com). Die braucht niemand, aber sie taugen für Angriffe auf Seiten und Mailserver.
 */
class SafeEmail
{
    public static function ok(string $mail): bool
    {
        return preg_match('/^[\p{L}\p{N}.&\'+=_~-]+@[\p{L}\p{N}.-]+$/uD', trim($mail)) === 1;
    }
}
