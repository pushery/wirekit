import { readPersistedFlag, writePersistedFlag } from '../utils/persisted-flag.js';
import { namesSomething, sameName } from '../utils/same-name.js';
import { timerDelay } from '../utils/timer-delay.js';

/**
 * Sidebar rail — the folded/expanded state of the sidebar itself.
 *
 * The same persisted-flag mechanic as the disclosures it contains, under a
 * different name because the templates bind different names: a section is
 * `open`, the rail is `collapsed`, and Alpine resolves a binding by the name it
 * finds in scope. One factory with a configurable property name would only move
 * that coupling somewhere harder to read.
 *
 * The disclosures reach this component's `collapsed` through the scope Alpine
 * merges down the tree — see `childrenVisible()` in sidebar-disclosure.js, which
 * is why the flag has to stay a plain property here rather than becoming a
 * getter.
 *
 * A trigger outside this component cannot call `toggle()` — Alpine merges scope
 * downwards only, so a button in a topbar is not in the sidebar's tree and never
 * sees it. Moving the toggle out would otherwise mean switching the collapsible mode
 * off and rebuilding this state, the persisted flag and the marker the items read, in
 * the app. So the state stays here and the outside reaches it through a window event
 * instead.
 *
 * The reader's choice and what is on screen are two values, the way they are on `app-rail`.
 * Below the shell's breakpoint the column is part of the navigation drawer, and a collapsed
 * column there would be a strip of nameless icons in an otherwise empty drawer, where a tap
 * navigates before any tooltip could name anything. So in the drawer the column shows its
 * names; the stored choice is not touched, and the next desktop draws the column the way the
 * reader left it. A sidebar with `drawer` is a drawer of its own below the breakpoint and shows its
 * names there too. Any other sidebar outside the shell keeps collapsing at every width.
 *
 * @param {Object}       config
 * @param {boolean}      [config.collapsed]  state on a first visit, before storage
 * @param {string|null}  [config.persist]    localStorage key; null keeps it ephemeral
 */
