/**
 * WireKit Notification Center Alpine component.
 *
 * A bell trigger with an unread badge that opens a panel of grouped,
 * actionable notifications. Manages read/unread state, type filtering, grouping
 * (by time bucket or type), and optimistic realtime insertion. Read-state
 * changes are emitted via bubbling events (`notification-read` /
 * `notification-read-all` / `notification-delete-read`) and the unread count is
 * mirrored to a hidden input for a wire:model bridge.
 *
 * Lifecycle resources held on `this`:
 *   - _rt (window event listener) — optional, created only when a
 *     `realtimeEvent` name is configured; removed in destroy(). Its callback
 *     does not dereference `this._rt`, so no post-destroy null-guard is needed
 *     (it only calls prepend()).
 *   - _stopRepair (MutationObserver) — puts the panel's placement back when a
 *     framework update erases it; released on every re-anchor, in close() and in
 *     destroy(). See the note beside `repairErasure` in _anchor().
 *   - _modelEvents — `change` and `blur` on the unread-count bridge for `wire:model.change`
 *     and `wire:model.blur`, which listen on that input alone (utils/model-events.js): `change`
 *     with every notification read or arrived, and `blur` when the reader leaves the bell and
 *     its panel. Disposed in destroy().
 *
 * @param {Object} config
 * @param {Array}  config.items - notifications [{id,type,title,body?,timeLabel?,read?,group?,href?,actionLabel?}]
 * @param {string} config.groupBy - 'none' | 'time' | 'type'
 * @param {Object} config.latestLabels - the summary's middle phrase in every form, translated by the
 *   view: sample count -> phrase (`PluralPhrases`), chosen by the unread count
 * @param {string} [config.latestLabel] - the same phrase in one form, for a factory mounted by hand
 * @param {Object} config.bellNames - the bell's name while something is unread, every form, with
 *   `:count` left for the count
 * @param {string} config.locale - BCP-47 tag whose plural rule chooses the forms
 * @param {string} config.otherGroupLabel - the heading over items without a `group` (or a `type`
 *   when grouped by type), translated by the view
 * @param {string} config.realtimeEvent - optional window event name to listen for new items
 */
import { focusIsWithin, position } from '../utils/floating.js';
import { pluralize } from '../utils/plural.js';
import { isComposing } from '../utils/ime.js';
import { anchorMoved, anchorSnapshot } from '../utils/scroll-anchor.js';
import { withOpenAlias } from '../utils/open-alias.js';
import { buildLazyPanel, lazyPanelTemplate } from '../utils/lazy-panel.js';
import { keepLazyEntriesThroughRenders } from '../utils/lazy-entries.js';
import { safeHref } from '../utils/safe-href.js';
import { outOfReachBeside } from '../utils/teleport.js';
import { watchModelEvents } from '../utils/model-events.js';
import { jsonValue, observeServerValue } from '../utils/server-value.js';
import { pressedTrigger } from '../utils/trigger-press.js';
import { isNamedOverlayOpen } from '../utils/overlay.js';

import { watchCurrent } from '../utils/watch-current.js';
/** The attribute that carries the notifications; see init(). */
const ITEMS_ATTRIBUTE = 'data-wk-items';

/**
 * What counts as a tab stop, for the two edges of the teleported panel.
 *
 * The same shape filter-builder, navigation-menu, hover-card and menubar each
 * declare — one selector per component rather than a shared util, because each
 * one pairs it with its own notion of "and actually usable right now" below.
 */
const PANEL_FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Is this element a tab stop the reader can actually reach right now?
 *
 * Two ways it can be present and not reachable, and this panel has both:
 *
 *   - `x-show` writes `display: none`, which leaves the element in the DOM and
 *     in every `querySelectorAll` result. "Mark all read" is exactly that — it
 *     is hidden while nothing is unread — and `focus()` on it does nothing, so
 *     the browser would drop focus on `<body>`.
 *   - The type filter is a ROVING-TABINDEX radiogroup, so every radio except the
 *     checked one carries `tabindex="-1"` while still matching
 *     `button:not([disabled])` — the selector clauses are an or, and a button
 *     satisfies the button clause whatever its tabindex says.
 *
 * The second one is the half a copy of another component's helper does not
 * have, and dropping it is invisible on the first filter: `focusables[0]` becomes
 * a radio the reader can never stand on, the Shift+Tab edge stops matching, and
 * focus leaves the document — on every filter but "All".
 */
