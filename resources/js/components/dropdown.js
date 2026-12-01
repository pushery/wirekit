/**
 * WireKit Dropdown Alpine Component.
 *
 * Handles positioning via Floating UI, keyboard navigation (arrow keys),
 * click-outside closing, and ARIA menu pattern.
 */
import { coordinateOverlay } from '../utils/overlay-coordination.js';
import { focusIsWithin, placementReference, position } from '../utils/floating.js';
import { typeAheadIndex } from '../utils/roving-focus.js';
import { isRendered } from '../utils/rendered.js';
import { withOpenAlias } from '../utils/open-alias.js';
import { buildLazyPanel, lazyPanelTemplate } from '../utils/lazy-panel.js';
import { keepLazyEntriesThroughRenders } from '../utils/lazy-entries.js';
import { registerSharedDropdown } from '../utils/shared-dropdowns.js';

import { watchCurrent } from '../utils/watch-current.js';
/**
 * @param {Object} config - Dropdown configuration from Blade
 * @param {string} config.placement - Floating UI placement
 * @param {number} config.offset - Distance between trigger and panel in px
 * @param {string} [config.shared] - The name a shared dropdown answers to: it draws no trigger,
 *     and the triggers of a list's rows open it by this name (utils/shared-dropdowns.js)
 */
