<?php
namespace App\Services\Payments;

/** Prüft die Signatur der NOWPayments-Rückmeldung (IPN). Reine PHP-Klasse. */
class NowPaymentsSignature
{
    /** HMAC-SHA512 über das JSON mit rekursiv alphabetisch sortierten Schlüsseln. */
    public static function valid(string $rawBody, ?string $signature, string $secret): bool
    {
        $secret = trim($secret);
        if ($secret === '' || !$signature) {
            return false;
        }
        $sig = strtolower(trim($signature));
        // Zuerst über den empfangenen Text selbst prüfen. Das trifft immer dann, wenn der Absender
        // genau das signiert hat, was er geschickt hat, und ist unabhängig davon, wie PHP Zahlen und
        // Zeichen schreibt. Ohne diesen Weg scheitern gültige Meldungen an Kleinigkeiten:
        // 1.20 wird zu 1.2, 1e-8 zu 1.0e-8, https:\/\/ zu https://.
        if (hash_equals(hash_hmac('sha512', $rawBody, $secret), $sig)) {
            return true;
        }
        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return false;
        }
        self::sortRecursive($data);
        // Danach die Schreibweisen, die der Absender benutzt haben kann
        foreach ([JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, 0, JSON_UNESCAPED_UNICODE] as $flags) {
            if (hash_equals(hash_hmac('sha512', (string) json_encode($data, $flags), $secret), $sig)) {
                return true;
            }
        }
        return false;
    }

    public static function sign(array $data, string $secret): string
    {
        self::sortRecursive($data);
        return hash_hmac('sha512', (string) json_encode($data, JSON_UNESCAPED_SLASHES), trim($secret));
    }

    private static function sortRecursive(array &$a): void
    {
        // Listen nicht sortieren: ksort würde sie nach Text ordnen ("10" vor "2") und json_encode
        // macht daraus ein Objekt statt einer Liste. Nur benannte Schlüssel werden sortiert.
        if (!array_is_list($a)) {
            ksort($a, SORT_STRING);
        }
        foreach ($a as &$v) {
            if (is_array($v)) {
                self::sortRecursive($v);
            }
        }
    }
}