function isTabStop(el) {
    if (typeof el.tabIndex === 'number' && el.tabIndex < 0) return false;

    return typeof el.getClientRects !== 'function' || el.getClientRects().length > 0;
}

/**
 * A notification as the panel keeps it, with its link target passed through `safeHref`.
 *
 * Both ways in pass through here: the list the server rendered and every realtime payload handed
 * to `prepend()`. A notification often carries what another user wrote, so a `javascript:` target
 * becomes `null`: the row draws as a button instead of a link, and the `notification-action` detail
 * carries no URL either. An item without a target is copied unchanged.
 */
function intake(item) {
    if (! item || item.href === undefined || item.href === null) {
        return { ...item };
    }

    const href = safeHref(item.href);

    return { ...item, href: href === '' ? null : href };
}

export default function wirekitNotificationCenter(config = {}) {
    return withOpenAlias({
        // The summary's middle phrase is translated server-side and travels in,
        // because the line is built here rather than in the template, where it
        // could be interpolated. It travels in every form, sample count -> phrase,
        // since it agrees with the count before it ("1 non lu", "3 non lus").
        _latestLabels: config.latestLabels || { 2: config.latestLabel || 'unread. Latest:' },
        // The bell's name with the count, in every form, the title already in it.
        _bellNames: config.bellNames || { 2: ':count unread' },
        _locale: config.locale,
        // The heading over the items that carry no group (or no type, grouped by type) is the
        // one heading the kit writes itself, so it travels in translated like the phrase above.
        _otherGroupLabel: config.otherGroupLabel || 'Other',

        /**
         * The summary line, and the key a group renders under.
         *
         * Both need optional chaining or nullish coalescing, and neither exists
         * in the grammar Alpine's CSP build parses: written in the template,
         * this component would go silent under a strict Content-Security-Policy.
         * The fallbacks are the point of both expressions, so they live here
         * whole rather than spelled out with && chains at the binding.
         */
        get summaryLine() {
            if (this.unreadCount <= 0) {
                return '';
            }

            const latest = this.items.length > 0 && this.items[0].title ? this.items[0].title : '';

            return this.unreadCount + ' ' + pluralize(this._latestLabels, this.unreadCount, this._locale) + ' ' + latest;
        },

        // The bell's accessible name while something is unread.
        bellName() {
            return pluralize(this._bellNames, this.unreadCount, this._locale);
        },

        /**
         * Whether the panel is open, under a name of its own. The row trigger stands inside a
         * tooltip, whose data has an `isOpen` too, and an expression on the row reads the nearest
         * one: `isOpen` there would be the tooltip's.
         */
        get panelOpen() {
            return this.isOpen;
        },

        groupKey(group) {
            return group && group.label ? group.label : 'all';
        },

        items: Array.isArray(config.items) ? config.items.map(intake) : [],
        groupBy: config.groupBy || 'none',
        activeFilter: 'all',
        isOpen: !!config.open, // start open (inline embeds, docs demos)
        _rt: null,
        _onScroll: null,
        // Disconnects the observer that puts the placement back after a framework update erases
        // it. See the note beside `repairErasure` in _anchor().
        _stopRepair: null,
        // The task that reads, after a Tab the browser handled, whether the focus left the panel.
        _tabLeftTimer: null,
        _modelEvents: null,
        // Where the bell stood when the panel opened — see utils/scroll-anchor.js.
        _anchorAt: null,
        _onResize: null,
        // The observer that follows the server's notifications; see init(). Disconnected in
        // destroy().
        _stopItemsSync: null,
        // The name of the question before Delete read, read from the root in init(); empty while
        // the panel deletes without asking.
        _deleteReadQuestion: '',

        init() {
            // The name of the question before Delete read, when the panel asks one, read here on
            // the root: closeOutside() runs from the teleported panel.
            this._deleteReadQuestion = this.$el?.dataset?.wkDeleteReadQuestion || '';
            // The notifications reach this component on an attribute of the root rather than in
            // `x-data`, so that attribute renders the same on every update. A morph that changed
            // it would have Alpine reset the component to the new expression and initialize it
            // again, which would close an open panel under the reader each time a notification
            // arrived.
            // Read here, followed below; items passed in `config`, as by a factory built outside
            // Blade, come first. `$root` is checked rather than assumed for the same reason.
            if (config.items === undefined && typeof this.$root?.getAttribute === 'function') {
                const items = jsonValue(this.$root.getAttribute(ITEMS_ATTRIBUTE));

                if (Array.isArray(items)) {
                    this.items = items.map(intake);
                }
            }

            // Notifications the server changed replace the list, and an open panel stays open.
            this._stopItemsSync = observeServerValue(this.$root, (raw) => {
                const items = jsonValue(raw);

                if (Array.isArray(items)) {
                    this.items = items.map(intake);
                }
            }, ITEMS_ATTRIBUTE);

            // Optional realtime bridge: dispatch `new CustomEvent(name, {detail})`
            // on window (e.g. from Laravel Echo) and the panel prepends it.
            if (config.realtimeEvent) {
                this._rt = (e) => this.prepend(e.detail);
                window.addEventListener(config.realtimeEvent, this._rt);
            }
            // Close on page scroll / viewport resize. The teleported panel is
            // position:fixed, anchored once on open — when the page scrolls under
            // it, the panel strands visually detached from the bell (it stays in
            // place when the page scrolls away under it). Scrolling inside the
            // panel (a long notification list) must keep working — only scrolls
            // originating outside the panel dismiss it. Capture catches every
            // scroller (document + nested containers); passive per perf-hygiene.
            // Same pattern as the navigation-menu flyout.
            if (typeof window !== 'undefined') {
                this._onScroll = (e) => {
                    if (!this.isOpen) return;
                    const panel = this.$refs.panel;
                    if (panel && e.target instanceof Node && panel.contains(e.target)) return;
                    // Only a scroll that moved the bell has stranded anything — utils/scroll-anchor.js.
                    if (!anchorMoved(this._anchorAt, this.$refs.bell)) return;
                    this.close();
                };
                window.addEventListener('scroll', this._onScroll, { passive: true, capture: true });
                // A resize strands the one-shot fixed anchor the same way, and only then: a browser
                // delivers it late, and a phone fires one when its keyboard comes up, while the bell
                // stands where it stood.
                this._onResize = () => {
                    if (this.isOpen && anchorMoved(this._anchorAt, this.$refs.bell)) this.close();
                };
                window.addEventListener('resize', this._onResize, { passive: true });
            }
            // A render of the Livewire component around a lazy center must neither remove the panel
            // it built nor keep a panel the server no longer draws. An opening that does not come
            // through toggle(), markup writing `isOpen` or the deprecated `open` alias, still finds a
            // panel: it is built a tick after the write.
            if (lazyPanelTemplate(this.$root)) {
                keepLazyEntriesThroughRenders();
                watchCurrent(this, 'isOpen', (open) => {
                    if (open) this.preparePanel();
                });
            }

            // Demos / inline embeds can start open — anchor the teleported panel
            // once it's in the DOM. A lazy center that starts open builds its panel here.
            // The bell's position is recorded beside the anchoring, as toggle() records it:
            // without it the first resize or scroll anywhere counts as one that moved the bell
            // and closes the panel. It waits for the tick because the bell's ref registers after
            // init() has run.
            if (this.isOpen) this.preparePanel();
            if (this.isOpen) {
                this.$nextTick(() => {
                    this._anchorAt = anchorSnapshot(this.$refs.bell);
                    this._anchor();
                });
            }

            this._modelEvents = watchModelEvents(this.$root, () => this.$refs?.model);
        },
        destroy() {
            this._stopItemsSync?.();
            this._stopItemsSync = null;
            this._modelEvents?.dispose();
            this._modelEvents = null;
            this._stopRepair?.();
            this._stopRepair = null;

            if (this._rt && config.realtimeEvent) {
                window.removeEventListener(config.realtimeEvent, this._rt);
                this._rt = null;
            }
            if (this._onScroll) {
                window.removeEventListener('scroll', this._onScroll, { capture: true });
                this._onScroll = null;
            }
            if (this._onResize) {
                window.removeEventListener('resize', this._onResize);
                this._onResize = null;
            }

            clearTimeout(this._tabLeftTimer);
            this._tabLeftTimer = null;
        },

        // ── Derived state ────────────────────────────────────────────────
        get readCount() {
            return this.items.filter((i) => i.read).length;
        },
        get unreadCount() {
            return this.items.filter((i) => !i.read).length;
        },
        // Distinct types present, for the filter tabs.
        get types() {
            return [...new Set(this.items.map((i) => i.type).filter(Boolean))];
        },
        get filteredItems() {
            if (this.activeFilter === 'all') return this.items;
            return this.items.filter((i) => i.type === this.activeFilter);
        },
        // [{label, items}] grouped per groupBy ('none' → one unlabeled group).
        get groups() {
            const list = this.filteredItems;
            if (this.groupBy === 'none') return [{ label: null, items: list }];
            const key = this.groupBy === 'type' ? 'type' : 'group';
            const map = new Map();
            list.forEach((i) => {
                const g = i[key] || this._otherGroupLabel;
                if (!map.has(g)) map.set(g, []);
                map.get(g).push(i);
            });
            return [...map.entries()].map(([label, items]) => ({ label, items }));
        },
        get isEmpty() {
            return this.filteredItems.length === 0;
        },

        // ── Panel control ────────────────────────────────────────────────
        /**
         * Build the panel of a lazy center before it opens, on the pointer or the focus on the
         * trigger, so its rows have started by the time the reader presses it. A center that is
         * not lazy, or is built, is left alone.
         */
        preparePanel() {
            buildLazyPanel(lazyPanelTemplate(this.$root));
        },
        toggle() {
            // Built before `isOpen` turns true, so a lazy panel starts hidden and opens with its
            // transition.
            if (! this.isOpen) this.preparePanel();
            this.isOpen = !this.isOpen;
            if (this.isOpen) {
                this._anchorAt = anchorSnapshot(this.$refs.bell);
                this.$nextTick(async () => {
                    await this._anchor();
                    // Not when the panel closed while it was opening. Alpine holds this callback while
                    // the panel's transition starts, and an Escape in that frame closes the panel, hands
                    // the focus to the bell and lets the callback run: a focus moved into the leaving
                    // panel would drop to the page as it hides.
                    if (! this.isOpen) return;
                    // Not when the reader already moved into the panel while it was being positioned.
                    // Every focus in the panel keeps the page still: the panel is fixed to the bell, so a
                    // scroll the browser makes to show a focused element only moves the bell, and a
                    // scroll that moves the bell closes the panel (_onScroll).
                    if (! focusIsWithin(this.$refs.panel)) this.$refs.panel?.focus({ preventScroll: true });
                });
            }
        },
        /**
         * Escape closes the open flyout and hands the focus back to the bell.
         *
         * Heard on the bell, in the panel, and on the window for a press from anywhere
         * else. The press that closes the flyout is marked as handled, so a modal or a
         * drawer around the bell stays open: its focus trap reads Escape on the document,
         * after the bell and the panel. A press that something else already handled is
         * left alone, which is the window listener's case when a modal opened above the
         * open flyout: that press closed the modal, and the flyout is the next one's.
         *
         * @param {KeyboardEvent} event
         */
        escapeFlyout(event) {
            // An Escape that abandons an input method's conversion belongs to the input method.
            if (isComposing(event)) return;

            if (! this.isOpen || event?.defaultPrevented) return;

            event?.preventDefault();
            this.close(true);
        },

        /**
         * The panel's press outside. The panel is teleported out of the root, so `click.outside`
         * counts the trigger as outside, and the click that opens the panel could close it in
         * the same click; the trigger's own click toggles it (utils/trigger-press.js).
         *
         * A press in an alert dialog, or any press while the panel's question before Delete read
         * is open, answers that dialog and leaves the panel open: the dialog stands in the overlay
         * root, outside the panel, and the panel holds the button its Cancel gives the focus back
         * to and the list its yes gives it to. The question can close before the press reaches the
         * document, so the press is also judged by where it landed.
         */
        closeOutside(event) {
            const question = this._deleteReadQuestion;
            const inADialog = typeof event?.target?.closest === 'function' && event.target.closest('[role="alertdialog"]') !== null;

            if (inADialog || (question && isNamedOverlayOpen('wirekit-alert-dialog-show', question))) {
                return;
            }

            if (! pressedTrigger(event, this, 'bell')) {
                this.close();
            }
        },

        close(restoreFocus = false) {
            this.isOpen = false;
            this._stopRepair?.();
            this._stopRepair = null;

            if (restoreFocus) this.$refs.bell?.focus();
        },

        /**
         * The panel's tab stops, in DOM order, re-read on every keypress.
         *
         * Never cached: "Mark all read" appears and disappears with the unread
         * count, the filter row appears once a second type exists, the empty
         * state replaces the rows, and the checked radio moves. Any of those
         * changes which element is the first or the last one.
         */
        _panelFocusables() {
            const panel = this.$refs.panel;

            return panel ? [...panel.querySelectorAll(PANEL_FOCUSABLE)].filter(isTabStop) : [];
        },

        /**
         * Move to the control that follows the bell on the page.
         *
         * Where a forward Tab out of the flyout belongs: the panel is drawn
         * beside the bell, so leaving it should continue from the bell and not
         * from the end of the document, where the panel's markup happens to
         * live. Anything inside the bell is skipped (a descendant also "follows"
         * it by document position), and so is this component's own panel. On the
         * page the whole overlay root is skipped, since it holds every other
         * teleported panel. Inside a modal or drawer the bell sits in that
         * dialog's teleported clone, and only the clone is in reach (see
         * `outOfReachBeside()`).
         */
        _focusAfterBell() {
            const bell = this.$refs.bell;

            if (! bell) return;

            const outOfReach = outOfReachBeside(bell);
            const panel = this.$refs.panel;

            const next = [...document.querySelectorAll(PANEL_FOCUSABLE)].find((el) => {
                if (bell.contains(el)) return false;
                if (panel?.contains(el)) return false;
                if (outOfReach(el)) return false;
                if (! isTabStop(el)) return false;

                return Boolean(bell.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING);
            });

            next?.focus({ preventScroll: true });
        },

        /**
         * Tab pressed inside the flyout — handle both of its edges.
         *
         * Neither Edge is what the browser would do, because the panel is
         * teleported to the end of `<body>` while it is drawn beside the bell,
         * and sequential focus order follows the DOM rather than the screen.
         * Opening moves focus into the panel, so on its own a Tab off the last
         * notification would leave the document for the browser chrome, and a
         * Shift+Tab would land on whatever precedes the overlay root — both with
         * `role="dialog"` still open and painted over the page, the reader's panel
         * and place lost in one keystroke.
         *
         * Leaving closes it, which is what this flyout's other three dismissals
         * already mean: Escape, a click outside and a page scroll all return the
         * reader to the page. A non-modal dialog is left, not escaped from — so
         * a focus trap is deliberately not used here, the same call filter-builder
         * records for the identical shape. There is no `aria-modal` and no scroll
         * lock, and a trap would also have to be taught about the roving-tabindex
         * radiogroup and the `tabindex="0"` scroll region the panel already owns.
         *
         * The backward edge also fires on the panel container itself. Opening
         * focuses `$refs.panel`, which is `tabindex="-1"` and therefore not a tab
         * stop and never equal to `focusables[0]` — so the very first Shift+Tab
         * after opening is the one edge a `focusables`-only check does not catch.
         */
        tabWithinPanel(event) {
            const panel = this.$refs.panel;

            if (! panel) return;

            const focusables = this._panelFocusables();

            if (event.shiftKey) {
                if (document.activeElement !== panel && document.activeElement !== focusables[0]) {
                    this._closeOnceTabHasLeft(true);

                    return;
                }

                event.preventDefault();
                // Identical to Escape: close and hand focus back to the bell.
                this.close(true);

                return;
            }

            // With nothing focusable inside, the container is both the first and
            // the last stop the reader can be standing on.
            const last = focusables.length ? focusables[focusables.length - 1] : panel;

            if (document.activeElement !== last) {
                this._closeOnceTabHasLeft(false);

                return;
            }

            event.preventDefault();
            // Focus moves before the panel hides. `x-show` writes `display: none`,
            // and hiding the subtree that holds focus makes the browser drop it on
            // `<body>` — after our own focus() call, which would then have
            // accomplished nothing.
            this._focusAfterBell();
            this.close();
        },

        /**
         * A Tab that is no edge by the list above is the browser's to handle, and its tab order
         * is not always that list: WebKit passes buttons and links by unless the reader has
         * asked for them, so its last stop inside the flyout can come before the last element
         * here. The key then carries the focus out, and no edge was seen.
         *
         * So the outcome is read in the task after the key: a focus that has left the panel
         * closes the flyout as an edge does, back to the bell or on to the control after it.
         *
         * @param {boolean} backward - Shift was held.
         */
        _closeOnceTabHasLeft(backward) {
            const panel = this.$refs.panel;

            clearTimeout(this._tabLeftTimer);
            this._tabLeftTimer = setTimeout(() => {
                this._tabLeftTimer = null;

                if (! this.isOpen || focusIsWithin(panel)) {
                    return;
                }

                if (backward) {
                    this.close(true);

                    return;
                }

                this._focusAfterBell();
                this.close();
            }, 0);
        },

        // Anchor the teleported (fixed) panel to the bell. Prefers opening toward
        // the inline-end (bottom-start = left-aligned, so the panel extends to the
        // right into available space); the shift along the bell pulls it back
        // on-screen when the right edge would overflow (e.g. a top-right navbar
        // bell). There is no shift across it: below the bell that axis is the
        // vertical one, and a shift there would lift the panel over the bell.
        // Teleporting to <body> escapes any clipping/stacking ancestor so the
        // flyout is never hidden behind sibling content.
        async _anchor() {
            if (this.$refs.bell && this.$refs.panel) {
                this._stopRepair?.();
                this._stopRepair = null;

                const placement = await position(this.$refs.bell, this.$refs.panel, {
                    // Capped to the room on its side of the bell on a short viewport and scrolled
                    // inside, so a phone held sideways or a page zoomed to 400% keeps every entry
                    // reachable (WCAG 1.4.10).
                    fitViewport: true,
                    placement: 'bottom-start',
                    offset: 8,

                    // Everything this call writes is inline style, and a framework update patches
                    // the panel against its own template, whose `style` attribute carries none of
                    // it: after a refresh the same node has no `top` and the same box.
                    //
                    // The unchanged box is why this is `repairErasure` and not
                    // `autoReposition`: no resize means `autoUpdate` sees nothing, because it
                    // observes boxes rather than the style attribute.
                    //
                    repairErasure: true,
                });

                if (placement && typeof placement.stop === 'function') {
                    if (this.isOpen) {
                        this._stopRepair = placement.stop;
                    } else {
                        placement.stop();
                    }
                }
            }
        },

        // ── Mutations ────────────────────────────────────────────────────
        markRead(id) {
            this.items = this.items.map((i) => (i.id === id ? { ...i, read: true } : i));
            this._emit('notification-read', { id });
        },
        // Row activation = mark read + announce which notification was clicked
        // via a bubbling `notification-action` (id + href when present). The
        // developer listens and navigates / opens a panel / calls Livewire —
        // the component never navigates by itself. Rows with `href` also render
        // as real links (native navigation + middle-click keep working on top
        // of the event).
        activate(item) {
            this.markRead(item.id);
            this._emit('notification-action', { id: item.id, href: item.href ?? null });
        },
        markAllRead() {
            // The button shows only while something is unread, so it takes itself away, and it
            // held the focus: the browser would drop it to the page with the panel still open.
            // Whether it held it is read now, while it is still in the document; the first row
            // takes it once the list has re-rendered, or the list itself when it is empty.
            const handOver = this._holdsFocus('data-wk-mark-all-read');

            this.items = this.items.map((i) => ({ ...i, read: true }));
            this._emit('notification-read-all', {});

            if (handOver) {
                this._focusList();
            }
        },
        // Takes the read notifications out of the list and names them in a bubbling
        // `notification-delete-read`, so the application deletes them where they are stored. Like
        // marking all read, the list changes at once and nothing waits for an answer.
        deleteRead() {
            // The button shows only while something is read, so it takes itself away as well.
            const handOver = this._holdsFocus('data-wk-delete-read');
            const ids = this.items.filter((i) => i.read).map((i) => i.id);

            this.items = this.items.filter((i) => ! i.read);
            this._emit('notification-delete-read', { ids });

            if (handOver) {
                this._focusList();
            }
        },
        // Whether the element that holds the focus carries the given marker, read before the
        // change that removes it from the document.
        _holdsFocus(marker) {
            return typeof document !== 'undefined'
                && !! document.activeElement
                && typeof document.activeElement.hasAttribute === 'function'
                && document.activeElement.hasAttribute(marker);
        },
        // The focus goes to the first row once the list has re-rendered, or to the list itself
        // when it is empty, so it stays in the open panel.
        _focusList() {
            const place = () => {
                const panel = this.$refs && this.$refs.panel;

                if (! panel || typeof panel.querySelector !== 'function') {
                    return;
                }

                const target = panel.querySelector('[data-wk-notification-row]')
                    ?? panel.querySelector('[data-wk-notification-list]');

                if (target && typeof target.focus === 'function') {
                    target.focus({ preventScroll: true });
                }
            };

            if (typeof this.$nextTick === 'function') {
                this.$nextTick(place);
            } else {
                place();
            }
        },
        setFilter(type) {
            this.activeFilter = type;
        },
        // Radio-group keyboard model for the filter row: arrows move and select
        // (selection follows focus, per the ARIA radio pattern), wrapping at the
        // ends. Focus lands on the newly active radio via its data-filter hook.
        //
        // Resolved through `$refs.panel`, never `$root`. The radios live in the
        // panel, and the panel is teleported to `#wk-overlay-root` at the end of
        // <body> — so it is not a descendant of the element `$root` is bound to,
        // and a downward `querySelector` from there would find nothing. Selection
        // moves before the focus does, so that failure would be quiet rather than
        // loud: `activeFilter` would change, the roving `:tabindex` would turn the
        // radio under the reader's focus into -1 and `:aria-checked` turn it false,
        // and the ring would stay on a radio that is no longer the selected one.
        // Same reason the scroll guard and the panel focus walk above read the ref.
        filterMove(dir) {
            const order = ['all', ...this.types];
            const i = Math.max(0, order.indexOf(this.activeFilter));
            const next = order[(i + dir + order.length) % order.length];
            this.setFilter(next);
            this.$nextTick(() => {
                const sel = (typeof CSS !== 'undefined' && CSS.escape) ? CSS.escape(next) : next;
                const panel = this.$refs.panel;
                const radio = panel && panel.querySelector(`[data-filter="${sel}"]`);
                if (radio) radio.focus({ preventScroll: true });
            });
        },
        // Optimistic realtime insert — dedup by id, newest first, unread.
        prepend(item) {
            if (item && item.id !== undefined && !this.items.some((i) => i.id === item.id)) {
                this.items = [{ ...intake(item), read: false }, ...this.items];
                this._emit('notification-new', { id: item.id });
            }
        },

        _emit(name, detail) {
            // From the component's root, not through `$dispatch`: that starts the event at the
            // element whose handler called in, and the rows and "mark all read" sit in the panel
            // teleported to the overlay root, outside the component. The event would climb to
            // <body> past every element of it, and a listener on its tag would never hear it.
            // A component already taken out of the page has no root, and nothing to tell.
            this.$root?.dispatchEvent(new CustomEvent(name, { detail, bubbles: true, composed: true }));
            if (this.$refs.model) {
                this.$refs.model.value = String(this.unreadCount);
                this.$refs.model.dispatchEvent(new Event('input', { bubbles: true }));
            }

            // Every emission is a notification read or arrived, committed at once.
            this._modelEvents?.commit();
        },
    });
}