export default function wirekitDropdown(config = {}) {
    // The scope of the trigger a shared panel stands at, which its `aria-expanded` follows. Held
    // here, outside the component's data: that scope is an Alpine proxy itself, and the data's
    // reactive form would wrap it a second time on every read.
    let openerScope = null;

    return withOpenAlias({
        isOpen: false,
        // Read by the panel through the scope chain, which survives its teleport.
        panelId: config.panelId || '',
        _placement: config.placement || 'bottom-start',
        _offset: config.offset ?? 8,

        // Stored cleanup handler for destroy()
        _navCleanup: null,
        // Cross-close channel — see utils/overlay-coordination.js. Two sibling
        // dropdowns standing open at once overlap; opening one closes the rest.
        _coordination: null,
        // Floating UI autoUpdate teardown handle (set in show(), called in close()
        // + destroy()). Keeping the panel pinned to its trigger on scroll/resize
        // attaches ancestor-scroll + resize listeners; they must be torn down on every
        // close path or they leak.
        _stopAutoUpdate: null,
        // Puts the panel's id back after a morph's patch takes it off (see _keepPanelId()).
        _panelIdObserver: null,

        // Type-ahead state. The buffer is what the reader has typed so far; the timer is
        // what forgets it. Both are torn down in close() and destroy(), so no pending
        // timeout fires into a closed menu.
        _typeAheadBuffer: '',
        _typeAheadTimer: null,

        // A shared dropdown: its name, the trigger that opened it, the values it brought, and the
        // function that takes the name back in destroy().
        _sharedName: typeof config.shared === 'string' ? config.shared : '',
        _opener: null,
        _values: {},
        _stopShared: null,

        init() {
            // The panel's id is written here rather than bound in the template.
            //
            // An `x-bind:id="panelId"` on the panel reads the value out of this scope,
            // which is correct across the teleport (Alpine keeps the scope; `closest()`
            // would not) and wrong across a Livewire morph: the morph re-evaluates the
            // binding in a scope that no longer has `panelId`, and it throws
            // `panelId is not defined`. A JavaScript error during a morph ends evaluation
            // at that point, so whatever the same pass would have done next does not
            // happen, and nothing turns red, because a console error is not a failed
            // assertion.
            //
            // Assigning it imperatively removes the last scope-dependent expression from
            // the teleported node, which cannot be re-evaluated in a scope it does not
            // belong to. A morph still patches the panel against its template, and the
            // template carries no id, so the update takes the id off; `_keepPanelId()`
            // puts it back.
            // After the tick, not during init(). Alpine walks a component's
            // children only once the parent's init() has returned, and the panel
            // lives inside a child `<template x-teleport>` — so at init() time
            // `$refs.panel` is not registered yet, the guard in _applyPanelId()
            // takes its silent branch, and the id is never written. Every
            // trigger's `aria-controls` then announces a relationship to an
            // element that is not in the document.
            //
            // Writing the id is safe because of the panel's `wire:key`: without
            // it the morph would key the panel by its id, and a mismatch would
            // swap it for a scopeless clone. With the key, both sides of the
            // morph agree and the node is patched rather than replaced. Each half
            // needs the other.
            this.$nextTick(() => {
                this._applyPanelId();
                this._keepPanelId();
            });

            // A shared dropdown answers to its name, which its triggers ask for when they are used.
            if (this._sharedName !== '') {
                this._stopShared = registerSharedDropdown(this._sharedName, this);
            }

            // Cleanup on Livewire SPA navigation, the trigger of a shared panel with it.
            this._navCleanup = () => {
                this.isOpen = false;

                if (openerScope) {
                    openerScope.isOpen = false;
                }
            };
            // Not `once`: a component inside `@persist` is carried to the next page without a new
            // `init()`, and still has to close on every page change after the first.
            document.addEventListener('livewire:navigating', this._navCleanup);

            // Sibling dropdowns close when this one opens. Two panels standing
            // open at once overlap, which is what a reader sees rather than a
            // console error — so nothing reports it.
            this._coordination = coordinateOverlay({
                channel: 'wirekit:dropdown-open',
                root: this.$root,
                onOther: () => this.close(),
            });

            // A render of the Livewire component around a lazy dropdown must neither remove the
            // panel it built nor keep a panel the server no longer draws.
            if (lazyPanelTemplate(this.$root)) {
                keepLazyEntriesThroughRenders();
                // An opening that does not come through show(), markup writing `isOpen` or the
                // deprecated `open` alias, still finds a panel: it is built a tick after the write.
                watchCurrent(this, 'isOpen', (open) => {
                    if (open) this.preparePanel();
                });
            }
        },

        /**
         * Build the panel of a lazy dropdown before it opens, on the pointer or the focus on the
         * trigger, so its rows have started by the time the reader presses it. The panel takes its
         * id at once, and the trigger names it from the next time it writes its attributes. A
         * dropdown that is not lazy, or is built, is left alone.
         */
        preparePanel() {
            if (buildLazyPanel(lazyPanelTemplate(this.$root))) {
                this._applyPanelId();
                this._keepPanelId();
            }
        },

        /**
         * Put the panel id on the panel node.
         *
         * The value is preferred from the root's own attribute over this scope, because
         * the attribute is a fact about the DOM and survives anything the scope does not.
         */
        _applyPanelId() {
            const panel = this.$refs.panel;
            const id = (this.$el && this.$el.dataset && this.$el.dataset.wkPanelId) || this.panelId;

            // Only where it differs: the observer that puts it back sees this write as well.
            if (panel && id && panel.id !== id) {
                panel.id = id;
            }
        },

        /**
         * Put the panel's id back when a Livewire update takes it off.
         *
         * The morph patches the teleported panel against a copy of its template, and the
         * template carries no id, since the id is written above and not in the markup. Every
         * update of a component around the dropdown removed it, and the trigger's
         * `aria-controls` named an element that was not in the document.
         */
        _keepPanelId() {
            const panel = this.$refs.panel;

            if (! panel || typeof MutationObserver !== 'function' || this._panelIdObserver) {
                return;
            }

            this._panelIdObserver = new MutationObserver(() => this._applyPanelId());
            this._panelIdObserver.observe(panel, { attributes: true, attributeFilter: ['id'] });
        },

        /**
         * The trigger's root element, the one the panel is placed against.
         *
         * `$refs.trigger` first, then the DOM marker, and the marker is the one that answers. The
         * trigger declares its own `x-data`, so it is a scope root, and an `x-ref` registers into
         * the closest one: the ref belongs to the trigger's scope, not to this component's. This
         * component's methods read their own scope, so they see the panel's ref and not this one,
         * whichever element called them.
         *
         * `$root`, not `$el`: `close()` also runs from a handler on the panel, and the panel does
         * not contain the trigger.
         *
         * A shared dropdown has no trigger of its own: its trigger is the one that opened it, and
         * none while a Livewire render has taken that one off the page.
         */
        _triggerElement() {
            if (this._sharedName !== '') {
                return this._opener && this._opener.isConnected !== false ? this._opener : null;
            }

            return this.$refs.trigger ?? this.$root?.querySelector('[data-wk-dropdown-trigger]') ?? null;
        },

        /**
         * Whether a key event comes from this dropdown's trigger, and not from a field or a control
         * that stands elsewhere in the root.
         *
         * @param {Event} event
         * @returns {boolean}
         */
        _fromTrigger(event) {
            const trigger = this._triggerElement();

            return !! trigger && typeof trigger.contains === 'function' && trigger.contains(event.target);
        },

        destroy() {
            this._resetTypeAhead();
            this._coordination?.stop();
            this._coordination = null;

            if (this._navCleanup) {
                document.removeEventListener('livewire:navigating', this._navCleanup);
            }
            this._stopAutoUpdate?.();
            this._stopAutoUpdate = null;
            this._panelIdObserver?.disconnect();
            this._panelIdObserver = null;
            this._stopShared?.();
            this._stopShared = null;
        },

        /**
         * Toggle dropdown open/close state.
         */
        toggle() {
            if (this.isOpen) {
                this.close();
            } else {
                this.show();
            }
        },

        /**
         * Open a shared dropdown at one of its triggers, with the values that trigger brings.
         *
         * Opened from another trigger, the panel moves to the new one: the trigger it stood at is
         * told it is closed, and the entries read the new values. `scope` is the trigger's own
         * Alpine scope, whose `isOpen` its `aria-expanded` follows.
         *
         * @param {Element} trigger the trigger's root, the element the panel is placed against
         * @param {Record<string, unknown>} values the names and values the entries read
         * @param {?object} scope the trigger's scope
         * @returns {Promise<void>|undefined}
         */
        openFrom(trigger, values = {}, scope = null) {
            if (this._sharedName === '' || ! trigger) {
                return undefined;
            }

            if (openerScope && openerScope !== scope) {
                openerScope.isOpen = false;
            }

            this._opener = trigger;
            openerScope = scope;
            this._values = values && typeof values === 'object' ? values : {};

            if (scope) {
                scope.isOpen = true;
            }

            return this.show();
        },

        /**
         * Close a shared panel on a click beside it.
         *
         * The panel listens itself: the root of a shared dropdown draws nothing, and Alpine's
         * `click.outside` ignores an element without a size. A click on a trigger of this dropdown
         * is that trigger's to answer, which moves the panel or closes it.
         *
         * @param {Event} event
         */
        closeOutside(event) {
            const target = event?.target;
            const trigger = target && typeof target.closest === 'function'
                ? target.closest('[data-wk-dropdown-for]')
                : null;

            if (trigger && trigger.getAttribute('data-wk-dropdown-for') === this._sharedName) {
                return;
            }

            this.close();
        },

        /**
         * Close a shared panel on the click of one of its entries, as a menu closes when an entry
         * is chosen.
         *
         * A dropdown of its own closes then because its panel is teleported out of its root, so a
         * click on an entry counts as a click outside the root. A shared root draws nothing and
         * hears no click outside it, so the panel closes itself. An entry that opens a submenu
         * keeps the menu open.
         *
         * @param {Event} event
         */
        closeOnEntry(event) {
            const target = event?.target;
            const entry = target && typeof target.closest === 'function'
                ? target.closest('[role=menuitem]:not([aria-disabled=true]), [role=menuitemradio]:not([aria-disabled=true]), [role=menuitemcheckbox]:not([aria-disabled=true])')
                : null;

            if (entry && ! entry.hasAttribute('aria-haspopup')) {
                this.close();
            }
        },

        /**
         * Hand the values of the trigger that opened a shared panel to the scope its entries read
         * (components/dropdown-values.js).
         */
        _handValues() {
            const holder = this.$refs.panel?.querySelector?.('[data-wk-dropdown-values]') ?? null;

            if (! holder) {
                return;
            }

            const alpine = globalThis.Alpine;
            const values = alpine && typeof alpine.$data === 'function' ? alpine.$data(holder) : holder._x_dataStack?.[0];

            values?._wkTake?.(this._values);
        },

        /**
         * Open dropdown and position panel relative to trigger.
         */
        async show() {
            // Built before `isOpen` turns true, so a lazy panel starts hidden and opens with its
            // transition, and the trigger's `aria-expanded` write names the panel it opened.
            this.preparePanel();
            this.isOpen = true;
            this._coordination?.announce();

            // Wait for Alpine to render the panel, then position it
            await this.$nextTick();

            // Closed inside the tick: `close()` found no observer then, so one started from
            // here would follow a hidden panel.
            if (! this.isOpen) return;

            // After the tick: a lazy panel is built by now, its scope of values with it.
            if (this._sharedName !== '') {
                this._handValues();
            }

            const trigger = this._triggerElement();
            const panel = this.$refs.panel;

            if (trigger && panel) {
                this._stopAutoUpdate?.();
                const { stop } = await position(placementReference(trigger), panel, {
                    placement: this._placement,
                    offset: this._offset,
                    // Cap the panel to the viewport and let it scroll — without the
                    // cap, a long menu opening upward from the foot of a short window
                    // would pin to the top edge and clip its first (often most
                    // important) item. See floating.js size middleware.
                    fitViewport: true,
                    // Follow the trigger while open; teardown handle stored for close().
                    autoReposition: true,
                    // A framework update patches the teleported panel against its template, whose
                    // `style` carries none of what this call writes: the placement is gone while the
                    // panel stays open, with its box unchanged, so `autoReposition`, which watches
                    // boxes, sees nothing. This watches the attribute that is actually removed.
                    repairErasure: true,
                });

                // The placement can wait frames for the panel to get a box, and the dropdown
                // can close meanwhile: its observer would then follow a hidden panel, and the
                // focus below would reach for an item nobody sees.
                if (! this.isOpen) {
                    stop();
                    return;
                }

                // One observer at a time: a showing that began after this one may have
                // stored its own first.
                this._stopAutoUpdate?.();
                this._stopAutoUpdate = stop;

                // Focus the first menu item for keyboard users, unless the reader already moved
                // into the panel while it was being positioned (see focusIsWithin()).
                if (! focusIsWithin(panel)) {
                    this._focusFirstItem();
                }
            }
        },

        /**
         * Close dropdown and return focus to trigger.
         *
         * The leading `if (!this.open) return;` guard is required, not optional.
         * Every <x-wirekit::dropdown> wrapper carries an `x-on:click.outside="close()"`
         * listener that fires for every dropdown on every click anywhere on the page.
         * Without the guard, three dropdowns + one click on an unrelated input means
         * three close() invocations, three trigger.focus() calls, and the last one
         * wins — silently stealing focus from whatever element the user actually
         * clicked. Inputs lose focus mid-typing, dropdowns flicker open-then-shut,
         * any focusable element next to a dropdown is collateral damage.
         *
         * Matches the same guard pattern used in popover.js, command-palette.js,
         * and overlay.js (modal / drawer / alert-dialog).
         */
        close() {
            if (!this.isOpen) return;

            // Forget what was typed. A buffer that survives a close would make the next
            // opening search for a word the reader typed into a menu that is gone, and a
            // pending timeout would fire into a closed menu.
            this._resetTypeAhead();

            // Was the user's focus inside the menu when it closed? The answer decides
            // whether focus is ours to move, and it has to be read before anything hides.
            //
            // Escape, Tab and activating an item all close with focus inside — there the
            // menu owes focus back to its trigger (WCAG 2.4.3), or a keyboard user
            // restarts from the top of the page. A click on some other control also
            // closes the menu, and there focus belongs where the user just put it;
            // pulling it to the trigger would take it out of the input they clicked.
            // The docblock above describes that theft from the other direction. The focus
            // call below runs before the hide, so without this check it would happen on
            // every such click.
            const focusWasInside = this.$refs.panel?.contains(document.activeElement) ?? false;

            // Return focus to the trigger button. Use preventScroll so the page
            // does not jump to the trigger when the dropdown closes — the trigger
            // is already in view (the user just clicked it) and browser scroll
            // alignment would otherwise cause a visible jump on long pages.
            // `$refs.trigger` first, then the DOM marker — and the fallback is the one that
            // actually fires. The trigger element declares its own `x-data`, which makes it a
            // scope root, and an `x-ref` registers into the closest scope; so that ref
            // belongs to the trigger rather than to this component.
            //
            // `$root`, not `$el`. `close()` is reached from handlers on more than one element:
            // `click.outside` sits on the wrapper, where the two are the same — but `Tab`
            // arrives through `handleKeydown`, which is bound on the panel, and there Alpine
            // binds `$el` to the panel. The panel does not contain the trigger, so the lookup
            // would return null and Tab would silently stop returning focus. `$root` is the
            // x-data element whichever child dispatched the event.
            const triggerRoot = this._triggerElement();
            const target = triggerRoot?.querySelector('button, [role="button"], a')
                ?? triggerRoot;

            // Before the hide, not after. `this.open = false` makes `x-show` write
            // `display: none`, and hiding the subtree that holds focus makes the browser
            // drop focus on `<body>`, in both engines — after a focus() call made later,
            // which would then accomplish nothing. Moving focus first means there is never a
            // moment where the focused element is inside a hidden subtree.
            if (focusWasInside) {
                target?.focus({ preventScroll: true });
            }

            this.isOpen = false;
            this._stopAutoUpdate?.();
            this._stopAutoUpdate = null;

            // The trigger of a shared panel follows it shut, with its `aria-expanded`.
            if (openerScope) {
                openerScope.isOpen = false;
            }
        },

        /**
         * Navigate menu items with arrow keys.
         * Implements WAI-ARIA menu keyboard pattern.
         */
        handleKeydown(e) {
            // A key an element inside the menu already answered is spent: the Escape that
            // dismissed the tooltip over a cut label leaves the menu open, as it leaves a dialog
            // open (utils/focus-trap.js, escapeUnlessHandled()), and the focus stays put.
            if (e.defaultPrevented) return;

            // ArrowDown on the trigger of a closed menu opens it with its first row focused, as
            // Enter and Space do through the button's click. Every other key on a closed menu is
            // the page's.
            if (! this.isOpen) {
                if (e.key === 'ArrowDown' && this._fromTrigger(e)) {
                    e.preventDefault();
                    this.show();
                }

                return;
            }

            const items = this._getItems();
            if (!items.length) return;

            const current = document.activeElement;
            const currentIndex = items.indexOf(current);

            // All navigation focus calls use preventScroll for the same reason
            // as _focusFirstItem(): the panel is `position: fixed` at viewport
            // coordinates, so letting the browser scroll the page on focus
            // change causes a jarring jump when the trigger sits mid-page.
            switch (e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    // Move to next item, wrap to first
                    items[(currentIndex + 1) % items.length]?.focus({ preventScroll: true });
                    break;

                case 'ArrowUp':
                    e.preventDefault();
                    // Move to previous item, wrap to last
                    items[(currentIndex - 1 + items.length) % items.length]?.focus({ preventScroll: true });
                    break;

                case 'Home':
                    e.preventDefault();
                    items[0]?.focus({ preventScroll: true });
                    break;

                case 'End':
                    e.preventDefault();
                    items[items.length - 1]?.focus({ preventScroll: true });
                    break;

                case 'Escape':
                    e.preventDefault();
                    this.close();
                    break;

                case 'Tab':
                    // Let tab leave the dropdown naturally, but close it
                    this.close();
                    break;

                case ' ':
                    // Space activates the focused row, and it has to be its own case rather
                    // than something the branch below leaves alone. A space is a printable
                    // character one byte long, so it would fall into the type-ahead guard
                    // beneath, which calls preventDefault() and so suppresses the native keyup
                    // click a <button> row activates on: the menu would answer Space with
                    // nothing at all — no activation, no close, no movement — while the menu
                    // pattern and this component's own keyboard table both promise both keys.
                    //
                    // Activating explicitly rather than by removing the preventDefault, because
                    // the rows are not all buttons: `dropdown.item` renders an <a> whenever it
                    // is given an href, and a space on a focused link does not activate it — it
                    // scrolls the page, behind an open menu. One synthetic click covers both
                    // tags, and it is the same event a mouse click sends, so the wrapper's
                    // delegated close() runs exactly as it does for Enter.
                    //
                    // Nothing focused inside the menu means nothing to activate: break without
                    // preventDefault so the key keeps whatever meaning it had. That is the case
                    // when focus is still on the trigger — this handler sits on the wrapper the
                    // trigger lives in, and swallowing Space there would stop the trigger's own
                    // native toggle from closing the menu again.
                    if (currentIndex < 0) {
                        break;
                    }

                    e.preventDefault();
                    items[currentIndex].click();
                    break;

                default:
                    // TYPE-AHEAD: a keyboard reader jumps to a row by typing the start of its
                    // label, as in the other composite widgets here.
                    //
                    // Single printable characters only. A modifier means the reader is
                    // reaching for a browser or OS shortcut, and swallowing those is how a
                    // widget stops being a good citizen of the page.
                    //
                    // A space never arrives here — the case above claims it for activation, so
                    // the buffer holds no spaces and a two-word label is reached by its first
                    // word. That is the trade the menu pattern names: in a menu the key belongs
                    // to activation, and a search that swallowed it would leave the row the
                    // reader had just found unreachable.
                    if (e.key.length !== 1 || e.ctrlKey || e.metaKey || e.altKey) {
                        break;
                    }

                    e.preventDefault();
                    this._typeAhead(e.key, items, currentIndex);
                    break;
            }
        },

        /**
         * Move focus to the next item matching what has been typed.
         *
         * The arithmetic lives in `typeAheadIndex` — pure, shared, and unit-tested — so this
         * is only the buffer and its timer.
         *
         * Half a second to forget. The menu pattern does not name a figure, so this is a
         * chosen number rather than a specification's: long enough to finish a short word,
         * short enough that a pause reads as the start of a fresh search rather than as a
         * continuation of the last one.
         *
         * Disabled rows need no handling here — `_getItems()` already excludes
         * `aria-disabled`, so they are not in the list this searches.
         */
        _typeAhead(char, items, currentIndex) {
            this._typeAheadBuffer += char;

            if (this._typeAheadTimer) {
                clearTimeout(this._typeAheadTimer);
            }

            this._typeAheadTimer = setTimeout(() => {
                this._typeAheadBuffer = '';
                this._typeAheadTimer = null;
            }, 500);

            const labels = items.map((el) => el.textContent || '');
            const index = typeAheadIndex(labels, this._typeAheadBuffer, currentIndex);

            if (index >= 0) {
                items[index]?.focus({ preventScroll: true });
            }
        },

        /** Forget what was typed. Called wherever the menu stops being open. */
        _resetTypeAhead() {
            if (this._typeAheadTimer) {
                clearTimeout(this._typeAheadTimer);
                this._typeAheadTimer = null;
            }

            this._typeAheadBuffer = '';
        },

        /**
         * Focus the first enabled menu item.
         *
         * Uses `preventScroll: true` because the panel uses `position: fixed`
         * and there is a brief window between `x-show` making the panel visible
         * and Floating UI applying its computed left/top coordinates where the
         * panel is rendered at the viewport origin (0, 0). Without preventScroll
         * the browser scrolls the page to bring the focused item into view at
         * that origin — manifesting as an unexpected jump when the trigger sits
         * mid-page. The panel is already visible once Floating UI finishes, so
         * we don't need (or want) the browser to scroll anything.
         */
        _focusFirstItem() {
            const items = this._getItems();
            items[0]?.focus({ preventScroll: true });
        },

        /**
         * Get all focusable menu items (not disabled) at this level.
         *
         * Items nested inside a submenu's child panel (`[data-wk-submenu-panel]`)
         * are excluded so parent-level roving focus (ArrowUp/Down/Home/End) stays
         * flat — the submenu owns its own level via wirekitSubmenu. The submenu
         * parent item is itself a `[role="menuitem"]` that is not inside a submenu
         * panel, so it is correctly included at this level.
         *
         * @returns {HTMLElement[]}
         */
        _getItems() {
            const panel = this.$refs.panel;
            if (!panel) return [];

            // All three menu roles, and the two extra ones are not decoration: an
            // attribute-VALUE selector is an exact match, so `[role="menuitem"]` does not
            // match `menuitemradio` or `menuitemcheckbox` — the roles this component's own
            // `dropdown.radio-item` and `dropdown.checkbox-item` render. Without them a menu
            // built from those rows would give an empty list, so `_focusFirstItem()` would
            // focus nothing and the arrow keys would have nothing to walk.
            return Array.from(
                panel.querySelectorAll(
                    '[role="menuitem"]:not([aria-disabled="true"]),'
                    +'[role="menuitemradio"]:not([aria-disabled="true"]),'
                    +'[role="menuitemcheckbox"]:not([aria-disabled="true"])'
                )
            )
                .filter((el) => !el.closest('[data-wk-submenu-panel]'))
                // Only the entries drawn: one hidden with `x-show` cannot take focus, and an
                // arrow key landing on it would leave focus where it was.
                .filter(isRendered);
        },
    });
}
