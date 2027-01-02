/**
 * What a field holds that the page did not write: text typed into it while the page's scripts were
 * still loading, or filled back in by the browser after a reload or a step back in the history. A
 * component that writes its own start value into the field would otherwise throw it away.
 *
 * The page's value is the `value` attribute as the browser reads it into a field of this type, which
 * `defaultValue` holds before that reading: a number field takes no text that is not a number, and no
 * field takes a line break.
 */

/**
 * The fields read once already. Alpine runs `init()` again on an element whose `x-data` changed, and
 * by then the component has written into the field itself.
 */
const read = new WeakSet();

/** A valid floating-point number as HTML defines it, the only text a number field holds. */
const NUMBER = /^-?(?:\d+(?:\.\d+)?|\.\d+)(?:[eE][+-]?\d+)?$/;

/**
 * @param {HTMLInputElement|null|undefined} field
 * @returns {string|null} The value entered into the field before its component started, or null when
 *     it holds what the page wrote. A number field that holds text no number can be made of reads as
 *     `''`.
 */
export function enteredValue(field) {
    if (! field || typeof field.defaultValue !== 'string' || read.has(field)) {
        return null;
    }

    read.add(field);

    const written = field.type === 'number'
        ? (NUMBER.test(field.defaultValue) ? field.defaultValue : '')
        : field.defaultValue.replace(/[\r\n]/g, '');

    return field.value !== written || field.validity?.badInput === true ? field.value : null;
}
