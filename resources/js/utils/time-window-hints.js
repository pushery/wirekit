/**
 * Whether a moment of a time window has passed, said when the moment is pointed at.
 *
 * A window writes each moment as a `<time>` with its instant in `datetime`, offset included, and
 * carries the two words the hint takes, in the page's language, as `data-wk-past` and
 * `data-wk-future` (resources/views/components/time-window.blade.php, Support\TimeWindow). One
 * listener for the page reckons the moment against the reader's clock when the pointer comes over
 * it and puts the words in the element's title. The hint asks the server nothing, is right however
 * long the page stays open, and keeps no state in any row.
 *
 * A moment takes no focus, so the hint is the pointer's alone. It repeats what the date says, which
 * every reader has without it.
 */

/** The flag on `window` that keeps a second bundle on the page from listening twice. */
const INSTALLED_FLAG = '__wirekitTimeWindowHints';

/** A window, and a moment in one. */
const WINDOW = '[data-wk-time-window]';
const MOMENT = '[data-wk-time-window] time[datetime]';

/**
 * Put in a moment's title whether it has passed at `now`.
 *
 * @param {Element|null} moment  a `<time>` of a window
 * @param {number} now  milliseconds since the epoch
 * @returns {boolean} whether a title was written
 */
export function sayWhen(moment, now = Date.now()) {
    const owner = moment?.closest?.(WINDOW) ?? null;
    const at = Date.parse(moment?.getAttribute?.('datetime') ?? '');

    if (owner === null || Number.isNaN(at)) {
        return false;
    }

    const words = owner.getAttribute(at < now ? 'data-wk-past' : 'data-wk-future');

    if (! words) {
        return false;
    }

    moment.title = words;

    return true;
}

/** Say it for the moment the pointer came over, if it came over one. */
function onPointerOver(event) {
    const moment = event.target?.closest?.(MOMENT) ?? null;

    if (moment !== null) {
        sayWhen(moment);
    }
}

/**
 * One listener for the page, on the way down, so a component that stops the event cannot keep a
 * moment from its hint.
 */
export function installTimeWindowHints() {
    if (typeof document === 'undefined' || typeof window === 'undefined' || window[INSTALLED_FLAG]) {
        return;
    }

    window[INSTALLED_FLAG] = true;

    document.addEventListener('pointerover', onPointerOver, { capture: true, passive: true });
}

export default installTimeWindowHints;
