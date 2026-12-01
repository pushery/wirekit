<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * The hash a captcha's ALTCHA script must match.
 *
 * The default address names a fixed version of ALTCHA, and the hash is the `sha384` of that file, so
 * the browser runs it only with exactly that content. A hash belongs to one file: it is given for the
 * default address alone, and an application that loads its own copy names that copy's hash itself.
 *
 * @internal
 */
final class CaptchaScript
{
    /** The address `components.captcha.altcha.script` ships with. */
    public const ALTCHA_ADDRESS = 'https://unpkg.com/altcha@3.5.0/dist/main/altcha.min.js';

    /** The `sha384` of the file at ALTCHA_ADDRESS, as the `integrity` attribute takes it. */
    public const ALTCHA_INTEGRITY = 'sha384-gOM06hLiIE9gqqwEjEvV5X4Qyh1QORVxybHDsnL86ardcb2AyiJHwkEbG+p1agCJ';

    /**
     * The caller's hash, else the configured one, else the default file's hash while the script
     * loads from the default address, else none. An empty hash given on purpose checks nothing.
     */
    public static function altchaIntegrity(string $script, ?string $configured, ?string $given = null): string
    {
        if ($given !== null) {
            return trim($given);
        }

        if ($configured !== null) {
            return trim($configured);
        }

        return $script === self::ALTCHA_ADDRESS ? self::ALTCHA_INTEGRITY : '';
    }
}
