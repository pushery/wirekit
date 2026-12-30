/**
 * The element a `wirekit:focus` target names, and what lets it take the focus.
 *
 * Read by the page's listener for the event (`utils/focus-target.js`) and by every overlay, which
 * hands the focus to the same element when it closes after the event (`utils/overlay.js`). Kept
 * apart from the listener so that an overlay carries these three functions and nothing of the
 * listener or of `wirekit:focus-invalid`.
 */

/**
 * The element `target` names in `doc`: the one with that id, or else the first that matches it as a
 * selector. A text that is neither, such as an id that starts with a digit written with `#`, names
 * nothing.
 *
 * @param {Document} doc
 * @param {unknown} target
 * @returns {HTMLElement|null}
 */
export function namedElement(doc, target) {
    if (typeof target !== 'string' || target.trim() === '') {
        return null;
    }

    const byId = doc.getElementById(target);

    if (byId) {
        return byId;
    }

    try {
        return doc.querySelector(target);
    } catch {
        return null;
    }
}

/**
 * The text a target names. Livewire's `dispatch('wirekit:focus', target: $tag->id)` sends an integer
 * as a number, and a number names the element whose id is its digits, as an event's name does in
 * `utils/same-name.js`. A blank text, and any other value, names nothing.
 *
 * @param {unknown} target
 * @returns {string|null}
 */
export function targetText(target) {
    if (typeof target === 'number') {
        return Number.isFinite(target) ? String(target) : null;
    }

    return typeof target === 'string' && target.trim() !== '' ? target : null;
}

/**
 * Give an element that takes no focus of its own `tabindex="-1"`. One that does, a button or a link,
 * keeps its place in the tab order, which an attribute of -1 would take from it.
 *
 * @param {HTMLElement} el
 * @returns {HTMLElement}
 */
export function letItTakeTheFocus(el) {
    if (el.tabIndex < 0 && ! el.hasAttribute('tabindex')) {
        el.setAttribute('tabindex', '-1');
    }

    return el;
}
