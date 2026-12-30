/**
 * `wirekit:focus`: the focus goes to the element a response names.
 *
 * An action that removes the control the reader used, a delete in a row of a list or a rename that
 * puts a form in its place, leaves the focus on nothing, and the browser hands it to the start of
 * the page. The action names where it goes instead, from Livewire with
 * `$this->dispatch('wirekit:focus', target: 'tags-heading')`: the id of an element, or a CSS
 * selector for the first element that matches.
 *
 * The element is looked for once the response's markup is written. Livewire sends the event after
 * it has written it, except through a view transition (`wire:transition`), which writes it a frame
 * or two later, so the search waits the same few frames as `wirekit:focus-invalid`. What hides the
 * element opens first, as it does for a rejected field, and the focus then waits until the element
 * takes it.
 *
 * An element that takes no focus of its own, a heading or a list, gets `tabindex="-1"`, which lets
 * a script focus it without putting it in the tab order. A Livewire render removes an attribute its
 * template does not write, and the focus goes with it, so the template writes it; this is the
 * fallback for the response that names the element first.
 *
 * Installed once per page, one listener on `window` that lives as long as the page.
 */
import { focusWhenReady, revealField } from './focus-invalid.js';
import { letItTakeTheFocus, namedElement, targetText } from './named-target.js';

// The three functions an overlay shares with this listener live in `named-target.js`, so that an
// overlay does not carry the listener, and they stay importable from here.
export { letItTakeTheFocus, namedElement, targetText };

/**
 * The installation is remembered on `window`, the one scope a second bundle on the page, or a second
 * evaluation of this one, shares with the first.
 */
const INSTALLED_FLAG = '__wirekitFocusTarget';

/** How many animation frames the search and the focus wait. */
const FRAMES_TO_WAIT = 10;

/**
 * Answer `wirekit:focus` on this page.
 *
 * @param {Window} [win]
 */
export function installFocusTarget(win = typeof window === 'undefined' ? undefined : window) {
    if (! win || win[INSTALLED_FLAG]) {
        return;
    }

    win[INSTALLED_FLAG] = true;

    const nextFrame = typeof win.requestAnimationFrame === 'function'
        ? (callback) => win.requestAnimationFrame(callback)
        : (callback) => setTimeout(callback, 16);

    win.addEventListener('wirekit:focus', (event) => {
        const detail = event && event.detail && typeof event.detail === 'object' ? event.detail : {};
        const target = targetText(detail.target);

        // A target that names nothing does so on every frame, so there is nothing to wait for.
        if (target === null) {
            return;
        }

        const find = (framesLeft) => {
            const el = namedElement(win.document, target);

            if (el) {
                revealField(el);
                letItTakeTheFocus(el);
                // After Alpine's flush, which an opening queued as a microtask of its own.
                queueMicrotask(() => focusWhenReady(el, FRAMES_TO_WAIT, nextFrame));

                return;
            }

            if (framesLeft > 0) {
                nextFrame(() => find(framesLeft - 1));
            }
        };

        find(FRAMES_TO_WAIT);
    });
}
