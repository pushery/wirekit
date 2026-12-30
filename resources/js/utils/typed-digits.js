/**
 * The digits a reader types, in whatever script the keyboard writes them.
 *
 * A Persian or an Arabic keyboard types digits of its own script, a Devanagari one its own, and an
 * input method in full width, as Japanese and Chinese ones offer, writes `１２３`. A field that
 * reads digits reads each of them as its digit 0 to 9, so a number, a code or a phone number goes
 * in whichever keyboard typed it. `Support\TypedDigits` reads them the same way on the server.
 */

const DECIMAL_DIGIT = /\p{Nd}/u;

/**
 * One typed character as its ASCII character: the full-width form of an ASCII character as that
 * character, and a decimal digit of any script as its digit 0 to 9, a Persian `۵` or a Devanagari
 * `५` as `5`. Unicode encodes each set of decimal digits as one run of ten, zero first, and some
 * sets stand side by side, so a digit's value is its place in the run of digits around it,
 * counted in tens from the run's start. Any other character comes back as it is.
 *
 * @param {string} ch  one code point
 * @returns {string}
 */
export function asciiOfTyped(ch) {
    const text = String(ch ?? '');
    const code = text.codePointAt(0);

    if (code === undefined) {
        return text;
    }

    if (code >= 0xff01 && code <= 0xff5e) {
        return String.fromCharCode(code - 0xfee0);
    }

    if (code < 0x80 || ! DECIMAL_DIGIT.test(text)) {
        return text;
    }

    let start = code;

    while (start > 0 && DECIMAL_DIGIT.test(String.fromCodePoint(start - 1))) {
        start -= 1;
    }

    return String((code - start) % 10);
}

/**
 * A typed text with each character read by `asciiOfTyped()`.
 *
 * @param {unknown} text
 * @returns {string}
 */
export function asciiOfTypedText(text) {
    return [...String(text ?? '')].map(asciiOfTyped).join('');
}
