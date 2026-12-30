<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * The digits a reader types, in whatever script the keyboard writes them.
 *
 * A Persian or an Arabic keyboard types digits of its own script, and an input method in full
 * width writes `１２３`. Read here, each is its digit 0 to 9, and the full-width form of an ASCII
 * character is that character, the way the fields read them in the browser
 * (`resources/js/utils/typed-digits.js`).
 */
final class TypedDigits
{
    /**
     * The text with each decimal digit of any script as its ASCII digit and each full-width form
     * of an ASCII character as that character. A text that is not UTF-8 comes back as it is.
     */
    public static function ascii(string $text): string
    {
        if (preg_match('/[^\x00-\x7F]/', $text) !== 1) {
            return $text;
        }

        return preg_replace_callback('/[\x{FF01}-\x{FF5E}]|\p{Nd}/u', self::asciiOf(...), $text) ?? $text;
    }

    /**
     * One matched character as its ASCII character.
     *
     * Unicode encodes each set of decimal digits as one run of ten, zero first, and some sets
     * stand side by side, so a digit's value is its place in the run of digits around it, counted
     * in tens from the run's start.
     *
     * @param  array<array-key, string>  $match
     */
    private static function asciiOf(array $match): string
    {
        $character = $match[0] ?? '';
        $code = mb_ord($character, 'UTF-8');

        if ($code === false || $code < 0x80) {
            return $character;
        }

        if ($code >= 0xFF01 && $code <= 0xFF5E) {
            return chr($code - 0xFEE0);
        }

        $start = $code;

        while ($start > 0 && preg_match('/^\p{Nd}$/u', (string) mb_chr($start - 1, 'UTF-8')) === 1) {
            $start--;
        }

        return (string) (($code - $start) % 10);
    }
}
