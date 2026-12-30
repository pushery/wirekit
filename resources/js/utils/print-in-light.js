/**
 * A dark page prints in its light colors.
 *
 * Dark mode draws light text on a dark background. A browser prints no backgrounds unless the
 * reader asks for them, so the light text would stand on white paper, almost white on white. Before
 * the page prints, every `.dark` comes off, the root element's and that of every dark part, and the
 * page's light colors apply, those of the application's own theme included. After printing each
 * comes back where it was. While the page is on paper, a `.dark` a script adds, a theme switch
 * starting up or a part the server renders again, comes off as well and goes back afterwards.
 *
 * The print events start it, and so does the print media type, which a browser that renders a
 * page to PDF can switch to without sending the events.
 *
 * The root element can decide otherwise with `data-wk-theme-print`. `light` puts the page on paper
 * as it starts and keeps it there, for a page a server renders to PDF without either signal.
 * `screen` prints the page in the modes it shows.
 *
 * Installed once per page: the flag lives on `window`, the one scope that two copies of the bundle
 * on one page share.
 */

const INSTALLED_FLAG = '__wirekitPrintInLight';

/** The class that switches a subtree to dark mode. */
const DARK = 'dark';

/**
 * What the root element asks for, read when it counts: a `wire:navigate` visit gives the root the
 * attributes of the new page.
 *
 * @param {Document} doc
 * @returns {'light'|'screen'|null}
 */
function rootWish(doc) {
    const root = doc.documentElement;
    const value = root && typeof root.getAttribute === 'function' ? root.getAttribute('data-wk-theme-print') : null;

    return value === 'light' || value === 'screen' ? value : null;
}

/**
 * The page on paper and back.
 *
 * @param {Document} doc
 * @param {typeof MutationObserver|undefined} Observer
 */
export function paperSwitch(doc, Observer) {
    const taken = new Set();
    let observer = null;
    let onPaper = false;

    const take = (el) => {
        if (el && el.classList && el.classList.contains(DARK)) {
            el.classList.remove(DARK);
            taken.add(el);
        }
    };

    // An element and every dark element inside it: `querySelectorAll()` leaves the element itself out.
    const takeWithin = (node) => {
        take(node);

        if (node && typeof node.querySelectorAll === 'function') {
            node.querySelectorAll('.' + DARK).forEach(take);
        }
    };

    return {
        get onPaper() {
            return onPaper;
        },

        toPaper() {
            if (onPaper || ! doc.documentElement) {
                return;
            }

            onPaper = true;
            takeWithin(doc.documentElement);

            if (typeof Observer === 'function') {
                observer = new Observer((records) => {
                    for (const record of records) {
                        if (record.type === 'attributes') {
                            take(record.target);
                        } else {
                            record.addedNodes.forEach(takeWithin);
                        }
                    }
                });

                observer.observe(doc.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['class'] });
            }
        },

        toScreen() {
            if (! onPaper) {
                return;
            }

            onPaper = false;

            if (observer) {
                observer.disconnect();
                observer = null;
            }

            taken.forEach((el) => el.classList.add(DARK));
            taken.clear();
        },
    };
}

/**
 * Print the page in light colors.
 *
 * @param {Window} [win]
 */
export function installPrintInLight(win = typeof window === 'undefined' ? undefined : window) {
    const doc = win ? win.document : undefined;

    if (! win || ! doc || win[INSTALLED_FLAG]) {
        return;
    }

    win[INSTALLED_FLAG] = true;

    const paper = paperSwitch(doc, win.MutationObserver);
    const before = () => {
        if (rootWish(doc) !== 'screen') {
            paper.toPaper();
        }
    };
    const after = () => {
        if (rootWish(doc) !== 'light') {
            paper.toScreen();
        }
    };

    if (typeof win.addEventListener === 'function') {
        win.addEventListener('beforeprint', before);
        win.addEventListener('afterprint', after);
    }

    const media = typeof win.matchMedia === 'function' ? win.matchMedia('print') : null;

    if (media && typeof media.addEventListener === 'function') {
        media.addEventListener('change', (event) => (event.matches ? before() : after()));
    }

    // A visit with `wire:navigate` keeps the document, so the new page's wish takes over here.
    if (typeof doc.addEventListener === 'function') {
        doc.addEventListener('livewire:navigated', () => (rootWish(doc) === 'light' ? paper.toPaper() : paper.toScreen()));
    }

    if (rootWish(doc) === 'light') {
        paper.toPaper();
    }
}

export default installPrintInLight;
