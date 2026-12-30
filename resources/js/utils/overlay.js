/**
 * Shared overlay utilities for WireKit Modal and Drawer.
 *
 * Provides scroll lock, event handling, wire:model sync, and SPA cleanup.
 * Both Modal and Drawer share identical logic for these concerns.
 */
import { createFocusTrap } from './focus-trap.js';
import { letItTakeTheFocus, namedElement, targetText } from './named-target.js';
import { createDiscardGuard } from './discard-guard.js';
import { isComposing } from './ime.js';
import { keepLazyEntriesThroughRenders } from './lazy-entries.js';
import { buildLazyPanel, lazyPanelTemplate } from './lazy-panel.js';
import { watchCurrent } from './watch-current.js';
import { sameName } from './same-name.js';

/**
 * Global scroll lock reference counter.
 * Tracks how many overlays currently hold a scroll lock so that
 * body overflow is only restored when all overlays are closed.
 */
let scrollLockCount = 0;
// Snapshot of style values we mutated, so unlockScroll can restore the page
// to its exact pre-lock state instead of clearing inline styles the developer
// might have relied on.
let scrollLockSnapshot = null;

/**
 * Global active-overlay stack — supports modal-over-modal layering.
 *
 * Push on show, pop on close. The topmost entry (last in array) is the
 * overlay that should respond to ESC and carry `aria-modal="true"` —
 * any open overlay below it is "behind" the topmost in the user's
 * visual + interaction hierarchy and should not react to ESC (otherwise
 * one ESC press cascades through every open modal at once).
 *
 * Required because each Blade overlay registers its own window-level
 * `keydown.escape` listener (the listener is window-level so Escape works
 * before the focus trap is armed; once armed, focus-trap listens on the
 * document as well). With two open modals, two
 * window listeners both fire on a single ESC — without this stack guard
 * both modals would close instead of just the top one.
 *
 * The guard alone does not hold once a trap is armed. The trap of the top
 * overlay closes it on `document`, before the window hears the key, and that
 * close makes the one below topmost within the same press. The window
 * listener therefore also leaves alone a press that is already handled
 * (`onWindowEscape`), and the trap marks the press it acts on.
 */
const overlayStack = [];

function pushOverlay(token) {
    overlayStack.push(token);
}

function popOverlay(token) {
    const idx = overlayStack.lastIndexOf(token);
    if (idx !== -1) overlayStack.splice(idx, 1);
}

export function isTopmostOverlay(token) {
    return overlayStack.length > 0 && overlayStack[overlayStack.length - 1] === token;
}

/**
 * Whether the overlay that answers `showEvent` for `name` is open.
 *
 * A trigger that opens an overlay by name has no handle on it, so it asks the stack, which holds
 * every open overlay and announces each change with `wirekit-overlay-stack-changed`. The event is
 * part of the question because a modal and a drawer may share a name and still be two overlays.
 *
 * @param {string} showEvent - the event the overlay opens on, such as 'wirekit-drawer-show'
 * @param {string} name - the overlay's `name`
 * @returns {boolean}
 */
export function isNamedOverlayOpen(showEvent, name) {
    return name !== '' && overlayStack.some((token) => token.showEvent === showEvent && sameName(name, token.name));
}

/**
 * Broadcast a stack-changed event so every mounted overlay refreshes its
 * `isTopmost` flag. Each Alpine instance listens to this on init and
 * re-evaluates `isTopmostOverlay(stackToken)` against its own token —
 * cheap O(N) over open overlays, fires only when the stack mutates.
 */
function broadcastStackChange() {
    window.dispatchEvent(new CustomEvent('wirekit-overlay-stack-changed'));
}

/**
 * Whether the engine keeps a scrollbar's gutter once the scrollbar is gone: `scrollbar-gutter`, in
 * Chrome 94, Firefox 97 and Safari 18.2. Below that the lock pads the body instead.
 *
 * @returns {boolean}
 */
function keepsGutter() {
    return typeof CSS !== 'undefined' && typeof CSS.supports === 'function' && CSS.supports('scrollbar-gutter', 'stable');
}

/**
 * Whether the root reads from the left. Without a computed style to ask, as outside a browser, it
 * counts as the default direction.
 *
 * @param {HTMLElement} root
 * @returns {boolean}
 */
function readsFromTheLeft(root) {
    return typeof window.getComputedStyle !== 'function' || window.getComputedStyle(root).direction !== 'rtl';
}

/**
 * The body's first child that stands in its flow, or null.
 *
 * Its top is where the page's content starts. A child that is hidden, floated or positioned out of
 * the flow is passed over, and so is a sticky one, which stands where the scroll put it rather than
 * where the flow did, and an empty one, through which the margins around it collapse.
 *
 * @param {HTMLElement} body
 * @returns {Element|null}
 */
function firstChildInTheFlow(body) {
    for (const child of Array.from(body.children ?? [])) {
        if (typeof child.getBoundingClientRect !== 'function') {
            continue;
        }
        const style = window.getComputedStyle(child);
        if (style.display !== 'none' && style.display !== 'contents' && style.float === 'none'
            && (style.position === 'static' || style.position === 'relative')
            && child.getBoundingClientRect().height > 0) {
            return child;
        }
    }

    return null;
}

/**
 * What the flow gives the body, read before the lock takes the body out of it.
 *
 * A fixed body keeps its place on the inline axis and nothing else of what the flow gave it. A
 * width of 100% counts from the viewport rather than from the root's content box, so the root's
 * padding and the body's own margins would add to it; an automatic margin resolves to zero, so a
 * body centered by its margins would move to the start of the line; and the root's padding no longer
 * stands above it, nor does the body's top margin still collapse with its first child's. So the lock
 * reads, while the body stands in the flow, its width, its margins as lengths, and where its content
 * starts. Where an engine answers none of this, as outside a browser, there is nothing to read, and
 * the lock gives the body the width of the viewport.
 *
 * @param {HTMLElement} body
 * @returns {{ width: number, marginLeft: number, marginRight: number, paddingRight: number, anchor: Element, anchorTop: number }|null}
 */
function bodyInTheFlow(body) {
    if (typeof window.getComputedStyle !== 'function' || typeof body.getBoundingClientRect !== 'function') {
        return null;
    }
    const style = window.getComputedStyle(body);
    const [marginLeft, marginRight, paddingRight] = [style.marginLeft, style.marginRight, style.paddingRight].map(parseFloat);
    const width = body.getBoundingClientRect().width;
    if (! [width, marginLeft, marginRight, paddingRight].every(Number.isFinite)) {
        return null;
    }
    const anchor = firstChildInTheFlow(body) ?? body;

    return { width, marginLeft, marginRight, paddingRight, anchor, anchorTop: anchor.getBoundingClientRect().top };
}

