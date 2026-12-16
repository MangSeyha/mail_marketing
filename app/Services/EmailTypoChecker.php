<?php

namespace App\Services;

/**
 * Spots mistyped domains of popular mailbox providers (gamil.com, gmai.com, gmail.c,
 * icoud.com, yaho.com, hotmial.com...) and suggests the fix.
 *
 * Typo domains never reach the person, and some are spam traps that hurt your
 * sending reputation, so they are kept out of audiences.
 */
class EmailTypoChecker
{
    /** Provider name => its real domain. */
    private const PROVIDERS = [
        'gmail' => 'gmail.com',
        'googlemail' => 'googlemail.com',
        'yahoo' => 'yahoo.com',
        'hotmail' => 'hotmail.com',
        'outlook' => 'outlook.com',
        'icloud' => 'icloud.com',
        'live' => 'live.com',
        'protonmail' => 'protonmail.com',
    ];

    /** Providers that only exist on .com (so gmail.co / icloud.cm are always typos). */
    private const COM_ONLY = ['gmail', 'googlemail', 'icloud', 'protonmail'];

    /** Mistyped ".com" endings. */
    private const COM_TYPOS = ['c', 'co', 'cm', 'om', 'con', 'cpm', 'cim', 'comm', 'coom', 'cmo', 'ocm', 'vom', 'xom', 'com1'];

    /** Real domains that look like typos but are not. */
    private const REAL = [
        'mail.com', 'email.com', 'ymail.com', 'cloud.com', 'gmx.com', 'gmx.net', 'me.com', 'mac.com', 'msn.com', 'aol.com',
        'live.co.uk', 'live.fr', 'hotmail.co.uk', 'hotmail.fr', 'hotmail.de', 'hotmail.it', 'hotmail.es',
        'yahoo.co.uk', 'yahoo.fr', 'yahoo.de', 'yahoo.co.jp', 'yahoo.com.sg', 'yahoo.com.au',
        'outlook.fr', 'outlook.de', 'outlook.jp', 'outlook.co.th', 'proton.me', 'pm.me',
    ];

    /** Returns the corrected address ("jane@gmail.com") if the domain looks like a typo, otherwise null. */
    public static function suggest(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false) {
            return null;
        }

        $local = substr($email, 0, $at);
        $domain = rtrim(substr($email, $at + 1), '.');

        if ($domain === '' || in_array($domain, self::REAL, true) || in_array($domain, self::PROVIDERS, true)) {
            return null;
        }

        // Split "gmail.co.uk" into name "gmail" and tld "co.uk".
        $dot = strpos($domain, '.');
        $name = $dot === false ? $domain : substr($domain, 0, $dot);
        $tld = $dot === false ? '' : substr($domain, $dot + 1);

        $comLike = $tld === '' || $tld === 'com' || in_array($tld, self::COM_TYPOS, true);

        foreach (self::PROVIDERS as $provider => $real) {
            if ($name === $provider) {
                // Right name, wrong ending: gmail.co, yahoo.con, icloud.cm
                if ($tld === '' || in_array($tld, self::COM_TYPOS, true) || in_array($provider, self::COM_ONLY, true)) {
                    return $local.'@'.$real;
                }

                continue;
            }

            // Misspelled name (gamil, gmai, icoud, hotmial) on a .com-like ending. Short names
            // like "live" are only matched exactly, to avoid flagging real domains (love.com).
            $maxEdits = match (true) {
                strlen($provider) <= 4 => 0,
                strlen($provider) <= 6 => 1,
                default => 2,
            };
            if ($comLike && $maxEdits > 0 && static::distance($name, $provider) <= $maxEdits) {
                return $local.'@'.$real;
            }
        }

        return null;
    }

    /** Optimal-string-alignment distance: like Levenshtein, but a swap ("gamil") counts as one edit. */
    private static function distance(string $a, string $b): int
    {
        $la = strlen($a);
        $lb = strlen($b);
        if (abs($la - $lb) > 2) {
            return 99;
        }

        $d = [];
        for ($i = 0; $i <= $la; $i++) {
            $d[$i][0] = $i;
        }
        for ($j = 0; $j <= $lb; $j++) {
            $d[0][$j] = $j;
        }

        for ($i = 1; $i <= $la; $i++) {
            for ($j = 1; $j <= $lb; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $cost);
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $d[$la][$lb];
    }
}
