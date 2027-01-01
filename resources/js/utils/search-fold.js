import { asciiOfTypedText } from './typed-digits.js';

/**
 * The scripts in which a combining mark makes another letter rather than an accent: a vowel sign in
 * Devanagari or Thai, the voicing mark on a Japanese kana. Kept in step with the server's fold in
 * `scope-switcher`, which builds the text a query is compared with.
 */
const MARKS_MAKE_LETTERS = /[\p{Script=Devanagari}\p{Script=Bengali}\p{Script=Gurmukhi}\p{Script=Gujarati}\p{Script=Oriya}\p{Script=Tamil}\p{Script=Telugu}\p{Script=Kannada}\p{Script=Malayalam}\p{Script=Sinhala}\p{Script=Thai}\p{Script=Lao}\p{Script=Tibetan}\p{Script=Myanmar}\p{Script=Khmer}\p{Script=Hiragana}\p{Script=Katakana}]/u;

/**
 * A run of 31 characters that each combine with what stands before them: every combining
 * mark (`\p{M}`), a code point the engine does not know yet (`\p{Cn}`), the Hangul vowels
 * (U+1161 to U+1175) and final consonants (U+11A8 to U+11C2) and the Kirat Rai vowel signs U+16D67
 * and U+16D68, which are no marks and compose with the character before them. The server reads the
 * same set (`Support\SearchFold`).
 */
const LONG_RUN = /[\p{M}\p{Cn}\u{1161}-\u{1175}\u{11A8}-\u{11C2}\u{16D67}\u{16D68}]{31}/u;

/**
 * Text as a search compares it: accents folded away and lower-cased, so a reader who types
 * `munchen` finds `München` and `istanbul` finds `İstanbul`.
 *
 * NFD splits a letter into its base and its combining marks, and stripping the marks leaves the
 * base. `toLowerCase()` alone turns the Turkish dotted capital into `i` plus a combining dot,
 * which a typed `i` never matches. A table of replacements would be wrong for the next language
 * somebody uses; a letter that is not a base with marks, such as `ß` or `æ`, stays itself.
 *
 * A mark stays where it makes another letter: カ and ガ, कमल and कोमल are different words, and a
 * search for one must not find the other.
 *
 * A digit of any script folds to its ASCII digit and a full-width form to its ASCII character
 * first (utils/typed-digits.js), so a query typed on a Persian keyboard or by an input method in
 * full width finds the same rows as one typed in ASCII.
 *
 * A text that holds 31 or more combining marks in a row is not decomposed, only lower-cased: such a
 * run costs far more time to decompose than its length suggests, and no real word comes near it.
 *
 * @param {unknown} value
 * @returns {string}
 */
export function foldForSearch(value) {
    const text = asciiOfTypedText(value);

    if (LONG_RUN.test(text)) {
        return text.toLowerCase();
    }

    return text
        .normalize('NFD')
        .replace(/(\P{M})(\p{M}+)/gu, (sequence, base) => (MARKS_MAKE_LETTERS.test(base) ? sequence : base))
        .toLowerCase();
}

export default foldForSearch;