/**
 * Give the fixed body back what the flow gave it, so the page stands where it stood.
 *
 * The lock does not model the cascade: it reads where the fixed body went and moves it back by the
 * difference, once, while it pins the page.
 *
 * @param {HTMLElement} body
 * @param {NonNullable<ReturnType<typeof bodyInTheFlow>>} flow
 * @param {number} lent The padding the lock added at the end of the line for a scrollbar it hid.
 */
function keepTheBodyInPlace(body, flow, lent) {
    // A fixed box resolves an automatic margin to zero, so a body centered by its margins keeps them
    // as the lengths the flow gave them.
    if (flow.marginLeft !== 0) {
        body.style.marginLeft = `${flow.marginLeft}px`;
    }
    if (flow.marginRight !== 0) {
        body.style.marginRight = `${flow.marginRight}px`;
    }
    // The body keeps its width, and takes in the padding lent for a hidden scrollbar on top of it.
    // What it gained over that comes off a percentage, so it still follows the viewport while the lock
    // holds, as a turned phone resizes it.
    const gained = body.getBoundingClientRect().width - (flow.width + lent);
    if (Math.abs(gained) > 0.01) {
        body.style.width = gained > 0 ? `calc(100% - ${gained}px)` : `calc(100% + ${-gained}px)`;
    }
    // Where the content starts depends on what stands above the body and on whether its top margin
    // collapsed with its first child's, which a fixed body no longer does. The body moves back by as
    // much as its content moved.
    const moved = flow.anchor.getBoundingClientRect().top - flow.anchorTop;
    if (Math.abs(moved) > 0.01) {
        body.style.top = `${parseFloat(body.style.top) - moved}px`;
    }
}

/**
 * Engage scroll lock on <body>.
 *
 * Two compounding browser quirks force this to be more than a one-line
 * `overflow: hidden`:
 *
 *  1. **Scrollbar layout shift.** Removing the page's vertical scrollbar
 *     widens the viewport by the scrollbar's gutter (~15px on Windows /
 *     classic macOS scrollbars; 0px on macOS auto-hiding scrollbars).
 *     Without compensation the page's content visibly jumps when an
 *     overlay opens, then jumps back on close.
 *     Fix: where the browser can keep a scrollbar's gutter after the
 *     scrollbar is gone (`scrollbar-gutter`), the root keeps it while
 *     locked. The browser holds the gutter on the side it draws the
 *     scrollbar on, in either reading direction, so neither the page nor a
 *     surface pinned to the viewport moves. Below that, `padding-right:
 *     scrollbarWidth` on <body> keeps the page's width.
 *
 *  2. **iOS Safari ignores overflow:hidden on <body>.** A long-standing
 *     WebKit bug — touch scrolling continues to drag the page behind the
 *     overlay. Fix: position:fixed + capture-and-restore scrollY pattern.
 *     This pins the document at its current scroll position; on unlock
 *     we restore both the inline styles and scroll back to the captured
 *     position so the page reads as if nothing happened.
 *
 *  3. **A fixed body leaves the flow.** It keeps its place on the inline
 *     axis and loses the rest of what the flow gave it: its width counts
 *     from the viewport, an automatic margin turns to zero, and the root's
 *     padding no longer stands above it. Fix: the lock reads the body in
 *     the flow before it pins it, and gives that back (`bodyInTheFlow`,
 *     `keepTheBodyInPlace`), so a page whose root carries padding or whose
 *     body keeps a margin stands where it stood.
 */
/*
 * Exported so a component with its own overlay machinery can still share this counter.
 *
 * The count is the whole point. Two overlays open at once, each with its own idea of the
 * body's overflow, is how a page ends up scrollable behind a modal or frozen after the last
 * one closed — `command-palette` carries a comment about exactly that failure, from when it
 * wrote the empty string unconditionally on close. A second, independent lock elsewhere in
 * the codebase would reintroduce it, so the helper is shared rather than copied.
 */
export function lockScroll() {
    if (scrollLockCount === 0) {
        const root = document.documentElement;
        const scrollY = window.scrollY || root.scrollTop;
        // Scrollbar width: difference between visual viewport (window.innerWidth,
        // includes scrollbar gutter) and document layout width (clientWidth,
        // excludes scrollbar gutter). 0px for users on auto-hiding scrollbars
        // (macOS default, mobile) — the no-op path stays a no-op.
        const scrollbarWidth = window.innerWidth - root.clientWidth;
        // Kept by the browser, the gutter stays where the scrollbar stood, so nothing on the page
        // moves and no pinned surface needs `--wk-scrollbar-inset`.
        const keepGutter = scrollbarWidth > 0 && keepsGutter();
        // Read before anything below changes the page.
        const flow = bodyInTheFlow(document.body);

        scrollLockSnapshot = {
            scrollY,
            bodyOverflow: document.body.style.overflow,
            bodyPosition: document.body.style.position,
            bodyTop: document.body.style.top,
            bodyWidth: document.body.style.width,
            bodyPaddingRight: document.body.style.paddingRight,
            bodyMarginLeft: document.body.style.marginLeft,
            bodyMarginRight: document.body.style.marginRight,
            // Whether the gutter below was published, and what the root carried inline before.
            publishedInset: false,
            rootInset: root.style.getPropertyValue?.('--wk-scrollbar-inset') ?? '',
            // Whether the lock reserved the gutter, and what the root carried inline before.
            reservedGutter: false,
            rootGutter: root.style.getPropertyValue?.('scrollbar-gutter') ?? '',
        };

        // A root that reserves its gutter already keeps it as it is.
        if (keepGutter && window.getComputedStyle(root).getPropertyValue('scrollbar-gutter') === 'auto') {
            root.style.setProperty('scrollbar-gutter', 'stable');
            scrollLockSnapshot.reservedGutter = true;
        }

        document.body.style.overflow = 'hidden';
        // iOS Safari fix: position:fixed pins the body where it is; without
        // top:-scrollY the page jumps to top:0 the moment we apply position:fixed.
        document.body.style.position = 'fixed';
        document.body.style.top = `-${scrollY}px`;
        document.body.style.width = '100%';
        const lent = scrollbarWidth > 0 && ! keepGutter ? scrollbarWidth : 0;
        if (lent > 0) {
            // On top of the body's own padding, which the content keeps.
            document.body.style.paddingRight = `${(flow?.paddingRight ?? 0) + lent}px`;
            // A pinned surface is laid out against the viewport, and a classic scrollbar on the
            // document sits outside that box. With the scrollbar gone the box widens by the gutter,
            // and every surface pinned to the inline end would move toward the edge for as long as
            // the overlay is open. They fold `--wk-scrollbar-inset` into their offset, so the
            // gutter published here keeps them where they were. The token is a gutter at the end of
            // the line, and the document's gutter stands there only on a page that reads from the
            // left, so a page that reads from the right lends nothing.
            if (typeof document.documentElement.style.setProperty === 'function' && readsFromTheLeft(root)) {
                document.documentElement.style.setProperty('--wk-scrollbar-inset', `${scrollbarWidth}px`);
                scrollLockSnapshot.publishedInset = true;
            }
        }
        if (flow) {
            keepTheBodyInPlace(document.body, flow, lent);
        }
    }
    scrollLockCount++;
}

