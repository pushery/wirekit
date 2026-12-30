import { createFocusTrap } from '../utils/focus-trap.js';
import { holdPageInert, releasePageInert } from '../utils/overlay.js';
import { watchCurrent } from '../utils/watch-current.js';

/**
 * Whether an app shell without `viewport` flows: the page scrolls past its content as a document,
 * and nothing between that content and the page is a scroll container.
 *
 * In that mode the shell grows with its content, so its row, its content column and `main` scroll
 * nothing. As scroll containers they would hold every sticky element inside them, a reading
 * spine's rail, a sticky panel or the head of a table, to a box that moves with the text, and it
 * would leave the window with that box. While the shell flows the stylesheet clips their overflow,
 * and `overflow: clip` makes no scroll container (dist/wirekit.css, "An app shell that flows").
 *
 * A shell the page gives a height of its own, as a preview box does, keeps `main` as its scroller.
 * It flows only while `main` shows all it holds, down and across. Where its content does not fit
 * the shell or runs wider than `main`, it does not flow, and `main` scrolls what it holds.
 *
 * @param {boolean} flowing - Whether the shell flows now.
 * @param {{ scrollHeight: number, clientHeight: number, scrollWidth: number, clientWidth: number }} scroller - `main`, or the row where the shell holds none.
 * @param {{ scrollHeight: number, clientHeight: number }} shell - The shell's root.
 * @returns {boolean}
 */
export function shellFlows(flowing, scroller, shell) {
    if (scroller.scrollWidth > scroller.clientWidth + 1) {
        return false;
    }

    return flowing
        ? shell.scrollHeight <= shell.clientHeight + 1
        : scroller.scrollHeight <= scroller.clientHeight + 1;
}

/**
 * App shell — the off-canvas navigation drawer, and only below the breakpoint.
 *
 * The shell's navigation is two columns standing beside the content on a wide screen and
 * one sliding panel below `lg`. Those are not two presentations of one thing; they are two
 * different objects, and the accessibility contract differs between them. Beside the
 * content the columns are layout — a `role` there would announce a dialog that nobody
 * opened. Sliding over the page, the same element is modal: a backdrop covers everything
 * behind it, and a reader has to be able to get out.
 *
 * Below the breakpoint the factory gives the drawer `role="dialog"` and `aria-modal`, points
 * the toggle at it with `aria-controls`, and closes it on Escape.
 *
 * The failure that makes it worth a factory rather than a few attributes is asymmetric,
 * which is why it looks fine with a mouse. The scrim backdrop blocks pointers from the page
 * behind it. It does not block the keyboard, so without a trap focus would walk on through
 * controls the backdrop covers — visible to nobody, operable by exactly the people who
 * cannot see where focus went.
 *
 * The width test is asked of `matchMedia`, not of a class, because ARIA cannot be set from
 * a media query: `role` and `aria-modal` are attributes, and an attribute has one value at
 * a time regardless of how wide the window is.
 *
 * @param {Object} config
 * @param {string} [config.drawerId]  id the drawer carries and the toggle points at
 */
