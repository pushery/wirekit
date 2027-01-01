<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Normalizer;
use Stringable;

/**
 * Text as a search of the kit compares it: accents folded away and lower-cased, so a reader who
 * types `munchen` finds `München` and `istanbul` finds `İstanbul`.
 *
 * The rule of `foldForSearch()` in the browser, so a query folded there and a row folded here meet:
 * the text is decomposed (NFD), the combining marks after a base letter are dropped, and the rest
 * is lower-cased. A mark stays where it makes another letter rather than an accent, a vowel sign
 * in Devanagari or Thai or the voicing mark on a kana, and a letter that is no base with marks,
 * such as `ß`, stays itself.
 *
 * A digit of any script folds to its ASCII digit and a full-width form to its ASCII character
 * first (`TypedDigits`), as the browser folds them.
 *
 * A text that holds 31 or more combining marks in a row is not decomposed, only lower-cased. Such a
 * run costs far more time to decompose than its length suggests, and no real word comes near it: the
 * Stream-Safe Text Format of Unicode Standard Annex #15 allows 30.
 *
 * Not `iconv()` with `//TRANSLIT`: what it writes depends on the platform, and on some it turns
 * `München` into `M"unchen`, a character nobody types. Without the intl extension the text is only
 * lower-cased: an accented row is then found by typing its accent.
 */
final class SearchFold
{
    /** The scripts in which a combining mark makes another letter. */
    private const MARKS_MAKE_LETTERS = '/[\p{Devanagari}\p{Bengali}\p{Gurmukhi}\p{Gujarati}\p{Oriya}\p{Tamil}\p{Telugu}\p{Kannada}\p{Malayalam}\p{Sinhala}\p{Thai}\p{Lao}\p{Tibetan}\p{Myanmar}\p{Khmer}\p{Hiragana}\p{Katakana}]/u';

    /**
     * A run of 31 characters that each combine with what stands before them. The browser
     * reads the same set (`resources/js/utils/search-fold.js`). Its parts:
     *
     * - `\p{M}`: every combining mark.
     * - `\p{Cn}`: a code point the regex engine does not know yet, which the intl extension may
     *   already treat as a mark, as U+0897.
     * - U+1161 to U+1175: the Hangul vowels, no marks, which compose with the character before them.
     * - U+11A8 to U+11C2: the Hangul final consonants, which do the same.
     * - U+16D67 and U+16D68: the two Kirat Rai vowel signs, which do the same.
     */
    private const LONG_RUN = '/[\p{M}\p{Cn}\x{1161}-\x{1175}\x{11A8}-\x{11C2}\x{16D67}\x{16D68}]{31}/u';

    public static function text(string|Stringable|null $value): string
    {
        $text = TypedDigits::ascii((string) $value);

        // 0 is a text read to its end without such a run. A text the pattern cannot read, one that is
        // not UTF-8, is not decomposed either.
        if (class_exists(Normalizer::class) && preg_match(self::LONG_RUN, $text) === 0) {
            $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);

            if (is_string($decomposed)) {
                $text = (string) preg_replace_callback(
                    '/(\P{M})(\p{M}+)/u',
                    static fn (array $mark): string => preg_match(self::MARKS_MAKE_LETTERS, $mark[1]) === 1 ? $mark[0] : $mark[1],
                    $decomposed,
                );
            }
        }

        return mb_strtolower($text);
    }
}