export function unlockScroll() {
    scrollLockCount = Math.max(0, scrollLockCount - 1);
    if (scrollLockCount === 0 && scrollLockSnapshot) {
        const { scrollY, bodyOverflow, bodyPosition, bodyTop, bodyWidth, bodyPaddingRight, bodyMarginLeft, bodyMarginRight, publishedInset, rootInset, reservedGutter, rootGutter } = scrollLockSnapshot;
        // Restore the inline-style values we captured at lock time. Setting
        // them back to '' (empty string) where the developer had no inline
        // style preserves the cascade — class-based overrides keep working.
        document.body.style.overflow = bodyOverflow;
        document.body.style.position = bodyPosition;
        document.body.style.top = bodyTop;
        document.body.style.width = bodyWidth;
        document.body.style.paddingRight = bodyPaddingRight;
        document.body.style.marginLeft = bodyMarginLeft;
        document.body.style.marginRight = bodyMarginRight;
        // The root's own inline value comes back, or none: a gutter an application published for
        // an inner scroll container is its answer, and the lock only lent the token.
        if (publishedInset) {
            if (rootInset) {
                document.documentElement.style.setProperty('--wk-scrollbar-inset', rootInset);
            } else {
                document.documentElement.style.removeProperty('--wk-scrollbar-inset');
            }
        }
        if (reservedGutter) {
            if (rootGutter) {
                document.documentElement.style.setProperty('scrollbar-gutter', rootGutter);
            } else {
                document.documentElement.style.removeProperty('scrollbar-gutter');
            }
        }
        // Restore scroll position before iOS-style position:fixed was applied.
        // window.scrollTo with `behavior: 'instant'` to avoid an animated
        // jump on close; the user's mental model is "nothing visibly moved".
        window.scrollTo({ top: scrollY, left: 0, behavior: 'instant' });
        scrollLockSnapshot = null;
    }
}

/**
 * The page behind a page-level modal overlay is inert.
 *
 * `aria-modal="true"` tells assistive technology that nothing outside the dialog exists, and the
 * focus trap keeps Tab inside it. Neither stops a pointer, a touch or a screen reader that does not
 * honor `aria-modal` from reaching the page behind; `inert` does. While a page-level modal overlay
 * is open, every element outside the overlay root and outside a toast region is inert. The overlay
 * root stays reachable because it holds the dialog's own backdrop and every panel the dialog opens
 * (a dropdown, a tooltip, a date picker). A toast region stays reachable because a reader has to
 * hear an announcement made while a dialog is open.
 *
 * Not focus-trap's own `isolateSubtrees`, which isolates the trapped panel alone: it would make the
 * dialog's backdrop inert, and with it every panel the dialog opens into the overlay root.
 *
 * Counted like the scroll lock, so the page comes back only when the last of them closes, and only
 * the attributes set here are taken off again: an element the page made inert on its own stays
 * inert. While the count is held, an element added to the page outside the kept regions is made
 * inert as well, so content a morph inserts behind the dialog does not become the way around it,
 * and an `inert` a framework's patch takes off an element is put back.
 */
let pageInertCount = 0;
let pageInertApplied = new Set();
let pageInertWatcher = null;

// Elements a holder asked to keep reachable besides the overlay root and toast regions: the
// parts of a dialog rendered in place, such as the app shell's drawer and its backdrop. Counted
// per element, because the same drawer can be held again before a release has run.
const pageInertKeptElements = new Map();

// What stays reachable behind a page-level modal overlay: the overlays, the toasts, and the status
// region a busy control speaks through (utils/busy-announcer.js), so a wait started in a dialog is
// still heard.
const PAGE_INERT_KEEP = '#wk-overlay-root, [data-wk-toast-region], [data-wk-busy-announcer], [data-wk-alert-announcer]';

// Elements that render nothing a reader can reach; an attribute on them would change nothing.
const PAGE_INERT_SKIP = new Set(['SCRIPT', 'STYLE', 'TEMPLATE', 'LINK', 'META', 'NOSCRIPT']);

/**
 * Whether an element renders in the overlay root, which is what makes an overlay page-level: an
 * overlay rendered in place, such as one in a preview, leaves the page around it alone.
 *
 * @param {Element|null|undefined} el
 * @returns {boolean}
 */
export function inOverlayRoot(el) {
    return Boolean(el && typeof el.closest === 'function' && el.closest('#wk-overlay-root'));
}

function inertOutsideKeptRegions() {
    const kept = [...document.querySelectorAll(PAGE_INERT_KEEP), ...pageInertKeptElements.keys()];

    // The ancestors of a kept element stay reachable, or the kept element would be inert with
    // them; their other children are what becomes inert.
    const path = new Set();

    for (const el of kept) {
        for (let node = el.parentElement; node; node = node.parentElement) {
            path.add(node);
        }
    }

    const visit = (parent) => {
        for (const child of Array.from(parent.children ?? [])) {
            if (kept.includes(child) || PAGE_INERT_SKIP.has(child.tagName)) {
                continue;
            }

            if (path.has(child)) {
                visit(child);
            } else if (! child.hasAttribute('inert')) {
                child.setAttribute('inert', '');
                pageInertApplied.add(child);
            }
        }
    };

    visit(document.body);
}

/**
 * Take one of the counted holds that keep the page behind a modal overlay inert. Returns whether a
 * hold was taken: none is without a document, so a caller releases only what it holds.
 *
 * A dialog rendered in place names the elements of its own that have to stay reachable, and gives
 * the same list back on release. They count only for the hold that makes the page inert: a panel
 * handed over while the page is inert already is not taken out of it again.
 *
 * @param {Element[]} [keep]
 * @returns {boolean}
 */
export function holdPageInert(keep = []) {
    // Guarded rather than assumed: a unit harness hands a factory a `document` with only the
    // fields its case needs, and a hold on a document that cannot be walked holds nothing.
    if (typeof document === 'undefined' || ! document.body || typeof document.querySelectorAll !== 'function') {
        return false;
    }

    for (const el of keep) {
        if (el) {
            pageInertKeptElements.set(el, (pageInertKeptElements.get(el) ?? 0) + 1);
        }
    }

    if (pageInertCount === 0) {
        inertOutsideKeptRegions();

        // No body, nothing to watch: observing null throws, and a throw here would end the
        // bundle's evaluation.
        if (document.body && typeof MutationObserver === 'function') {
            pageInertWatcher = new MutationObserver((records) => {
                let behind = false;

                for (const record of records) {
                    if (record.type === 'attributes') {
                        // A framework that patches an element against its own markup takes off
                        // an attribute the markup does not carry, which is what Livewire's morph
                        // does to a component root beside the dialog. Put it back.
                        if (pageInertApplied.has(record.target) && ! record.target.hasAttribute('inert')) {
                            record.target.setAttribute('inert', '');
                        }

                        continue;
                    }

                    // A change inside the overlay root or a toast region is the dialog or a
                    // toast at work, and a change inside an inert element is inert already.
                    // Anything else may have added an element behind the dialog.
                    if (record.addedNodes.length > 0
                        && ! (typeof record.target.closest === 'function'
                            && record.target.closest(`${PAGE_INERT_KEEP}, [inert]`))) {
                        behind = true;
                    }
                }

                if (behind) {
                    inertOutsideKeptRegions();
                }
            });
            pageInertWatcher.observe(document.body, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['inert'],
            });
        }
    }

    pageInertCount++;

    return true;
}

