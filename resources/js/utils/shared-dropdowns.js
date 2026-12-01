/**
 * The shared dropdowns on the page, by name, and the names their values may carry.
 *
 * A shared dropdown draws its panel once for a whole list, and the trigger of each row stands
 * outside it, so no Alpine scope reaches from a trigger to the dropdown it opens. The dropdown
 * enters itself here when it starts and leaves when it ends, and a trigger asks for it by name at
 * the moment it is used, at a click or a key. The order in which the two start therefore does not
 * matter, and a Livewire render that rebuilds one of them finds the other where it was.
 */

/** A name an entry reads: a JavaScript identifier, with neither `$` nor `_` in front. */
const NAME = /^[A-Za-z][A-Za-z0-9_]*$/;

/**
 * The names a value may not take. The first group are the members of the dropdown component,
 * which the scope of the values stands in front of: an entry calling `close()` would reach a value
 * of that name instead. The rest are words a JavaScript expression reads as part of the language.
 * `Support\DropdownValues` refuses the same names on the server, and a test holds the two lists
 * and the component's members together.
 */
export const REFUSED_NAMES = new Set([
    'isOpen', 'open', 'panelId', 'init', 'destroy', 'preparePanel', 'toggle', 'show', 'close',
    'handleKeydown', 'openFrom', 'closeOutside', 'closeOnEntry',
    'arguments', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'debugger',
    'default', 'delete', 'do', 'else', 'enum', 'eval', 'export', 'extends', 'false', 'finally',
    'for', 'function', 'if', 'implements', 'import', 'in', 'Infinity', 'instanceof', 'interface',
    'let', 'NaN', 'new', 'null', 'package', 'private', 'protected', 'public', 'return', 'static',
    'super', 'switch', 'this', 'throw', 'true', 'try', 'typeof', 'undefined', 'var', 'void',
    'while', 'with', 'yield',
]);

const dropdowns = new Map();

/**
 * Enter a shared dropdown under its name. Returns the function that takes it out again, which
 * leaves a dropdown alone that has entered under the same name since.
 *
 * @param {string} name
 * @param {object} dropdown the dropdown's Alpine scope
 * @returns {() => void}
 */
export function registerSharedDropdown(name, dropdown) {
    if (typeof name !== 'string' || name === '' || ! dropdown) {
        return () => {};
    }

    dropdowns.set(name, dropdown);

    return () => {
        if (dropdowns.get(name) === dropdown) {
            dropdowns.delete(name);
        }
    };
}

/**
 * The shared dropdown of a name, or null.
 *
 * @param {string} name
 * @returns {object|null}
 */
export function sharedDropdown(name) {
    return typeof name === 'string' ? (dropdowns.get(name) ?? null) : null;
}

/**
 * The values a trigger may hand over: the entries of a plain object whose names an entry can
 * read. Anything else is dropped here; the server has already refused it in development.
 *
 * @param {unknown} values
 * @returns {Record<string, unknown>}
 */
export function acceptedValues(values) {
    if (! values || typeof values !== 'object' || Array.isArray(values)) {
        return {};
    }

    const accepted = {};

    for (const [name, value] of Object.entries(values)) {
        if (NAME.test(name) && ! REFUSED_NAMES.has(name)) {
            accepted[name] = value;
        }
    }

    return accepted;
}