export default function wirekitAppShell(config = {}) {
    // The drawer's elements that stay reachable while the page beside it is inert, held while
    // this shell holds the page (see `holdPageInert` in utils/overlay.js). A closure variable
    // rather than a property: a DOM node stored on the reactive object comes back out as a
    // Proxy, and the release has to hand back the very elements the hold was given.
    let pageInertKept = null;

    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        _onViewportChange: null,
        _armTimer: null,
        _arm: null,
        _onInterimEscape: null,
        _flowObserver: null,
        _flowFrame: 0,

        sidebarOpen: false,

        /** The id the toggle's `aria-controls` names. Empty when the shell has no drawer. */
        drawerId: config.drawerId || '',

        /** The `lg` query, or null on a host without media queries. */
        _viewport: null,

        _trap: null,

        /**
         * The element focus was taken from, captured the instant `sidebarOpen` turns true.
         *
         * Not the same moment `focus-trap` captures its own, and that difference is the
         * whole reason this property exists. The library records
         * `nodeFocusedBeforeActivation` inside `activate()`, and this component
         * deliberately defers `activate()` to the drawer's `transitionend` (or 350 ms) —
         * see `_armTrap`. Whatever is focused a third of a second after the drawer opened
         * is not "the element focus was taken from"; it is only what happened to survive
         * the wait.
         */
        _opener: null,

        /*
         * The drawer's settle wait, both halves: the timer and the `transitionend` handler.
         *
         * Both are held here so `destroy()` can release both. A handler that lived only in a
         * closure could not be released from anywhere outside the settle, and a handle that
         * only appears inside a method is one nobody reading the teardown knows to look for.
         */
        _settlePanel: null,
        _onSettle: null,

        /**
         * Whether the navigation is currently a drawer.
         *
         * A reactive property and not a method, which matters more than it looks. The
         * template binds `role` and `aria-modal` through this, and `matchMedia.matches` is
         * not a property Alpine tracks — a method reading it would be evaluated once and
         * never again, so a device turned sideways past the breakpoint would keep whichever
         * semantics it happened to load with, and nothing about the page would look wrong.
         *
         * False where `matchMedia` does not exist. That is the reading with no measurement
         * behind it, and it leaves the shell as layout, with no dialog semantics. A guard that
         * invents modal behavior on a host it cannot measure would trap focus in a page that
         * has no backdrop to escape from.
         */
        isDrawer: false,

        _syncViewport() {
            this.isDrawer = this._viewport ? this._viewport.matches !== true : false;
        },

        init() {
            this._viewport = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
                ? window.matchMedia('(min-width: 64rem)')
                : null;

            this._syncViewport();

            // Crossing to a wide viewport while the drawer is open has to release it. The
            // same element becomes `display: contents` there and the backdrop is
            // `lg:hidden`, so a trap left armed would hold focus inside two columns that
            // are no longer covering anything — the mirror image of the failure the trap
            // exists for, and harder to notice because the screen looks entirely normal.
            this._onViewportChange = () => {
                this._syncViewport();

                if (! this.isDrawer) {
                    // Released without returning focus. Nobody closed anything here — the
                    // window got wider and the same element stopped being a dialog. The
                    // toggle that opened it is `lg:hidden` at this width, and `.focus()`
                    // on a `display: none` element is a silent no-op that leaves the
                    // reader on `<body>`: the exact landing this whole path exists to
                    // avoid. Focus stays where the reader put it.
                    this._releaseTrap({ returnFocus: false });
                    this.sidebarOpen = false;

                    return;
                }

                // Crossing below the breakpoint with the drawer open turns it into a dialog
                // over the page, which needs the same trap and inert page as one opened there,
                // and a close button on the spot of the menu button that is now shown.
                if (this.sidebarOpen && ! this._trap) {
                    this._alignClose();
                    this._armTrap();
                }
            };

            this._viewport?.addEventListener?.('change', this._onViewportChange);

            // Watched rather than driven from a method, and that is the whole reason this
            // works at all. The shell's documented contract is that something writes to
            // `sidebarOpen` — the validation in the template says so in as many words, and
            // the toggle it ships is one of several plausible writers. A `toggleSidebar()`
            // that armed the trap would therefore be armed for the shell's own button and
            // silently absent for every control a developer wires themselves.
            //
            // Through `watchCurrent()`, so a second `init()` on the same object leaves the
            // watcher of the first one quiet instead of arming and releasing beside it.
            watchCurrent(this, 'sidebarOpen', (open) => {
                if (open) {
                    this._alignClose();
                    this._armTrap();
                } else {
                    this._releaseTrap();
                }
            });

            this._watchFlow();
        },

        /**
         * Marks a shell without `viewport` as flowing while `shellFlows()` says so, measured again
         * whenever the shell or its `main` changes size. The marker goes on in the frame after a
         * change, so the layout it changes is never part of the change being observed.
         */
        _watchFlow() {
            const shell = this.$root;

            if (! shell || typeof shell.hasAttribute !== 'function' || shell.hasAttribute('data-wk-viewport') || typeof ResizeObserver !== 'function') {
                return;
            }

            const main = shell.querySelector?.('.wk-main') ?? null;
            const scroller = main ?? shell.querySelector?.(':scope > [data-wk-print-expand]') ?? null;

            if (! scroller) {
                return;
            }

            const sync = () => {
                this._flowFrame = 0;

                if (! shell.isConnected) {
                    return;
                }

                const flowing = shell.hasAttribute('data-wk-shell-flows');
                const flows = shellFlows(flowing, scroller, shell);

                if (flows !== flowing) {
                    shell.toggleAttribute('data-wk-shell-flows', flows);
                }
            };

            sync();

            this._flowObserver = new ResizeObserver(() => {
                if (! this._flowFrame) {
                    this._flowFrame = requestAnimationFrame(sync);
                }
            });
            this._flowObserver.observe(shell);

            if (main) {
                this._flowObserver.observe(main);
            }
        },

        /**
         * The drawer's close button on the spot of the menu button that opened it.
         *
         * The open drawer covers the shell from its top edge, its header included, so the close
         * button can stand where the menu button stands: one control in one place opens and
         * closes the navigation, and a second tap closes what the first one opened. The menu
         * button's box is read against the shell, the drawer's containing block, and handed to
         * the drawer as the custom properties its close row and its top inset read. The drawer
         * is placed by its edge rather than by its own box, which is still parked or sliding
         * when this runs.
         *
         * Without a menu button of the shell's own that takes up room, those properties come off
         * and the row keeps its default, one shell bar at the top of the drawer.
         *
         * Either way the drawer learns how far the close button reaches in from its edge,
         * `--wk-drawer-close-room`, read where the button then stands. A head row that stands
         * beside the button in its band, the brand of a rail or the head of a sidebar, keeps
         * that much clear (the band rules in dist/wirekit.css).
         */
        _alignClose() {
            const panel = this.$refs?.drawer;
            const shell = this.$root;

            if (! panel?.style || typeof shell?.getBoundingClientRect !== 'function') {
                return;
            }

            for (const name of ['--wk-drawer-close-top', '--wk-drawer-close-h', '--wk-drawer-close-inset', '--wk-drawer-head', '--wk-drawer-close-room']) {
                panel.style.removeProperty(name);
            }

            // The drawer's own edge: its left edge for a drawer at the start of a page read from
            // the left, or at the end of one read from the right.
            const rtl = typeof getComputedStyle === 'function' && getComputedStyle(shell).direction === 'rtl';
            const fromLeft = (panel.getAttribute?.('data-wk-drawer-side') !== 'end') !== rtl;
            const box = shell.querySelector?.('[data-wk-sidebar-toggle]')?.getBoundingClientRect?.();

            if (box && box.width > 0 && box.height > 0) {
                const frame = shell.getBoundingClientRect();
                const inset = fromLeft ? box.left - frame.left : frame.right - box.right;
                let top = box.top - frame.top;

                // A column beside the one at the button's edge starts at the top of the drawer,
                // with its head at the head's own height. A bar that wrapped onto a second row
                // holds the menu button in its first row, higher than the middle of that head,
                // so the close button takes the middle of the head instead and the two read as
                // one row. A menu button that stands lower keeps its spot.
                const beside = this._besideHead(panel)?.getBoundingClientRect?.();
                const drawer = panel.getBoundingClientRect?.();

                if (beside && drawer && beside.height > 0) {
                    top = Math.max(top, beside.top - drawer.top + (beside.height - box.height) / 2);
                }

                panel.style.setProperty('--wk-drawer-close-top', `${top}px`);
                panel.style.setProperty('--wk-drawer-close-h', `${box.height}px`);
                panel.style.setProperty('--wk-drawer-close-inset', `${inset}px`);
                // The column at the button's edge starts as far below the close button as it
                // stands below the top edge.
                panel.style.setProperty('--wk-drawer-head', `${Math.max(0, top * 2 + box.height)}px`);
            }

            // Read against the drawer's own box: the drawer is still parked or sliding, and the
            // button moves with it, so the distance between the two is the one the open drawer has.
            const close = panel.querySelector?.('[data-wk-drawer-close]')?.getBoundingClientRect?.();
            const edge = panel.getBoundingClientRect?.();

            if (close && edge && close.width > 0) {
                panel.style.setProperty('--wk-drawer-close-room', `${Math.max(0, fromLeft ? close.right - edge.left : edge.right - close.left)}px`);
            }
        },

        /**
         * The head row of the column beside the one at the close button's edge, or null.
         *
         * Only a drawer of two columns has one: the rail and the menu side by side. The column
         * at the button's edge is the first for a drawer from the start and the last for one from
         * the end, as in the stylesheet's band rules, so the other one is the column beside it.
         *
         * @param {HTMLElement} panel
         * @returns {Element|null}
         */
        _besideHead(panel) {
            if (typeof panel?.querySelectorAll !== 'function' || panel.matches?.('aside')) {
                return null;
            }

            const columns = [...panel.querySelectorAll(':scope > aside')];

            if (columns.length < 2) {
                return null;
            }

            const beside = panel.getAttribute?.('data-wk-drawer-side') === 'end' ? columns[0] : columns[columns.length - 1];

            return beside.querySelector?.('[data-wk-sidebar-head], [data-wk-rail-brand]') ?? null;
        },

        /**
         * Drop the drawer's `transitionend` handler, from wherever the wait ended.
         *
         * Idempotent: called by the settle itself, and by `destroy()` when the settle never
         * came. Only one of those is guaranteed to happen.
         */
        _releaseSettleListener() {
            if (this._onSettle) {
                this._settlePanel?.removeEventListener?.('transitionend', this._onSettle);
                this._onSettle = null;
                this._settlePanel = null;
            }
        },

        destroy() {
            // Release before dropping the reference. A Livewire navigation replaces the
            // shell, and a trap still armed over a detached node keeps its document-level
            // keydown listener: every Tab on the next page would be pulled back toward an
            // element that is no longer in it.
            //
            // No return focus, for the same reason as the viewport crossing above: the
            // toggle this shell owns is being torn down with it, and the incoming page
            // decides where focus belongs. Aiming at a detached node lands on `<body>`.
            this._releaseTrap({ returnFocus: false });

            this._opener = null;

            if (this._armTimer) {
                clearTimeout(this._armTimer);
                this._armTimer = null;
            }

            this._releaseSettleListener();

            if (this._onViewportChange) {
                this._viewport?.removeEventListener?.('change', this._onViewportChange);
                this._onViewportChange = null;
            }

            this._flowObserver?.disconnect();
            this._flowObserver = null;

            if (this._flowFrame) {
                cancelAnimationFrame(this._flowFrame);
                this._flowFrame = 0;
            }
        },

        _armTrap() {
            // The query itself decides, not the flag its `change` event keeps: an engine can
            // apply a narrower viewport before it delivers that event, and a drawer opened in
            // between would cover the page as a dialog without a trap.
            this._syncViewport();

            // Only where it is a drawer. Beside the content there is nothing to trap focus
            // against and nothing covering the page to escape from.
            if (! this.isDrawer || this._trap) {
                return;
            }

            const panel = this.$refs?.drawer;

            if (! panel) {
                return;
            }

            // Captured here, synchronously on the state flip, for the reason spelled out on
            // `_opener` above: by the time the trap activates the drawer has finished
            // sliding in and the question "who opened this" can no longer be asked.
            this._opener = typeof document !== 'undefined' ? document.activeElement : null;

            // Escape has to work before the trap does, and the gap is the whole arming
            // wait below: focus arrives in the drawer a little after the panel transition
            // ends, not with the click.
            //
            // In that window the drawer is already over the page and already visible, focus
            // is still on the toggle, and `escapeDeactivates` belongs to a trap that is not
            // armed yet — so the key press reaches nothing at all. A reader who opens the
            // drawer by accident and presses Escape straight away sees nothing happen, and
            // has to press it a second time. Everything the arming wait buys is about where
            // focus goes; closing needs none of it.
            this._armInterimEscape(panel);

            const trap = this._createTrap(panel, {
                // Escape is the drawer's own close, so the trap's deactivation and the
                // state have to agree — otherwise the panel slides away with `sidebarOpen`
                // still true and the next click on the toggle closes an already-closed
                // drawer.
                // Named explicitly rather than left to the library's own tabbable scan.
                //
                // The library picks the initial focus once, at `activate()`, and its scan
                // can come up empty on a panel that is still arriving, leaving the trap
                // active with focus outside it. A function resolves at activation time and
                // asks the DOM directly, which is the same question with a reliable answer.
                //
                // Falling back to the panel itself is why it carries `tabindex="-1"`: a
                // drawer whose links have not rendered yet still has to take focus, or the
                // reader is left outside a dialog that covers the page.
                initialFocus: () => panel.querySelector?.(
                    'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])'
                ) || panel,
                escapeDeactivates: true,
                // The backdrop's own click handler closes the drawer, so outside clicks
                // must reach it rather than tearing the trap down first.
                allowOutsideClick: true,
                // Where focus goes on the way out, named rather than inferred.
                //
                // `returnFocusOnDeactivate` is on in the wrapper, and on its own it sends
                // focus to whatever `document.activeElement` was at activation — which for
                // this component is a third of a second after the drawer opened, and is
                // `<body>` outright whenever the opening click left focus nowhere. WebKit
                // is the ordinary case of that, not an exotic one: clicking a `<button>`
                // there does not focus it, by platform convention. `focus-trap` then calls
                // `document.body.focus()`, which is a no-op, and the reader is returned to
                // the top of the document — every stop they had already tabbed past has to
                // be walked again.
                //
                // The sibling overlays name a target the same way (`overlay.js`,
                // `popover.js`, `color-picker.js`, `tour.js`).
                setReturnFocus: (previouslyFocused) => this._resolveReturnFocus(panel, previouslyFocused),
                onDeactivate: () => {
                    // Before focus returns: the toggle it goes back to sits on the page beside
                    // the drawer, and an inert element cannot take focus.
                    this._releasePageInert();
                    this._trap = null;
                    this.sidebarOpen = false;
                },
            });

            this._trap = trap;

            // Activated later, not here. The watcher fires the moment `sidebarOpen`
            // changes, before Alpine has applied the class that makes the panel visible.
            // `focus-trap` looks for something focusable at `activate()` time, finds
            // nothing in a subtree that is still `visibility: hidden`, and falls back to
            // the container, which cannot take focus either: the trap would exist, report
            // itself active, and leave focus on `<body>`.
            //
            // A counter, not an object comparison, says whether an activation is still
            // the current one. Alpine keeps component data behind a reactive Proxy, so
            // reading `this._trap` hands back a proxied wrapper that is never identical to
            // the raw trap just stored, and a guard reading `this._trap !== trap` would
            // reject every activation.
            const arming = (this._arm = (this._arm ?? 0) + 1);

            const activate = () => {
                // A newer arm, or a drawer that closed inside the wait. Either way this one
                // is stale, and activating it would trap focus in a panel on its way out.
                if (this._arm !== arming || ! this.sidebarOpen) {
                    return;
                }

                // Handed over rather than left running beside the trap: from here
                // `escapeDeactivates` is the close path, and two handlers for one key
                // would close the drawer twice — the second one against a trap that has
                // already returned focus.
                this._releaseInterimEscape();

                trap.activate();

                // The page beside the drawer is inert while it is a dialog, once the trap has
                // recorded the opener. The drawer and its backdrop stay reachable: they render
                // in place, and a click on the backdrop is how a pointer closes the drawer.
                if (! pageInertKept) {
                    const keep = [panel, this.$refs?.drawerBackdrop].filter(Boolean);

                    if (holdPageInert(keep)) {
                        pageInertKept = keep;
                    }
                }
            };

            // When to activate: once the panel has finished arriving.
            //
            // `focus-trap` places the initial focus once, at `activate()`; it re-reads its
            // tabbables later (on each Tab, when the focused node goes away), but it does
            // not come back to the initial focus. Called while the panel is still
            // translated out and mid-transition, it finds nothing to focus, and the trap
            // reports `active: true` without ever having moved focus. A tick or two
            // animation frames after the flip, the panel is still on its way in.
            //
            // So: the drawer's own `transitionend`, with a timer behind it because
            // `transitionend` does not fire for a zero-duration transition, for
            // `prefers-reduced-motion`, or when the browser coalesces the frame. Whichever
            // comes first wins; `activate` is idempotent against its own guard.
            // Both halves are held on `this`, so `destroy()` can release both. A shell torn
            // down while the drawer animates (a Livewire navigation is the ordinary case; the
            // window is the whole 350 ms) would otherwise keep a listener on a detached node
            // that then runs `activate()`, arming a focus trap over markup nobody owns; a
            // handle that lives only in a closure cannot be released from anywhere else.
            this._settlePanel = panel;
            this._onSettle = (event) => {
                // `transitionend` bubbles, and this panel is full of things that transition:
                // every link inside it animates its color on hover, the toggle animates its
                // own transform. Each of those would arm the trap early, in the middle of the
                // drawer sliding in, the moment the comment above shows focus lands nowhere.
                // `app-rail` filters its own `transitionend` on property and target for the
                // same reason.
                //
                // And the property list is the panel's own, not just `transform`: under
                // `transition-[transform,visibility]` Blink emits `visibility` as the panel's
                // `transitionend` and no `transform` event at all, so a filter on `transform`
                // alone would discard the one event there is and leave the 350 ms fallback as
                // the whole arming path.
                //
                // Focus would then sit on `<body>` for 350 ms after the drawer opens, and an
                // Escape aimed at the focused element would never reach the drawer.
                //
                // `target === panel` does the anti-bubbling work: the backdrop transitions its
                // own `opacity`, and a link's color transition bubbles from a child. Neither is
                // the panel.
                //
                // And the timer path must survive the filter. `setTimeout(this._onSettle, …)`
                // calls this with no event, and that call is the whole fallback for a
                // zero-duration transition, for `prefers-reduced-motion`, and for a coalesced
                // frame. Filtering an absent event would leave exactly those readers with a
                // drawer that never traps focus.
                // `translate` is on the list because Tailwind 4 writes `translate-x-*` as the
                // standalone `translate` property: the panel's transition names it, the drawer
                // slides, and its `translate` end is as much the settle as `visibility`'s.
                if (event && (! ['translate', 'transform', 'visibility'].includes(event.propertyName) || event.target !== panel)) {
                    return;
                }

                this._releaseSettleListener();
                clearTimeout(this._armTimer);
                this._armTimer = null;
                activate();
            };

            panel.addEventListener?.('transitionend', this._onSettle);
            this._armTimer = setTimeout(this._onSettle, 350);
        },

        /**
         * The seam. One line, and it is the difference between a component that can be
         * reasoned about outside a browser and one that cannot: `focus-trap` reaches for a
         * global `document` the moment it is constructed, so a unit harness cannot get as
         * far as asking whether a trap should have been armed — which is the only decision
         * this component actually makes. The trapping itself is the library's business and
         * is tested there.
         *
         * The sibling rail has a seam of the same kind around `$el`.
         */
        _createTrap(panel, options) {
            return createFocusTrap(panel, options);
        },

        /**
         * The element the drawer hands focus back to when it closes.
         *
         * Three candidates, in this order, and the order is the point:
         *
         * 1. The opener, when it is still in the document and still outside the panel. It
         *    is the only candidate that is right for a developer who wires their own
         *    control — the shell's documented contract is that something writes
         *    `sidebarOpen`, not that our button did.
         * 2. The shell's own sidebar toggle, preferring the one whose `aria-controls`
         *    names this drawer. This is what carries the WebKit case, where the opening
         *    click leaves focus on `<body>` and candidate 1 is therefore worthless.
         * 3. `undefined`, which hands the decision back to `focus-trap` unchanged. A shell
         *    with no toggle and no usable opener gets the library's own choice.
         *
         * `<body>` is rejected explicitly at step 1 rather than left to fall through:
         * `body.focus()` succeeds as a no-op, so returning it would look like a decision
         * and leave the reader at the top of the document.
         *
         * Deliberately does not force a `tabindex` onto the candidate the way
         * `overlay.js` does for a surviving container. A toggle is a control and is
         * focusable on its own; writing `tabindex="-1"` onto a `<button>` would take it
         * out of the tab order — repairing the return path by breaking the forward one.
         *
         * @param {Element} panel      the drawer, so an opener inside it can be rejected
         * @param {Element} [previouslyFocused]  what `focus-trap` saw at activation
         * @returns {Element|undefined}
         */
        _resolveReturnFocus(panel, previouslyFocused) {
            const opener = this._opener ?? previouslyFocused;
            const body = typeof document !== 'undefined' ? document.body : null;

            if (opener && opener !== body && opener.isConnected && ! panel?.contains?.(opener)) {
                return opener;
            }

            const toggles = this.$el?.querySelectorAll?.('[data-wk-sidebar-toggle]') ?? [];

            let fallback;

            for (const toggle of toggles) {
                if (! toggle.isConnected) {
                    continue;
                }

                if (this.drawerId && toggle.getAttribute?.('aria-controls') === this.drawerId) {
                    return toggle;
                }

                fallback = fallback ?? toggle;
            }

            return fallback;
        },

        /**
         * Escape closes the drawer for as long as the trap is still arming.
         *
         * Held on `this` rather than in a closure for the reason the settle listener
         * records one screen up: a handle that lives only in a closure cannot be released
         * from anywhere else, and this one has three exits — the trap arming, the drawer
         * closing by any other means, and the shell being torn down mid-animation.
         *
         * Calls `preventDefault()`, as the armed trap does with the same key: focus-trap's
         * Escape handler prevents the default before it deactivates. A page listener that
         * checks `defaultPrevented` then sees the same flag whether the reader pressed Escape
         * before the trap armed or after, and the drawer does not behave differently
         * depending on how fast the reader is.
         *
         * @param {Element} panel the drawer, so focus can be returned the way the trap does
         */
        _armInterimEscape(panel) {
            if (typeof document === 'undefined' || this._onInterimEscape) {
                return;
            }

            this._onInterimEscape = (event) => {
                if (event?.key !== 'Escape' || ! this.sidebarOpen) {
                    return;
                }

                event.preventDefault?.();

                this._releaseInterimEscape();

                // The trap never activated, so `focus-trap` will not return focus for us —
                // `deactivate()` on an inactive trap is a no-op, by its own contract. The
                // drawer therefore returns focus here, through the same resolver the trap
                // is given, so both paths land on the same control.
                const target = this._resolveReturnFocus(panel, this._opener);

                this.sidebarOpen = false;
                target?.focus?.();
            };

            // Optional call, like every other listener in this file: a unit harness hands
            // the factory a `document` with only the fields a case needs, and a hard call
            // here would throw before the decision under test is reached.
            document.addEventListener?.('keydown', this._onInterimEscape);
        },

        /** Give the page beside the drawer back, once. Idempotent, like the releases around it. */
        _releasePageInert() {
            if (pageInertKept) {
                const keep = pageInertKept;

                pageInertKept = null;
                releasePageInert(keep);
            }
        },

        /** Idempotent: called by the arming handover, by every close, and by `destroy()`. */
        _releaseInterimEscape() {
            if (! this._onInterimEscape) {
                return;
            }

            if (typeof document !== 'undefined') {
                document.removeEventListener?.('keydown', this._onInterimEscape);
            }

            this._onInterimEscape = null;
        },

        _releaseTrap(deactivateOptions = {}) {
            // Before the early return, because the interim listener outlives the trap in
            // exactly one case: a drawer that closes while the trap is still arming has no
            // `_trap` to release and would otherwise keep a document-level keydown handler
            // for the rest of the page's life.
            this._releaseInterimEscape();
            this._releasePageInert();

            if (! this._trap) {
                return;
            }

            const trap = this._trap;

            // Cleared first. `deactivate()` calls `onDeactivate`, which sets `sidebarOpen`
            // to false and would arrive back here — and a second `deactivate()` on a torn
            // down trap is where this kind of code throws.
            this._trap = null;
            trap.deactivate(deactivateOptions);

            // `_opener` is deliberately not cleared here: `focus-trap` runs its whole
            // return-focus step — resolving the node through `setReturnFocus` included —
            // inside a `setTimeout(…, 0)` (`delayReturnFocus` defaults to true). Clearing
            // the reference on this line would therefore delete the answer before the
            // question is asked, and the resolver would fall through to the toggle in cases
            // where it knew a better target. It is overwritten on the next open and dropped
            // in `destroy()`.
        },
    };
}