/**
 * Give back one hold, with the elements it asked to keep. The last one takes off every `inert` the
 * holds set, and nothing else.
 *
 * @param {Element[]} [keep]
 */
export function releasePageInert(keep = []) {
    if (pageInertCount === 0) {
        return;
    }

    for (const el of keep) {
        const count = el ? pageInertKeptElements.get(el) : undefined;

        if (count === 1) {
            pageInertKeptElements.delete(el);
        } else if (count !== undefined) {
            pageInertKeptElements.set(el, count - 1);
        }
    }

    pageInertCount--;

    if (pageInertCount > 0) {
        return;
    }

    if (pageInertWatcher) {
        pageInertWatcher.disconnect();
        pageInertWatcher = null;
    }

    for (const el of pageInertApplied) {
        el.removeAttribute('inert');
    }

    pageInertApplied = new Set();
}

// The trigger whose show event is being dispatched right now, see `dispatchFromTrigger()`.
let triggerOfShow = null;

/**
 * Send a show event on behalf of a trigger, which the overlay that opens then takes as its opener.
 *
 * The trigger goes beside the event rather than in its detail: the detail travels wherever the
 * event does, into the payload of a Livewire listener among others, and an element does not
 * serialize. The overlay's listener runs while the event is being dispatched, so it finds the
 * trigger here, and a show event sent from anywhere else finds none.
 *
 * @param {HTMLElement|null} trigger
 * @param {Event} event
 */
export function dispatchFromTrigger(trigger, event) {
    const previous = triggerOfShow;
    triggerOfShow = trigger ?? null;

    try {
        window.dispatchEvent(event);
    } finally {
        triggerOfShow = previous;
    }
}

/** What a click or a tap lands on in a trigger: the control under the pointer in a wrapper. */
const OPENER_CONTROL = 'a[href], button, input, select, textarea, summary, [tabindex]';

/**
 * The control an event was sent from: the button whose click handler called `$dispatch`, which
 * WebKit leaves unfocused after the click. Only a target that is a control itself counts. An
 * event sent from the window, as `window.dispatchEvent` sends one, or from the root of a
 * component names none, and the element that holds the focus stays the better answer there.
 *
 * @param {Event|null|undefined} event
 * @returns {Element|null}
 */
export function controlThatSent(event) {
    const target = event?.target;

    return target && typeof target.matches === 'function' && target.isConnected && target.matches(OPENER_CONTROL)
        ? target
        : null;
}

/**
 * The element an overlay is opened from: the one a trigger handed over, the control a click on a
 * wrapper around it landed on, or else whatever holds the focus.
 *
 * @param {HTMLElement|Event|null} from
 * @returns {Element|null}
 */
export function openerOf(from) {
    const focused = typeof document !== 'undefined' ? document.activeElement : null;

    if (from && typeof from.focus === 'function') {
        return from.isConnected ? from : focused;
    }

    const control = typeof from?.target?.closest === 'function' ? from.target.closest(OPENER_CONTROL) : null;

    if (control && control.isConnected && (from.currentTarget?.contains?.(control) ?? true)) {
        return control;
    }

    return focused;
}

/**
 * Create shared overlay behavior for Modal and Drawer Alpine components.
 *
 * @param {Object} options - Overlay configuration
 * @param {string} options.name - Unique overlay identifier
 * @param {boolean} options.dismissible - Whether ESC/backdrop close is allowed
 * @param {string} options.showEvent - Event name for showing (e.g. 'wirekit-modal-show')
 * @param {string} options.closeEvent - Event name for closing (e.g. 'wirekit-modal-close')
 * @param {boolean} [options.escapeAlwaysCloses=false] - When true, ESC always
 *   closes the overlay regardless of `dismissible`. Used by `alert-dialog`:
 *   non-dismissible alert-dialogs still need an escape path so keyboard users
 *   aren't trapped (backdrop click stays gated by `dismissible` for the
 *   "don't approve destructive action by stray click" safety case).
 * @param {string|null} [options.dismissedEvent=null] - Window event sent when the reader
 *   dismisses the overlay: a click on the backdrop, Escape, the built-in close button, or a Cancel
 *   control composed with `dismiss`. Its detail is `{ name, via }`. Never for a close the page
 *   asked for (the close event, a `wire:model` set to false, a composed close control without
 *   `dismiss`) nor for the forced close of a navigation, so a page that closed its own overlay
 *   never hears about it a second time.
 * @param {boolean} [options.lockScroll=true] - Whether opening locks the page's scroll and, for an
 *   overlay rendered in the overlay root, makes the page behind it inert. False for an overlay that
 *   lives inside a page region, such as a preview, where the page around it has to keep scrolling
 *   and working. An overlay that took no lock releases none.
 * @param {string|null} [options.discardQuestion=null] - Asked before the reader closes the overlay
 *   by Escape, a click beside it or its close button while its panel holds changes
 *   (utils/discard-guard.js). The view renders the alert dialog it is asked in as a child of the
 *   overlay's root, marked `data-wk-discard-question`. Stay leaves the overlay open; Discard calls
 *   `_discardChanges()`, which closes it as the dismissal the reader started. A view without that
 *   dialog, such as a copy published before it existed, asks with `confirm()`. Never asked for a
 *   close the page makes, nor for a Cancel control, which calls `dismissOverlay()` because the
 *   reader chose to discard. Null asks nothing.
 * @returns {Object} Alpine component data object with overlay methods
 */