export default function wirekitSidebarRail(config = {}) {
    // The column's own element, kept from init(). Alpine binds `$el` to the element an expression
    // runs on, so `toggle()` from the collapse button inside the column would read that button:
    // its id in the announcement and its transition in the timer below. Before init(), as in a
    // harness that calls a method directly, `$el` answers.
    let columnElement = null;

    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        _arrivalTimer: null,

        // What is on screen, and what every binding reads: the width, `data-collapsed`, the
        // disclosures through the merged scope.
        collapsed: config.collapsed === true,
        // The reader's choice, which is what is stored.
        _chosen: config.collapsed === true,
        _viewport: null,
        _onViewportChange: null,

        /**
         * True while the column is on its way back to full width and the names have not been
         * let in yet. It exists because a label leaving is invisible and a label arriving is
         * not: a name laid out in a column that is still widening wraps onto extra lines, the
         * rows below it move down, and they move back once the column settles.
         *
         * A separate marker rather than delaying `data-collapsed`, and that is not caution:
         * every rule of the folded column keys off that attribute — centering, badge shape,
         * headings, the column width itself — and holding it back would hold all of them
         * back. This one is
         * read by exactly the rules that hide text, so the geometry moves on time and only
         * the words wait.
         */
        settling: false,
        // Only true just after a real expand. The label fade-in is an arrival animation:
        // it belongs to the moment the names come back into flow, not to a page that
        // loaded with the column already open, where every label would spend the
        // transition at partial opacity, below its contrast threshold.
        justExpanded: false,

        /**
         * Whether this column may animate its width yet. False for the first frame.
         *
         * The transition is declared on the element, so on a cold load — no cache, stylesheet
         * still in flight — the column lays out at its unstyled width, and the moment the CSS
         * lands the browser animates the arrival of the styled width. The reader sees a column
         * unfold on a page where nothing was toggled. With a warm cache the styles are there
         * before first paint and nothing shows; a hard reload is where it would show.
         *
         * Set after a frame rather than in `init()` itself: setting it synchronously lands in
         * the same style recalculation as the first paint, which is the thing being avoided.
         */
        ready: false,

        _persistKey: config.persist || null,
        /** The page set `collapsed`, so the store is not asked. Writes still go to it. */
        _pinned: config.pinned === true,
        // 'local' or 'cookie'. The helper defaults the same way, but naming it here keeps a
        // factory built by a test — which passes no config at all — on the documented store
        // rather than on whatever the helper's signature happens to say today.
        _persistDriver: config.persistDriver || 'local',
        _readyFrame: null,
        _onExternalToggle: null,
        _onWidthSettled: null,
        _settleFallback: null,

        init() {
            columnElement = this.$el;
            if (! this._pinned) {
                this._chosen = readPersistedFlag(this._persistKey, this._chosen, this._persistDriver);
            }

            // `64rem`, the shell's own breakpoint and rem-based like its `lg:` utilities, so a
            // reader with a larger root font size crosses both at the same moment.
            this._viewport = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
                ? window.matchMedia('(min-width: 64rem)')
                : null;
            this.collapsed = this._presented();

            // A rotation or a resize across the breakpoint moves the column into or out of the
            // drawer, and with it what it shows. The choice stays as it was.
            this._onViewportChange = () => {
                const next = this._presented();

                if (next !== this.collapsed) {
                    this.collapsed = next;
                    this._announce('viewport');
                }
            };
            this._viewport?.addEventListener?.('change', this._onViewportChange);

            // One frame, then the width may animate. `requestAnimationFrame` is guarded
            // because a plain unit harness has no browser globals — the same reason `$el` is
            // optional throughout this file.
            if (typeof requestAnimationFrame === 'function') {
                this._readyFrame = requestAnimationFrame(() => {
                    this.ready = true;
                });
            } else {
                this.ready = true;
            }

            // `width` only: this element transitions colors too, and any of those would
            // otherwise let the names in early. And only while the column widens to show its
            // names again: a step of the resize handle, or a window that changes its size, moves
            // the width as well, and fading the names in after each of those makes them blink.
            this._onWidthSettled = (event) => {
                if (event.propertyName === 'width' && event.target === this.$el && this.settling) {
                    this.settling = false;
                    this._markArrival();
                }
            };

            this.$el?.addEventListener?.('transitionend', this._onWidthSettled);

            this._onExternalToggle = (event) => {
                // An event with no id addresses every sidebar on the page, which is
                // right for the one-sidebar case that is nearly all of them. With an
                // id it addresses only that nav, so a page with two of them can drive
                // each separately instead of flipping both.
                const target = event?.detail?.id;
                if (namesSomething(target) && ! sameName(target, this.$el?.id)) {
                    return;
                }

                this.toggle();
            };

            window.addEventListener('wirekit:sidebar:toggle', this._onExternalToggle);

            // The state on arrival, so an outside trigger can render the correct
            // aria-expanded from its first paint rather than guessing. Without this
            // an external button either lies until the first click or has to read a
            // DOM attribute the component owns.
            //
            // Deferred, and that is the whole correctness of it. Announcing synchronously
            // inside init() fires before a trigger that sits after the sidebar in the
            // document has registered its `wirekit:sidebar:toggled.window` listener — Alpine
            // initializes in document order, so the listener does not exist yet and the
            // announcement lands on nobody. That order is not an edge case: it is the order
            // the documented external-trigger snippet uses, and the one
            // `header-placement="content"` produces, because a sidebar column comes before
            // the topbar that drives it. Announced synchronously, a persisted collapsed state
            // would render `aria-expanded="true"` on a collapsed sidebar until the first click.
            //
            // `$nextTick` and not a bare `setTimeout`: it is Alpine's own "after the current
            // work is finished", which is exactly the boundary that matters here, and it is
            // the idiom the rest of this directory already uses.
            this.$nextTick(() => this._announce('init'));
        },

        destroy() {
            if (this._onViewportChange) {
                this._viewport?.removeEventListener?.('change', this._onViewportChange);
                this._onViewportChange = null;
            }

            // Removed on teardown, not left behind: a Livewire navigation replaces the
            // sidebar, and a listener still holding the old component's `this` toggles
            // a node that is no longer in the document — the state then disagrees with
            // what is on screen and nothing looks broken until the next click.
            if (this._onExternalToggle) {
                window.removeEventListener('wirekit:sidebar:toggle', this._onExternalToggle);
                this._onExternalToggle = null;
            }

            // Both outlive the component otherwise: a listener holds the node it watches, and
            // a pending timeout fires into a torn-down scope.
            if (this._onWidthSettled) {
                this.$el?.removeEventListener?.('transitionend', this._onWidthSettled);
                this._onWidthSettled = null;
            }

            if (this._settleFallback) {
                clearTimeout(this._settleFallback);
                this._settleFallback = null;
            }

            // The arrival marker's own timer, and it is here for the rule every timer in this
            // package follows: a timeout a component opens is released on teardown, or it
            // fires into a scope that no longer exists.
            if (this._arrivalTimer) {
                clearTimeout(this._arrivalTimer);
                this._arrivalTimer = null;
            }

            if (this._readyFrame && typeof cancelAnimationFrame === 'function') {
                cancelAnimationFrame(this._readyFrame);
                this._readyFrame = null;
            }

        },

        /**
         * Whether the column sits in a drawer right now: below the breakpoint, inside the shell's
         * drawer or as a sidebar with `drawer`, which is a drawer of its own there.
         */
        _inDrawer() {
            return !! this._viewport && ! this._viewport.matches && !! this.$el?.closest?.('.wk-app-shell-aside, [data-wk-sidebar-drawer]');
        },

        /** What the column shows: the reader's choice, except in the drawer, which names its entries. */
        _presented() {
            return this._chosen && ! this._inDrawer();
        },

        toggle() {
            this._chosen = ! this._chosen;
            const next = this._presented();

            // In the drawer a toggle changes the choice for the next desktop and nothing on
            // screen, so there is no width to wait for.
            if (next === this.collapsed) {
                writePersistedFlag(this._persistKey, this._chosen, this._persistDriver);
                this._announce('toggle');

                return;
            }

            this.collapsed = next;

            if (this.collapsed) {
                // Narrowing: the names go at once, and nothing below them moves.
                clearTimeout(this._settleFallback);
                this.settling = false;
            } else {
                this.settling = true;

                // A belt for the case where `transitionend` never arrives — a zero duration,
                // `prefers-reduced-motion`, a column that is display:none while it changes.
                // Without it the names would never come back, which is worse than the shift
                // this exists to remove. Read off the element, because the duration is a
                // token a project can retune.
                clearTimeout(this._settleFallback);

                const column = columnElement ?? this.$el;
                const declared = typeof getComputedStyle === 'function' && column
                    ? getComputedStyle(column).transitionDuration || '0s'
                    : '0s';
                const longest = Math.max(
                    0,
                    ...declared.split(',').map((d) => parseFloat(d) * (d.includes('ms') ? 1 : 1000) || 0),
                );

                this._settleFallback = setTimeout(() => {
                    this.settling = false;
                    this._markArrival();
                }, timerDelay(longest + 80));
            }

            writePersistedFlag(this._persistKey, this._chosen, this._persistDriver);
            this._announce('toggle');
        },

        // Raise the arrival marker for exactly as long as the fade lasts, then drop it.
        // A marker that stayed would re-run the animation on the next unrelated re-render,
        // and one that never rose would leave the names snapping in. Collapsing raises
        // nothing: there the names leave at once.
        _markArrival() {
            if (this.collapsed) {
                return;
            }

            this.justExpanded = true;
            clearTimeout(this._arrivalTimer);
            this._arrivalTimer = setTimeout(() => {
                this.justExpanded = false;
            }, 600);
        },

        /**
         * Tell the page what the column shows, and why it says so now.
         *
         * `cause` is `init` for the announcement after the column starts, `toggle` when the reader
         * folds or opens it, and `viewport` when a resize moves it into or out of the drawer.
         * `collapsed` is what the column shows; `chosenCollapsed` is the reader's choice, the value
         * the sidebar's own store keeps. The two differ in the drawer, which names its entries
         * whatever was chosen. A page that keeps the choice on its server saves `chosenCollapsed`
         * on a `toggle` and on nothing else: the other two change no choice.
         *
         * @param {'init'|'toggle'|'viewport'} cause
         */
        _announce(cause) {
            window.dispatchEvent(
                new CustomEvent('wirekit:sidebar:toggled', {
                    // Optional chaining because the id is optional and because $el is an
                    // Alpine magic that a plain unit harness does not provide -- reading it
                    // unguarded would make the component untestable outside a browser.
                    detail: { id: (columnElement ?? this.$el)?.id || null, collapsed: this.collapsed, chosenCollapsed: this._chosen, cause },
                }),
            );
        },
    };
}