export function createOverlay({
    name,
    dismissible,
    showEvent,
    closeEvent,
    escapeAlwaysCloses = false,
    initialFocus = undefined,
    focusReturnTo = undefined,
    dismissedEvent = null,
    lockScroll: locksScroll = true,
    discardQuestion = null,
}) {
    // What the reader has put into the panel since their first touch of it, for the question above.
    const discardGuard = createDiscardGuard();
    // The element the overlay's component is written on, where its view renders the dialog the
    // question is asked in. Taken in `initOverlay()`, which runs with the root as `$el`.
    let rootEl = null;
    // How the reader started the close the open question holds back: the close goes ahead with
    // it, and is announced with it, once they answer Discard.
    let askedVia = null;
    // Whether this instance holds one of the counted scroll locks right now. Every close path
    // releases through it, so an overlay built with `lockScroll: false`, which took no lock,
    // never releases one another overlay holds.
    let holdingScrollLock = false;

    const takeScrollLock = () => {
        if (locksScroll && ! holdingScrollLock) {
            lockScroll();
            holdingScrollLock = true;
        }
    };

    const releaseScrollLock = () => {
        if (holdingScrollLock) {
            holdingScrollLock = false;
            unlockScroll();
        }
    };

    // Whether this instance holds one of the counted holds that keep the page behind it inert.
    // Taken once the trap has focus inside the panel, because an `inert` ancestor takes focus off
    // the opener, and the trap has to record the opener first to return focus to it. Released
    // before the trap lets go, so the element focus returns to is reachable again.
    let holdingPageInert = false;

    const takePageInert = (panel) => {
        if (locksScroll && ! holdingPageInert && inOverlayRoot(panel)) {
            holdingPageInert = holdPageInert();
        }
    };

    const releasePageInertHold = () => {
        if (holdingPageInert) {
            holdingPageInert = false;
            releasePageInert();
        }
    };

    // Stable token identifying this overlay instance on the global stack. Identity is the object
    // reference; the event and the name are what `isNamedOverlayOpen()` reads from it.
    const stackToken = { showEvent, name };

    // The ancestor chain of whatever was focused when the overlay opened,
    // captured AT open time because that is the last moment it is still
    // attached. A destructive confirmation usually removes the row that held
    // its own trigger, so by deactivation both the trigger and its parents are
    // detached — but something further up (the table, the list, the section)
    // almost always survives, and only a snapshot taken while the chain was
    // still whole can name it.
    let openerChain = [];

    // The element the overlay was opened from: the trigger, where it names itself, else whatever
    // held the focus. WebKit does not focus a button on a click or a tap, so after one the focus
    // sits on <body>, and so does focus-trap's own record of the element focused before the trap
    // opened. A trigger that hands itself over is right in every engine.
    let openedFrom = null;

    /**
     * Whether the close in progress is a dismissal: Cancel, Escape, or a click on the backdrop of a
     * dismissible overlay. Set by those paths just before they close, and cleared on the next open.
     *
     * A dismissal acted on nothing, so the reader belongs back on the control they opened it from,
     * and a named return target is no reason to move them. Every other close is read as the action
     * having gone through, which is when a trigger inside a row the action deletes is about to
     * disappear, and a named target is exactly what that close needs.
     */
    let dismissing = false;

    /**
     * The target the latest `wirekit:focus` named while the overlay was open, or after it closed
     * and before it handed focus back, and whether that hand-back is still to come.
     *
     * An action that closes the overlay and removes its trigger names where the reader continues
     * in the same response: Livewire sends the close and `wirekit:focus` one after the other. The
     * close hands focus back a task later, and `wirekit:focus` places it in a microtask or a few
     * frames on, so either can come last, and the hand-back would take the focus from the element
     * the page named and park it on the trigger's surviving ancestor. Handed back to that element
     * instead, the two agree in either order.
     */
    let requestedTarget = null;
    let returnPending = false;

    // The panel the trap was armed on, so that a target inside the overlay itself, a field the
    // page focused while the overlay stood open, is never where a close sends focus.
    let trappedPanel = null;

    const holdsElement = (el) => [rootEl, trappedPanel].some((root) => root && typeof root.contains === 'function' && root.contains(el));

    /**
     * Where focus should land when the trap deactivates.
     *
     * Order: the element a `wirekit:focus` named while the overlay was open or closing > an
     * explicit target the developer named > the original opener, if it is still in the document >
     * the nearest surviving ancestor of the opener > the document body (the browser's own answer,
     * and the one this exists to avoid).
     *
     * Except on a dismissal, where a surviving opener comes first: a keyboard user who backs out
     * of a delete belongs on the row they were on, not on the list heading. The order cannot
     * simply be flipped: a confirmation closes on the next task, before the re-render removes
     * its row, so at that moment the trigger still exists, would win, and would
     * vanish a moment later. What separates the two is how the dialog closed, not whether the
     * trigger exists.
     *
     * @param {HTMLElement|undefined} focusedBefore - element focused before the trap opened
     * @returns {HTMLElement}
     */
    const resolveReturnFocus = (focusedBefore) => {
        // A request answers one hand-back, the one it came before.
        const requested = requestedTarget;
        requestedTarget = null;
        returnPending = false;

        const opener = openedFrom && openedFrom !== document.body && openedFrom.isConnected
            ? openedFrom
            : focusedBefore;

        if (dismissing && opener && opener.isConnected) {
            return opener;
        }

        const requestedElement = requested === null ? null : namedElement(document, requested);

        if (requestedElement && requestedElement.isConnected && ! holdsElement(requestedElement)) {
            return letItTakeTheFocus(requestedElement);
        }

        if (focusReturnTo) {
            const named = typeof focusReturnTo === 'function'
                ? focusReturnTo()
                : document.querySelector(focusReturnTo);

            if (named && named.isConnected) {
                return makeFocusable(named);
            }
        }

        if (opener && opener.isConnected) {
            return opener;
        }

        const survivor = openerChain.find((el) => el && el.isConnected);

        return survivor ? makeFocusable(survivor) : document.body;
    };

    /**
     * Hand focus back after a close that came before the trap was armed.
     *
     * The trap is armed a tick after `show()`, once the panel has a box, so a close before that,
     * such as an Escape pressed right after the overlay opened, finds no trap to hand focus back.
     * Focus never moved into the panel and stands where it stood when the overlay opened: on the
     * opener after a key, on <body> after a click in WebKit, which focuses no clicked button. It
     * goes where the trap would send it, and the way focus-trap sends it: a task later and without
     * scrolling, unless the overlay has opened again meanwhile and its own trap places focus. The
     * target is chosen in that task as well, as focus-trap chooses it, so a `wirekit:focus` sent
     * right after the close counts here too.
     *
     * @param {() => boolean} reopened - whether the overlay is open again by the time focus moves
     */
    const returnFocusWithoutTrap = (reopened) => {
        if (typeof document === 'undefined') {
            return;
        }

        const focusedBefore = document.activeElement ?? document.body;

        setTimeout(() => {
            if (reopened()) {
                return;
            }

            const target = resolveReturnFocus(focusedBefore);

            if (target && target !== document.body && typeof target.focus === 'function'
                && target.isConnected && document.activeElement !== target) {
                target.focus({ preventScroll: true });
            }
        }, 0);
    };

    /**
     * A container that survived the removal is rarely focusable on its own.
     * tabindex="-1" makes it programmatically focusable without adding it to the
     * tab order, which is the standard way to park focus on a region — the same
     * thing an app would otherwise hand-roll after every destructive action.
     */
    const makeFocusable = (el) => {
        if (!el.hasAttribute('tabindex')) {
            el.setAttribute('tabindex', '-1');
        }

        return el;
    };

    return {
        // Expose `dismissible` as a public Alpine property so descendant
        // scopes (e.g. modal.header's auto-rendered close button) can gate
        // their visibility with `x-show="dismissible"`. Non-reactive — the
        // value is set at init and never changes during the overlay lifetime.
        dismissible,
        isOpen: false,
        // Reactive `isTopmost` mirror of overlayStack[last] === stackToken.
        // Updated synchronously in show() / close() / _forceClose() /
        // _closeFromTrap() so x-bind:aria-modal and x-on:keydown.escape
        // gates re-evaluate when modal stacking changes. Without this
        // mirror Alpine has no way to react to a non-Alpine module-level
        // array mutation.
        isTopmost: false,
        _trap: null,
        _showHandler: null,
        _closeHandler: null,
        _focusRequestHandler: null,
        _navCleanup: null,
        _leaveCleanup: null,
        // Stops following the bound property; set when the overlay is bound with `wire:model`.
        _unwatchModel: null,
        // The question's Discard control, bound in `initOverlay()`. Only an overlay that asks has
        // it: the control reaches it through the question's scope, where an alert dialog that held
        // a key of the same name would answer first.
        ...(discardQuestion ? { _discardChanges: null } : {}),

        /**
         * Initialize overlay event listeners and wire:model sync.
         * Called from the component's init() method.
         */
        initOverlay() {
            rootEl = this.$el;

            if (discardQuestion) {
                // The question's Discard control calls this from the question's own scope, where
                // `this` is the question, so it is bound to this overlay here.
                this._discardChanges = () => this._discardAndDismiss();
            }

            // Store named handler references so they can be removed on cleanup
            this._showHandler = (e) => {
                if (sameName(e.detail?.name, name)) {
                    this.show(triggerOfShow ?? controlThatSent(e));
                }
            };

            this._closeHandler = (e) => {
                if (sameName(e.detail?.name, name)) {
                    this.close();
                }
            };

            window.addEventListener(showEvent, this._showHandler);
            window.addEventListener(closeEvent, this._closeHandler);

            // Where the page sends the focus while this overlay is open or on its way out is
            // where it hands the focus back, see `requestedTarget`.
            this._focusRequestHandler = (e) => {
                const target = targetText(e?.detail?.target);

                if (target !== null && (this.isOpen || returnPending)) {
                    requestedTarget = target;
                }
            };
            window.addEventListener('wirekit:focus', this._focusRequestHandler);

            // Listen for stack-changed broadcasts so this instance refreshes
            // its `isTopmost` flag whenever any other overlay opens or closes.
            // Required so a covered modal flips to non-topmost and stops
            // responding to ESC the moment a new one opens above it.
            this._stackHandler = () => {
                this.isTopmost = isTopmostOverlay(stackToken);
            };
            window.addEventListener('wirekit-overlay-stack-changed', this._stackHandler);

            // wire:model support — watch Livewire property if bound
            if (this.$wire) {
                const wireModelAttr = this.$el.getAttribute('wire:model')
                    || this.$el.getAttribute('wire:model.live');

                if (wireModelAttr) {
                    // The overlay's own opening and closing reach the property. Only a value the
                    // property does not hold yet is sent, so a close the server asked for below
                    // does not send the server its own answer back.
                    watchCurrent(this, 'isOpen', (value) => {
                        if (this.$wire.get(wireModelAttr) !== value) {
                            this.$wire.set(wireModelAttr, value);
                        }
                    });

                    // The property as the page starts with it.
                    const initialValue = this.$wire.get(wireModelAttr);
                    if (initialValue) {
                        this.$nextTick(() => this.show());
                    }

                    // And every change the server makes afterwards: true opens, false closes,
                    // without the dismissal event, because the page asked for it. Read once at
                    // the start, the property opened nothing and closed nothing after the first
                    // render, so `$this->showModal = false` left the modal standing.
                    if (typeof this.$wire.$watch === 'function') {
                        const unwatch = this.$wire.$watch(wireModelAttr, (value) => {
                            if (value && !this.isOpen) {
                                this.show();
                            } else if (!value && this.isOpen) {
                                this.close();
                            }
                        });

                        this._unwatchModel = typeof unwatch === 'function' ? unwatch : null;
                    }
                }
            }

            // Cleanup on Livewire SPA navigation
            this._navCleanup = () => this._forceClose();
            // Not `once`: a component inside `@persist` is carried to the next page without a new
            // `init()`, and still has to close on every page change after the first.
            document.addEventListener('livewire:navigating', this._navCleanup);

            // And when the page itself is left. A plain link or form sends no
            // `livewire:navigating`, and while the scroll lock holds the body still, the page
            // reads a scroll position of 0. Browsers record the position for the history entry
            // after `pagehide`, so closing here gives the position back in time, and Back returns
            // the reader to where they were rather than to the top. A new tab, a download and a
            // navigation the reader cancels fire no `pagehide`, so they leave the overlay open.
            this._leaveCleanup = () => this._forceClose();
            window.addEventListener('pagehide', this._leaveCleanup);

            // A render of the Livewire component around a lazy dialog must neither remove the panel
            // it built nor keep a panel the server no longer draws. An opening that does not come
            // through show(), markup writing `isOpen` or the deprecated `open` alias, still finds a
            // panel: it is built a tick after the write.
            if (lazyPanelTemplate(rootEl)) {
                keepLazyEntriesThroughRenders();
                watchCurrent(this, 'isOpen', (open) => {
                    if (open) this.preparePanel();
                });
            }
        },

        /**
         * Build the panel of a lazy dialog before it first opens: in show(), which every way of
         * opening takes, the event, `wire:model` and a trigger. A dialog that is not lazy, or is
         * built, is left alone.
         */
        preparePanel() {
            buildLazyPanel(lazyPanelTemplate(rootEl ?? this.$root));
        },

        /**
         * Alpine destroy() hook — cleanup event listeners and close overlay.
         * Called automatically when the component's DOM element is removed.
         */
        destroyOverlay() {
            this._unwatchModel?.();
            this._unwatchModel = null;
            if (this._navCleanup) {
                document.removeEventListener('livewire:navigating', this._navCleanup);
            }
            if (this._leaveCleanup) {
                window.removeEventListener('pagehide', this._leaveCleanup);
                this._leaveCleanup = null;
            }
            window.removeEventListener(showEvent, this._showHandler);
            window.removeEventListener(closeEvent, this._closeHandler);
            if (this._focusRequestHandler) {
                window.removeEventListener('wirekit:focus', this._focusRequestHandler);
                this._focusRequestHandler = null;
            }
            if (this._stackHandler) {
                window.removeEventListener('wirekit-overlay-stack-changed', this._stackHandler);
            }
            this._forceClose();
        },

        /**
         * Show the overlay — activate focus trap and scroll lock.
         * Resolves $refs.panel lazily to avoid stale element references.
         *
         * `from` names where the overlay was opened from: the trigger element itself, or the click
         * on a wrapper around one, whose control under the pointer is then the opener. Without it,
         * the opener is whatever holds the focus.
         *
         * @param {HTMLElement|Event|null} [from]
         */
        show(from = null) {
            if (this.isOpen) return;
            // A lazy panel is built here, before it opens and the focus trap below takes it.
            this.preparePanel();
            this.isOpen = true;
            dismissing = false;
            // A request made before this opening was answered by the close before it, or by nobody.
            requestedTarget = null;
            returnPending = false;
            trappedPanel = null;
            openedFrom = openerOf(from);

            // Snapshot the opener's ancestor chain while it is still attached —
            // see openerChain above. Taken before anything renders, so the DOM is
            // exactly the one the reader triggered from.
            openerChain = [];
            let node = openedFrom;
            while (node && node !== document.body) {
                openerChain.push(node);
                node = node.parentElement;
            }
            openerChain.push(document.body);

            // Reference-counted scroll lock — safe with multiple overlays
            takeScrollLock();

            // Push onto the global active-overlay stack. This overlay is now
            // topmost; any previously-open overlay flips to non-topmost so its
            // ESC handler stops firing and its aria-modal flips to false.
            pushOverlay(stackToken);
            this.isTopmost = isTopmostOverlay(stackToken);
            broadcastStackChange();

            // Focus trap — activate after Alpine renders the panel
            this.$nextTick(() => {
                /*
                 * Re-check the state the tick was queued under. It was not checked at all.
                 *
                 * `show()` guards `if (this.isOpen) return` at the top, which prevents a
                 * second show while one is open — and says nothing about the frame in
                 * between. Anything can close the overlay inside that tick: Escape, a
                 * `wirekit-overlay-close` event, a Livewire morph, `wire:model` flipping
                 * false, another overlay opening above this one. The callback then armed a
                 * trap on a panel that is no longer shown, and nothing takes it off —
                 * `close()` had already run and found `_trap` empty, so the trap it never
                 * saw kept its document-level keydown listener and went on trapping Tab
                 * inside a hidden panel.
                 *
                 * `_trap` is checked for the same reason: two ticks can be queued (show,
                 * close, show again within a frame) and the second would overwrite the first
                 * handle, orphaning a live trap the same way.
                 */
                if (!this.isOpen || this._trap) {
                    return;
                }

                /*
                 * And the tick is no promise that the panel is shown.
                 *
                 * It relies on `x-transition` holding the next ticks until the second frame,
                 * and that hold is global: another component's `$nextTick` schedules a
                 * `setTimeout(releaseNextTicks)` first, and when that timer fires it empties
                 * the whole stack — this callback included — while the panel is still
                 * `display: none`. focus-trap then finds no tabbable node, falls back to the
                 * panel, cannot focus a hidden element, and never tries again: it listens for
                 * `focusin` outside and for Tab, and focus never left the opener. The reader
                 * stays on the trigger for good, which is WCAG 2.4.3. It is a race between a
                 * timer and a frame, so it is lost only some of the time.
                 *
                 * So the arming waits for the panel to have a box and re-checks both conditions
                 * above after every wait — the overlay can close inside these frames exactly as
                 * it can inside the tick. The wait is bounded: a panel that never reports a box
                 * is armed anyway, because a late trap beats no trap at all.
                 */
                const armWhenPanelIsShown = (attempt = 0) => {
                    if (!this.isOpen || this._trap) {
                        return;
                    }

                    const panelEl = this.$refs.panel;

                    if (!panelEl) {
                        return;
                    }

                    if (attempt < 10
                        && typeof requestAnimationFrame === 'function'
                        && typeof panelEl.getClientRects === 'function'
                        && panelEl.getClientRects().length === 0) {
                        requestAnimationFrame(() => armWhenPanelIsShown(attempt + 1));

                        return;
                    }

                    trappedPanel = panelEl;
                    this._trap = createFocusTrap(panelEl, {
                        // ESC closes when either the overlay is generally
                        // dismissible or the caller opted into the
                        // ESC-always-closes contract (alert-dialog's
                        // escape hatch — see option doc above), and only
                        // while this overlay is the topmost one. An overlay
                        // opened above it may not hold a trap of its own
                        // yet (it arms once its panel is shown), and the
                        // press then belongs to that overlay's window
                        // listener, not to this trap.
                        // And it asks first when the panel holds changes, before the trap lets go,
                        // since a trap that has let go cannot be kept.
                        escapeDeactivates: (dismissible || escapeAlwaysCloses)
                            ? (event) => isTopmostOverlay(stackToken) && this._mayDiscard(event)
                            : false,
                        // onDeactivate fires when ESC is pressed — close without
                        // calling deactivate() again (it's already deactivating)
                        onDeactivate: () => this._closeFromTrap(),
                        // Dismissible: allow outside clicks so backdrop click
                        // handlers (handleBackdropClick) can fire.
                        // Non-dismissible: block outside clicks entirely to
                        // prevent unintended page interaction behind the overlay.
                        // escapeAlwaysCloses does not widen this — backdrop
                        // click stays gated by the safety-strict `dismissible`.
                        allowOutsideClick: dismissible,
                        // Where focus starts. Passed straight through when the
                        // overlay named one (alert-dialog points at Cancel);
                        // undefined leaves focus-trap's own default in place.
                        initialFocus: typeof initialFocus === 'function'
                            ? () => initialFocus(panelEl)
                            : initialFocus,
                        // …and where it lands again, which the browser gets wrong
                        // whenever the opener has been removed meanwhile.
                        setReturnFocus: resolveReturnFocus,
                    });
                    // The guard takes the state of the fields at the reader's first press or key in
                    // the panel, and none can come before the panel is shown, so it is armed here,
                    // once, instead of on every frame of the wait above.
                    discardGuard.arm(panelEl);
                    this._trap.activate();
                    takePageInert(panelEl);
                };

                armWhenPanelIsShown();
            });
        },

        /**
         * Close triggered by focus-trap deactivation (ESC key).
         * Skips deactivate() call since the trap is already deactivating.
         */
        _closeFromTrap() {
            if (!this.isOpen) return;
            // Only Escape reaches this while the overlay is still open: every other close sets
            // `isOpen` false before it deactivates the trap. So this close is a dismissal.
            dismissing = true;
            // focus-trap hands focus back a task after this, on its own.
            returnPending = true;
            this.isOpen = false;
            this._trap = null;
            discardGuard.disarm();
            releasePageInertHold();
            releaseScrollLock();
            popOverlay(stackToken);
            this.isTopmost = isTopmostOverlay(stackToken);
            broadcastStackChange();
            this._announceDismissal('escape');
        },

        /**
         * Close the overlay — deactivate focus trap and restore scroll.
         */
        close() {
            this._closeOverlay(true);
        },

        /**
         * Close without handing focus back: what an overlay's question does when its answer closes
         * the overlay too. The overlay's own trap hands focus back right after, and handed back
         * here first it would land in a panel on its way out.
         */
        _closeLeavingFocus() {
            this._closeOverlay(false);
        },

        /** @param {boolean} returnFocus - Whether the trap hands focus back as it lets go. */
        _closeOverlay(returnFocus) {
            if (!this.isOpen) return;
            this.isOpen = false;
            discardGuard.disarm();
            // A question still open closes with the overlay it asks about.
            this._withdrawQuestion();

            // Before the trap lets go: the element it returns focus to is on the page behind.
            releasePageInertHold();

            // The hand-back comes a task later, and a `wirekit:focus` until then names its target.
            returnPending = returnFocus;

            // Deactivate focus trap (returns focus to trigger automatically)
            if (this._trap) {
                this._trap.deactivate(returnFocus ? undefined : { returnFocus: false });
                this._trap = null;
            } else if (returnFocus) {
                returnFocusWithoutTrap(() => this.isOpen);
            }

            releaseScrollLock();
            popOverlay(stackToken);
            this.isTopmost = isTopmostOverlay(stackToken);
            broadcastStackChange();
        },

        /**
         * Force close without transitions — used during SPA navigation cleanup.
         */
        _forceClose() {
            if (!this.isOpen) return;
            this.isOpen = false;
            discardGuard.disarm();
            this._withdrawQuestion();
            releasePageInertHold();

            if (this._trap) {
                this._trap.deactivate();
                this._trap = null;
            }

            releaseScrollLock();
            popOverlay(stackToken);
            this.isTopmost = isTopmostOverlay(stackToken);
            broadcastStackChange();
        },

        /**
         * Handle backdrop click — close only if dismissible. A dismissal, like Escape.
         */
        handleBackdropClick() {
            if (dismissible) {
                this.dismissByReader('backdrop');
            }
        },

        /**
         * A close the reader made, with the overlay's own controls: Escape, the built-in close
         * button, a click beside the panel. It is a dismissal (see `dismissOverlay`), and it is
         * announced, because the page did not ask for it and may have state to clean up: a typed
         * reason, a PIN, a search. Only when it actually closed something, so a second path
         * reaching an overlay already closed announces nothing.
         *
         * @param {'escape'|'close-button'|'backdrop'} via
         */
        dismissByReader(via = 'close-button') {
            if (!this.isOpen) return;
            if (!this._mayDiscard(undefined, via)) return;
            this.dismissOverlay();
            this._announceDismissal(via);
        },

        /**
         * Whether the reader may close the overlay now: yes when it asks nothing or its panel holds
         * no changes. Otherwise the close is held back and the question asked in the overlay's own
         * dialog, whose Discard goes on with the close (`_discardAndDismiss`); without that dialog
         * the browser asks, and its answer decides. An Escape held back here is marked as handled,
         * so the window's listener for it leaves the press alone and the question is asked once.
         *
         * @param {KeyboardEvent} [event]
         * @param {'escape'|'close-button'|'backdrop'} [via] - how the reader started the close
         * @returns {boolean}
         */
        _mayDiscard(event, via = 'escape') {
            if (!discardQuestion || !discardGuard.holdsChanges(this.$refs.panel)) {
                return true;
            }

            if (event && typeof event.preventDefault === 'function') {
                event.preventDefault();
            }

            const question = this._discardQuestion();

            if (!question) {
                return window.confirm(discardQuestion);
            }

            // Asked once: a second press while the question is open changes nothing.
            if (!question.isOpen) {
                askedVia = via;
                question.show();
            }

            return false;
        },

        /**
         * The dialog this overlay asks its question in, by its Alpine data: the alert dialog the
         * view renders as a child of the overlay's root. A child, so the question of an overlay
         * around this one is never taken for this one's. Null when the overlay asks nothing, when
         * its view rendered no dialog, and before Alpine has started it.
         *
         * @returns {Object|null}
         */
        _discardQuestion() {
            if (!discardQuestion || !rootEl || typeof rootEl.querySelector !== 'function') {
                return null;
            }

            const el = rootEl.querySelector(':scope > [data-wk-discard-question]');

            // The component's own data, as Alpine keeps it on the element; its methods are called
            // with it as `this`.
            return el?._x_dataStack?.[0] ?? null;
        },

        /**
         * The reader answered Discard: the question closes and leaves focus to the close that
         * follows, and the overlay closes as the dismissal the reader started, announced with how
         * they started it. Nothing is asked again.
         */
        _discardAndDismiss() {
            const via = askedVia ?? 'close-button';
            askedVia = null;
            this._withdrawQuestion();

            if (!this.isOpen) return;
            this.dismissOverlay();
            this._announceDismissal(via);
        },

        /** Close the question if it is open, leaving focus where the close that follows puts it. */
        _withdrawQuestion() {
            const question = this._discardQuestion();

            if (question?.isOpen) {
                question._closeLeavingFocus();
            }
        },

        /**
         * Escape as the window hears it, which is after every element on its way there.
         *
         * A press some element already acted on carries `defaultPrevented` and is left alone: a
         * menu or a list inside the panel closed on it, or the focus trap of an overlay above
         * this one closed that overlay. The last case is why the check cannot be `isTopmost`
         * alone. The trap works on `document`, before the window, and closing the overlay above
         * makes this one topmost within the same press.
         *
         * @param {KeyboardEvent} event
         */
        onWindowEscape(event) {
            // An Escape that abandons an input method's conversion, in a field of the panel, is
            // the input method's and not the reader leaving the dialog.
            if (event?.defaultPrevented || isComposing(event) || !this.isOpen || !this.isTopmost) return;
            this.dismissByReader('escape');
        },

        _announceDismissal(via) {
            if (!dismissedEvent) return;
            window.dispatchEvent(new CustomEvent(dismissedEvent, { detail: { name, via } }));
        },

        /**
         * Close without the action having happened: what a Cancel control calls. Focus goes back
         * to the control the overlay was opened from while that still exists, ahead of a named
         * return target, because nothing was acted on (see `resolveReturnFocus`).
         */
        dismissOverlay() {
            if (!this.isOpen) return;
            dismissing = true;
            this.close();
        },

        /**
         * A Cancel control the page composed with `dismiss`: the reader leaves without acting, as
         * with `dismissOverlay()`, and the page hears about it, as with the overlay's own controls.
         * Pressing Cancel is the answer to the discard question, so nothing is asked. Announced
         * with `via: 'cancel'`, so a page can tell it from the close button in the header; only
         * when it closed something, like every other announced path.
         */
        cancelByReader() {
            if (!this.isOpen) return;
            this.dismissOverlay();
            this._announceDismissal('cancel');
        },
    };
}
