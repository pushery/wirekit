/**
 * WireKit Filter Builder Alpine component.
 *
 * An active-filter chip bar plus an add/edit popover with typed operator and
 * value editors. Each active filter is a removable chip (field + operator +
 * value); the "Add filter" popover picks a field, then an operator valid for
 * that field's type, then a typed value editor (text / number / select / date /
 * bool). On every change the normalized filter array [{field, op, value}] is
 * emitted via a bubbling `filter-change` event and written (as JSON) to a hidden
 * input so the host can bridge it to Livewire / a form.
 *
 * An operator that a date or a number field declares with `range: true` takes a start and an
 * end, both included: the popover's draft holds them as `value` and `end`, and the filter
 * carries them as a list of two.
 *
 * Lifecycle resources held on `this`:
 *   - _onScroll / _onResize (window listeners) — close the fixed-position
 *     popover when the page scrolls or the viewport resizes under it (it is
 *     anchored once on open, so it would strand otherwise). Removed in destroy().
 *   - _modelEvents — `change` and `blur` on the JSON bridge for `wire:model.change` and
 *     `wire:model.blur`, which listen on that input alone (utils/model-events.js): `change`
 *     with every filter applied or removed, and `blur` when the reader leaves the builder and
 *     its panel. Disposed in destroy().
 *   - _stopServerValue — the observer on `data-wk-server-value` (utils/server-value.js) that
 *     brings a set the server changed to the chips. Disconnected in destroy().
 * Everything else is plain reactive state (`open`) plus Alpine's own
 * `@click.outside` / `@keydown.escape` directives, whose teardown Alpine manages.
 *
 * Why both subtractive gestures place focus and say something. Removing a chip and
 * clearing the set are the two primary keyboard gestures here, and without this both
 * would end with focus on `<body>` and nothing announced — so the next Tab would restart
 * at the top of the page, and the filter set, which is exactly the state a reader cannot
 * see, would change in silence.
 *
 * The two lose focus by different mechanisms, which is why neither fix covers the other.
 * The chip loop is INDEX-keyed (`:key="i"`), so Alpine drops the element holding the
 * highest key and rewrites the survivors in place: removing the last chip destroys the
 * button that was activated, while removing a middle one leaves it attached and silently
 * pointing at a different filter. `clearAll()` is unconditional — the Clear-all button is
 * `x-show`n on a non-empty set, `x-show` writes `display:none`, and the browser blurs a
 * focused element that becomes display:none.
 *
 * The sentences are templates handed in from the Blade rather than built here. A sentence
 * assembled from fragments in JavaScript cannot be translated, and word order is not the
 * same in every language — the shape `tags-input` and `wizard` both use.
 *
 * @param {Object} config
 * @param {Array}  config.fields - field definitions [{key,label,type,operators?,options?}]
 * @param {Array}  [config.value] - initial active filters [{field,op,value}]. The Blade template
 *   leaves it out and writes the filters on `data-wk-server-value`, which init() reads and follows.
 * @param {Object} [config.announcements] - Translated templates: `removed` (takes `:name`)
 *   and `cleared`.
 */
import { focusIsWithin, position } from '../utils/floating.js';
import { anchorMoved, anchorSnapshot } from '../utils/scroll-anchor.js';
import { withOpenAlias } from '../utils/open-alias.js';
import { outOfReachBeside } from '../utils/teleport.js';
import { watchModelEvents } from '../utils/model-events.js';
import { onFormReset } from '../utils/form-reset.js';
import { sameValue } from '../utils/same-value.js';
import { jsonValue, observeServerValue, WK_SERVER_VALUE_ATTRIBUTE } from '../utils/server-value.js';
import { pressedTrigger } from '../utils/trigger-press.js';
import { switchWord } from '../utils/switch-word.js';
import { keepLazyEntriesThroughRenders } from '../utils/lazy-entries.js';
import { buildLazyPanel, lazyPanelTemplate } from '../utils/lazy-panel.js';

import { watchCurrent } from '../utils/watch-current.js';
/**
 * What counts as focusable inside the popover. Same selector hover-card and
 * navigation-menu use for their teleported panels — same question, so the same
 * answer rather than a fourth list that drifts from the other three.
 */
const PANEL_FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Is this element actually rendered, or only present?
 *
 * `x-show` writes `display: none`, which leaves the element in the DOM and in
 * every `querySelectorAll` result — but `focus()` on it does nothing and the
 * browser drops focus on `<body>` instead. "Clear all" is exactly that element
 * here: it is hidden until a filter exists, and it is the first thing after the
 * trigger, so the empty-state Tab would have landed nowhere.
 */
function isRendered(el) {
    return typeof el.getClientRects !== 'function' || el.getClientRects().length > 0;
}

/**
 * Whether two filters say the same thing: the same field, the same operator and the same value,
 * where a value bound to a number and its text count as one (`sameValue`), entry by entry for a
 * value that is a list.
 */
function sameFilter(a, b) {
    if (! a || ! b || ! sameValue(a.field, b.field) || ! sameValue(a.op, b.op)) {
        return false;
    }

    const x = a.value ?? null;
    const y = b.value ?? null;

    if (Array.isArray(x) || Array.isArray(y)) {
        return Array.isArray(x) && Array.isArray(y) && x.length === y.length && x.every((v, i) => sameValue(v, y[i]));
    }

    return sameValue(x, y);
}

/** Whether two sets hold the same filters in the same order. */
function sameFilters(a, b) {
    return a.length === b.length && a.every((filter, i) => sameFilter(filter, b[i]));
}

export default function wirekitFilterBuilder(config = {}) {
    const announcements = config.announcements && typeof config.announcements === 'object'
        ? config.announcements
        : {};

    // The component's root element, resolved once while something is still attached
    // to resolve it from.
    //
    // `$root` is resolved when it is read, by walking up from `$el` to the nearest
    // `[x-data]`. `remove()` runs from a chip's own remove button, so `$el` is that
    // button — and the focus move waits for `$nextTick`, by which time removing the
    // last chip has taken the button with it. The walk from a detached node reaches
    // nothing. `toast.js` and `tags-input.js` resolve it the same way.
    //
    // A closure variable rather than a property: a DOM node stored on the reactive
    // object comes back out as a Proxy, and `.focus()` through that proxy is not the
    // same call.
    let rootEl = null;

    /**
     * @param {{$root?: Element}} ctx
     * @returns {Element|null}
     */
    const rootOf = (ctx) => {
        if (! rootEl && ctx) {
            rootEl = ctx.$root ?? null;
        }

        return rootEl;
    };

    // Operator and boolean words, translated on the server and handed down. Merged over
    // English defaults so a directly-constructed factory keeps working.
    const WORDS = Object.assign(
        {
            contains: 'contains',
            is: 'is',
            isNot: 'is not',
            startsWith: 'starts with',
            endsWith: 'ends with',
            on: 'on',
            before: 'before',
            after: 'after',
            yes: 'Yes',
            no: 'No',
        },
        config.words || {}
    );

    return withOpenAlias({
        /**
         * The filter tree, serialized for the hidden input a form
         * (or wire:model) submits. `JSON` is unreachable from a directive under
         * Alpine's CSP build — the evaluator resolves names against the Alpine
         * scope alone — so the encoding happens here.
         */
        filtersJson() {
            return JSON.stringify(this.filters);
        },

        // Field definitions (key/label/type/operators?/options?).
        fields: Array.isArray(config.fields) ? config.fields : [],
        // Active filters. Clone each entry so editing the draft never mutates
        // the seeded array in place before the user applies.
        filters: Array.isArray(config.value) ? config.value.map((f) => ({ ...f })) : [],
        // The set a form reset returns to: the one the builder started with, copied again on
        // every reset, so a filter added after one does not move where the next one returns.
        _resetFilters: Array.isArray(config.value) ? config.value.map((f) => ({ ...f })) : [],
        // The listener that does so (utils/form-reset.js), released in destroy().
        _stopFormReset: null,
        // The observer that follows the filters the server renders; see init(). Disconnected in
        // destroy().
        _stopServerValue: null,

        /**
         * What a screen reader is told after the set changes. Empty until one happens.
         *
         * `filterAnnouncement`, not `announcement`: the shorter name belongs to the
         * optimistic layer, and a component that later nests one would shadow this for
         * everything under the layer's element — a property whose value depends on where
         * in the template it is read from.
         */
        filterAnnouncement: '',

        // Popover state.
        isOpen: false,
        editIndex: null, // null = adding a new filter; number = editing existing
        // `end` is the second value of an operator that takes a range; `value` is then its start.
        draft: { field: '', op: '', value: '', end: '' },

        /**
         * Default operator catalog, keyed by field type. A field definition may
         * override with its own `operators` array.
         *
         * The words come from `config.words`, which the Blade template fills from the
         * translation catalog — the same server-translates-then-hands-down shape
         * status-matrix uses for its state labels. They cannot be resolved here: this
         * file has no translator, and these strings are not decoration. Every one of
         * them lands in `chipText()`, which is the accessible name of a filter chip,
         * so an untranslated word here is what a screen reader reads out.
         *
         * The English fallbacks stay so the factory is still usable when constructed
         * directly — the ESM tests do exactly that.
         */
        _operators: {
            text: [
                { op: 'contains', label: WORDS.contains },
                { op: 'equals', label: WORDS.is },
                { op: 'starts', label: WORDS.startsWith },
                { op: 'ends', label: WORDS.endsWith },
            ],
            number: [
                // Deliberately not translated: mathematical relation symbols are the
                // same in every locale, and a "translation" of `≥` would be a mistake.
                { op: 'eq', label: '=' },
                { op: 'gt', label: '>' },
                { op: 'lt', label: '<' },
                { op: 'gte', label: '≥' },
                { op: 'lte', label: '≤' },
            ],
            select: [
                { op: 'is', label: WORDS.is },
                { op: 'isnot', label: WORDS.isNot },
            ],
            date: [
                { op: 'on', label: WORDS.on },
                { op: 'before', label: WORDS.before },
                { op: 'after', label: WORDS.after },
            ],
            bool: [{ op: 'is', label: WORDS.is }],
        },

        // ── Lookups ──────────────────────────────────────────────────────
        fieldDef(key) {
            return this.fields.find((f) => f.key === key) || null;
        },
        fieldLabel(key) {
            const def = this.fieldDef(key);
            return def ? def.label : key;
        },
        operatorsFor(key) {
            const def = this.fieldDef(key);
            if (!def) return [];
            if (Array.isArray(def.operators) && def.operators.length) return def.operators;
            return this._operators[def.type] || this._operators.text;
        },
        opLabel(key, op) {
            const found = this.operatorsFor(key).find((o) => o.op === op);
            return found ? found.label : op;
        },
        // Whether an operator compares against a value. One a field brings with `valueless: true`
        // is a predicate of its own, such as "has a value" or "is empty": it takes no value, its
        // filter carries `value: null`, and its chip names the field and the operator alone.
        takesValue(key, op) {
            const found = this.operatorsFor(key).find((o) => o.op === op);
            return ! (found && found.valueless === true);
        },
        draftTakesValue() {
            return this.takesValue(this.draft.field, this.draft.op);
        },
        // Whether an operator takes a range: one that a field of type `date` or `number` brings
        // with `range: true`. On a field of any other type the key changes nothing, and neither
        // does it on a `valueless` operator.
        takesRange(key, op) {
            const type = this.fieldDef(key)?.type;

            if (type !== 'date' && type !== 'number') return false;

            const found = this.operatorsFor(key).find((o) => o.op === op);

            return Boolean(found) && found.range === true && found.valueless !== true;
        },
        draftTakesRange() {
            return this.takesRange(this.draft.field, this.draft.op);
        },

        // Human-readable value for a chip — maps option values to labels, and
        // renders booleans / arrays sensibly.
        displayValue(filter) {
            const def = this.fieldDef(filter.field);
            const v = filter.value;
            // A value from the server may name its switch as a word: 'false' and '0' are off.
            if (def && def.type === 'bool') return switchWord(v) === true ? WORDS.yes : WORDS.no;
            // An option names its value by its label, a single value and each entry of a list alike.
            const named = (value) => {
                const options = def && Array.isArray(def.options) ? def.options : [];
                const found = options.find((o) => String(o.value) === String(value));

                return found ? String(found.label) : String(value ?? '');
            };
            // The two ends of a range stand with a dash between them, any other list with a comma
            // and a space; an empty entry stays empty.
            if (Array.isArray(v)) {
                return v
                    .map((entry) => (entry === null || entry === undefined ? '' : named(entry)))
                    .join(this.takesRange(filter.field, filter.op) ? ' – ' : ', ');
            }

            return named(v);
        },
        chipText(filter) {
            const said = `${this.fieldLabel(filter.field)} ${this.opLabel(filter.field, filter.op)}`;

            return this.takesValue(filter.field, filter.op) ? `${said} ${this.displayValue(filter)}` : said;
        },

        // ── Lifecycle ────────────────────────────────────────────────────
        _onScroll: null,
        // Disconnects the observer that puts the placement back after a framework update erases
        // it. See the note beside `repairErasure` in _placePanel().
        _stopRepair: null,
        // Counts the placements, so that one that a later one overtook keeps no observer.
        _placements: 0,
        // The task that reads, after a Tab the browser handled, whether the focus left the panel.
        _tabLeftTimer: null,
        // Where the trigger stood when the popover opened — see utils/scroll-anchor.js.
        _anchorAt: null,
        _onResize: null,
        _modelEvents: null,
        init() {
            // A render of the Livewire component around a lazy filter builder must neither remove the
            // panel it built nor keep a panel the server no longer draws. An opening by markup writing
            // `isOpen` still finds its panel: it is built a tick after the write.
            if (this._lazyTemplate()) {
                keepLazyEntriesThroughRenders();
                watchCurrent(this, 'isOpen', (open) => {
                    if (open) this.preparePanel();
                });
            }

            // The filters reach this component on an attribute of the root rather than in
            // `x-data`, so that attribute renders the same on every update. A morph that changed
            // it would have Alpine reset the component to the new expression and initialize it
            // again: with `wire:model.live` the answer to a filter the reader applied would close
            // the panel they had opened since, and drop its draft. A value passed in `config`, as
            // by a factory built outside Blade, comes first. `$root` is checked rather than
            // assumed: a test builds this factory with a stub that has no `getAttribute`.
            if (config.value === undefined && typeof this.$root?.getAttribute === 'function') {
                const seeded = jsonValue(this.$root.getAttribute(WK_SERVER_VALUE_ATTRIBUTE));

                if (Array.isArray(seeded)) {
                    this.filters = seeded.map((f) => ({ ...f }));
                    this._resetFilters = seeded.map((f) => ({ ...f }));
                }
            }

            // A set the server changed reaches the chips, and a form reset returns to it, as a
            // native field returns to the value the server rendered. One that holds the filters on
            // screen, such as the reader's own change coming back, needs nothing done, so an open
            // panel and its draft stay as they are.
            this._stopServerValue = observeServerValue(this.$root, (raw) => {
                const value = jsonValue(raw);

                if (! Array.isArray(value)) {
                    return;
                }

                const next = value.map((f) => ({ ...f }));

                this._resetFilters = value.map((f) => ({ ...f }));

                if (sameFilters(next, this.filters)) {
                    return;
                }

                // An open edit stays on its filter wherever the new set holds it, and ends with the
                // filter: applying it would otherwise replace whichever filter now sits at its index.
                if (this.isOpen && this.editIndex !== null) {
                    const at = next.findIndex((f) => sameFilter(f, this.filters[this.editIndex]));

                    if (at === -1) {
                        this.editIndex = null;
                        this.close(focusIsWithin(this.$refs.panel));
                    } else {
                        this.editIndex = at;
                    }
                }

                this.filters = next;
            });

            // Close on page scroll / viewport resize. The popover is teleported +
            // position:fixed, anchored once on open — a page scroll under it
            // strands the panel visually detached from the trigger (same class as
            // the notification-center flyout). Scrolling inside the
            // panel keeps working — only outside scrolls dismiss. Capture catches
            // every scroller; passive per perf-hygiene.
            if (typeof window !== 'undefined') {
                this._onScroll = (e) => {
                    if (!this.isOpen) return;
                    const panel = this.$refs.panel;
                    if (panel && e.target instanceof Node && panel.contains(e.target)) return;
                    // Only a scroll that moved the trigger has stranded anything — utils/scroll-anchor.js.
                    if (!anchorMoved(this._anchorAt, this.$refs.trigger)) return;
                    this.close();
                };
                window.addEventListener('scroll', this._onScroll, { passive: true, capture: true });
                // A resize by the same rule. A browser delivers it late as well, and a phone fires one
                // when its keyboard comes up for the value field: a resize that left the trigger where
                // it stood stranded nothing, and closing then shut the panel the reader was typing in,
                // or the one that had just opened.
                this._onResize = () => {
                    if (this.isOpen && anchorMoved(this._anchorAt, this.$refs.trigger)) this.close();
                };
                window.addEventListener('resize', this._onResize, { passive: true });
            }

            this._modelEvents = watchModelEvents(this.$root, () => this.$refs?.model);
            // A reset puts every native field of the form back, but the hidden field's value is its
            // attribute, which a reset leaves alone: without this the builder alone would keep
            // the filters the reader set while the rest of the form went back.
            this._stopFormReset = onFormReset(this.$root, () => this.$refs?.model, () => this._restore());
        },
        destroy() {
            this._stopServerValue?.();
            this._stopServerValue = null;
            this._modelEvents?.dispose();
            this._modelEvents = null;
            this._stopFormReset?.();
            this._stopFormReset = null;
            this._stopRepair?.();
            this._stopRepair = null;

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

        // ── Popover control ──────────────────────────────────────────────
        /**
         * The template a lazy filter builder holds its panel in, among the children of the add
         * button's wrapper, which names itself; null for a builder that builds its panel with the page.
         */
        _lazyTemplate() {
            const host = this.$refs?.trigger?.parentElement;

            return host && typeof host.hasAttribute === 'function' && host.hasAttribute('data-wk-lazy-panel-host')
                ? lazyPanelTemplate(host)
                : null;
        },

        /**
         * Build the panel of a lazy filter builder as it first opens, to add a filter or to edit one.
         * A builder that is not lazy, or is built, is left alone.
         */
        preparePanel() {
            buildLazyPanel(this._lazyTemplate());
        },

        openAdd() {
            this.editIndex = null;
            const first = this.fields[0];
            this.draft = { field: first ? first.key : '', op: '', value: '', end: '' };
            this._syncDraftDefaults();
            this._anchorAt = anchorSnapshot(this.$refs.trigger);
            this.preparePanel();
            this.isOpen = true;
            this._focusFirstControl();
        },
        openEdit(i) {
            this.editIndex = i;
            this.draft = { ...this.filters[i], end: '' };
            // A list is copied, so the popover never writes into the filter before Apply, and the
            // two ends of a range go into a field each.
            if (this.draftTakesRange()) {
                this._splitEnds();
            } else if (Array.isArray(this.draft.value)) {
                this.draft.value = [...this.draft.value];
            }
            // The menu of a bool field has an option for `true` and one for `false`, and none for
            // a word such as '1' that a filter from the server may carry.
            if (this.fieldDef(this.draft.field)?.type === 'bool') {
                this.draft.value = switchWord(this.draft.value) === true;
            }
            this._anchorAt = anchorSnapshot(this.$refs.trigger);
            this.preparePanel();
            this.isOpen = true;
            this._focusFirstControl();
        },
        /**
         * The panel's press outside. The panel is teleported out of the root, so `click.outside`
         * counts the trigger as outside, and the click that opens the panel could close it in
         * the same click; the trigger's own click toggles it (utils/trigger-press.js).
         */
        closeOutside(event) {
            if (! pressedTrigger(event, this)) {
                this.close();
            }
        },

        // restoreFocus=true returns focus to the trigger (escape / cancel /
        // apply); click-outside passes false so we don't yank focus back when
        // the user deliberately clicked elsewhere.
        close(restoreFocus = false) {
            this.isOpen = false;
            this._stopRepair?.();
            this._stopRepair = null;

            if (restoreFocus) this.$refs.trigger?.focus();
        },

        /**
         * Escape heard on the popover or on the trigger, on its way to the window listener.
         *
         * An open popover closes with focus back on the trigger, and the press is marked as
         * handled, so that a modal or a drawer around the builder stays open: the focus trap of
         * that overlay reads Escape on the document, before the window hears it. With the popover
         * closed the press is left to them.
         *
         * @param {KeyboardEvent} event
         */
        escapePanel(event) {
            if (! this.isOpen) return;
            event?.preventDefault();
            this.close(true);
        },

        /**
         * Focusable controls inside the popover, in DOM order.
         *
         * Resolved through the ref rather than a descendant query on the root:
         * the panel is teleported, so it is not a descendant of anything this
         * component renders inline. Re-read on every keypress because the set is
         * not fixed — the value editor swaps with the field's type, and Apply is
         * disabled until the draft is complete, so "the last control" is Cancel
         * on a half-filled draft and Apply on a finished one.
         */
        _panelFocusables() {
            const panel = this.$refs.panel;

            return panel ? [...panel.querySelectorAll(PANEL_FOCUSABLE)].filter(isRendered) : [];
        },

        /**
         * Move to the control that follows the trigger on the page.
         *
         * Where a forward Tab out of the popover belongs: the panel is drawn
         * beside the trigger, so leaving it should continue from the trigger and
         * not from the end of the document, where the panel's markup happens to
         * live. Anything inside the trigger is skipped (a descendant also
         * "follows" it by document position), and so is this component's own
         * panel. On the page the whole overlay root is skipped, since it holds
         * every other teleported panel. Inside a modal or drawer the trigger sits
         * in that dialog's teleported clone, and only the clone is in reach (see
         * `outOfReachBeside()`).
         */
        _focusAfterTrigger() {
            const trigger = this.$refs.trigger;

            if (! trigger) return;

            const outOfReach = outOfReachBeside(trigger);
            const panel = this.$refs.panel;

            const next = [...document.querySelectorAll(PANEL_FOCUSABLE)].find((el) => {
                if (trigger.contains(el)) return false;
                if (panel?.contains(el)) return false;
                if (outOfReach(el)) return false;
                if (! isRendered(el)) return false;

                return Boolean(trigger.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING);
            });

            next?.focus({ preventScroll: true });
        },

        /**
         * Tab pressed inside the popover — handle both of its edges.
         *
         * Neither Edge is what the browser would do, because the panel is
         * teleported to the end of `<body>` while it is drawn beside the trigger,
         * and sequential focus order follows the DOM rather than the screen.
         * Opening the popover moves focus into it (`_focusFirstControl`), so
         * on its own a Tab off Apply would leave the document for the browser
         * chrome, and a Shift+Tab off the field select would land on whatever
         * precedes the overlay root — somewhere else entirely on screen, with the
         * dialog still open and painted over the page.
         *
         * Leaving closes it, which is what this popover's other two dismissals
         * already mean: Escape and a click outside both drop the draft and return
         * the reader to the page. A non-modal dialog is left, not escaped from.
         */
        tabWithinPanel(event) {
            const focusables = this._panelFocusables();

            if (! focusables.length) return;

            if (event.shiftKey && document.activeElement === focusables[0]) {
                event.preventDefault();
                // Identical to Cancel: close and hand focus back to the trigger.
                this.close(true);

                return;
            }

            if (! event.shiftKey && document.activeElement === focusables[focusables.length - 1]) {
                event.preventDefault();
                // Focus moves before the panel hides. `x-show` writes
                // `display: none`, and hiding the subtree that holds focus makes
                // the browser drop it on `<body>` — after our own focus() call,
                // which would then have accomplished nothing.
                this._focusAfterTrigger();
                this.close();

                return;
            }

            this._closeOnceTabHasLeft(event.shiftKey);
        },

        /**
         * A Tab that is no edge by the list above is the browser's to handle, and its tab order
         * is not always that list: WebKit passes buttons and links by unless the reader has
         * asked for them, so its last stop inside the popover can come before the last element
         * here. The key then carries the focus out, and no edge was seen.
         *
         * So the outcome is read in the task after the key: a focus that has left the panel
         * closes the popover as an edge does, back to the trigger or on to the control after it.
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

                this._focusAfterTrigger();
                this.close();
            }, 0);
        },

        // When the draft field changes, reset the operator to the first valid
        // one for the new field type and clear the stale value.
        onFieldChange() {
            this.draft.value = '';
            this.draft.end = '';
            this.draft.op = '';
            this._syncDraftDefaults();
            this._placeAgain();
        },
        // The operator menu's change. An operator with one value keeps the start of a range as
        // it is. A range that takes over a list, such as one that a server set on an operator
        // with one value, takes its two ends from it.
        onOperatorChange() {
            if (this.draftTakesRange() && Array.isArray(this.draft.value)) {
                this._splitEnds();
            }

            this._placeAgain();
        },
        // The draft of a range holds its start in `value` and its end in `end`. A value with one
        // end, or with none, leaves the other field empty.
        _splitEnds() {
            const ends = Array.isArray(this.draft.value) ? this.draft.value : [this.draft.value];

            this.draft.value = ends[0] ?? '';
            this.draft.end = ends[1] ?? '';
        },
        _syncDraftDefaults() {
            const ops = this.operatorsFor(this.draft.field);
            if (!ops.some((o) => o.op === this.draft.op)) {
                this.draft.op = ops.length ? ops[0].op : '';
            }
            if (this.draftValueType() === 'bool' && this.draft.value === '') {
                this.draft.value = true;
            }
        },
        draftValueType() {
            const def = this.fieldDef(this.draft.field);
            return def ? def.type : 'text';
        },
        draftOptions() {
            const def = this.fieldDef(this.draft.field);
            return def && Array.isArray(def.options) ? def.options : [];
        },

        // Apply is disabled until the draft is complete (a value is required for
        // every type except bool, whose value is always set, and for an operator that
        // takes none; a range needs both its ends).
        canApply() {
            if (!this.draft.field || !this.draft.op) return false;
            if (! this.draftTakesValue()) return true;
            if (this.draftValueType() === 'bool') return true;
            if (this.draftTakesRange()) return this._isEnd(this.draft.value) && this._isEnd(this.draft.end);
            const v = this.draft.value;
            if (Array.isArray(v)) return v.length > 0;
            return v !== '' && v !== null && v !== undefined;
        },
        // Whether a value can be an end of a range: one that is given, and on a number field a
        // number. `x-model.number` writes null for an emptied field.
        _isEnd(value) {
            if (value === null || value === undefined || String(value).trim() === '') return false;

            return this.draftValueType() !== 'number' || Number.isFinite(Number(value));
        },

        // Normalize a draft value before it's committed. For bool fields the <select>
        // can deliver the option's DOM string ("true"/"false") instead of a real
        // boolean (Alpine reads el.value on a non-multiple select); coerce it so the
        // committed filter — and the emitted JSON — always carries a real boolean. The
        // .boolean modifier on the select fixes the source; this is the defensive net
        // for any path that bypasses it (e.g. a stored value re-applied verbatim).
        _coerceValue(field, value) {
            const def = this.fieldDef(field);
            if (def && def.type === 'bool') {
                return switchWord(value) === true;
            }
            return value;
        },

        // The value the draft applies: a range as its two ends in order, anything else as it is.
        _draftValue() {
            if (! this.draftTakesRange()) {
                return this._coerceValue(this.draft.field, this.draft.value);
            }

            const asNumber = this.draftValueType() === 'number';
            // Numbers compare as numbers, and days as their `YYYY-MM-DD` text.
            const ends = [this.draft.value, this.draft.end].map((end) => (asNumber ? Number(end) : String(end)));

            return ends[1] < ends[0] ? [ends[1], ends[0]] : ends;
        },

        apply() {
            if (!this.canApply()) return;
            const entry = {
                field: this.draft.field,
                op: this.draft.op,
                value: this.draftTakesValue() ? this._draftValue() : null,
            };
            if (this.editIndex === null) {
                this.filters.push(entry);
            } else {
                this.filters.splice(this.editIndex, 1, entry);
            }
            this.close(true);
            this._emit();
        },
        /**
         * Drop one chip, then put focus somewhere and say what happened.
         *
         * The chip text is read before the splice — afterwards the entry is gone and
         * the sentence would name nothing.
         */
        remove(i) {
            const removed = this.filters[i];

            if (removed === undefined) return;

            const name = this.chipText(removed);

            this.filters.splice(i, 1);
            this._emit();
            this._announce(announcements.removed, { name });
            // Resolved here — synchronously, while the button that anchors the scope is
            // still in the document. The move itself waits for the tick.
            rootOf(this);
            this._focusAfterRemoval(i);
        },

        /**
         * Empty the set.
         *
         * Focus moves first, and the order is the whole fix: the Clear-all button is
         * `x-show`n on a non-empty set, so emptying it writes `display:none` onto the
         * element the reader just activated and the browser drops focus to `<body>`.
         * Moving to the trigger before that happens means there is nothing to blur.
         * No `$nextTick` for the same reason — a deferred move would arrive after the
         * button had already gone dark.
         */
        clearAll() {
            this.$refs?.trigger?.focus();
            this.filters = [];
            this._emit();
            this._announce(announcements.cleared, {});
        },

        /**
         * Put focus on the chip that took the removed one's place.
         *
         * Same index first — that is the filter that moved up into the gap, and it is
         * where the reader's eye already is. Nothing there means the last chip was the
         * one removed, so the new last chip takes it; an empty set leaves the Add-filter
         * trigger, which is the only control left and where a reader would go next.
         *
         * After a tick, because the chips are re-rendered from the array: querying
         * before the template has caught up finds the buttons as they were. Outside
         * Alpine there is no tick and no DOM — the guards make this a no-op there rather
         * than the throw a bare `this.$nextTick` would be.
         *
         * The root comes from the cache the caller filled, not from `$root` read here:
         * by then the button that anchored the scope may be detached.
         */
        _focusAfterRemoval(index) {
            const place = () => {
                const root = rootOf(this);

                if (! root || typeof root.querySelectorAll !== 'function') {
                    this.$refs?.trigger?.focus();

                    return;
                }

                const buttons = root.querySelectorAll('[data-wk-filter-remove]');
                const target = buttons[index] ?? buttons[buttons.length - 1] ?? this.$refs?.trigger;

                if (target && typeof target.focus === 'function') target.focus();
            };

            if (typeof this.$nextTick === 'function') {
                this.$nextTick(place);

                return;
            }

            place();
        },

        /**
         * Write one sentence into the live region.
         *
         * Cleared first, then set in a microtask: writing an identical string into a live
         * region changes nothing, so removing two chips that read the same would be
         * answered once. Same shape, same reason, as `tags-input`.
         */
        _announce(template, replacements) {
            if (typeof template !== 'string' || template === '') return;

            const text = Object.keys(replacements).reduce(
                (carry, key) => carry.split(`:${key}`).join(replacements[key]),
                template
            );

            this.filterAnnouncement = '';
            queueMicrotask(() => { this.filterAnnouncement = text; });
        },

        /**
         * Back to the filters the builder started with, after a form reset, the hidden field
         * with them. Nothing is announced and no event goes out: the reset is the reader's own
         * act on the whole form, and the builder only follows it. The last announcement goes, as
         * it described a change the reset undid, and an edit the panel had begun no longer
         * points at a filter.
         */
        _restore() {
            this.filters = this._resetFilters.map((f) => ({ ...f }));
            this.filterAnnouncement = '';
            this.editIndex = null;

            if (this.$refs?.model) {
                this.$refs.model.value = JSON.stringify(this.filters);
            }
        },

        // ── Emission ─────────────────────────────────────────────────────
        _emit() {
            // Primary contract: a bubbling event carrying the normalized array, dispatched
            // from the component's root. `$dispatch` would start it at the element whose
            // handler called in, and Apply sits in the panel teleported to the overlay root,
            // outside the builder: the event would climb to <body> past every element of the
            // builder, and a listener on its tag would never hear it. The root comes from the
            // same cache the focus helper uses.
            rootOf(this)?.dispatchEvent(new CustomEvent('filter-change', {
                detail: { filters: this.filters },
                bubbles: true,
                composed: true,
            }));
            // Form / Livewire bridge: JSON in a hidden input + native input event.
            if (this.$refs.model) {
                this.$refs.model.value = JSON.stringify(this.filters);
                this.$refs.model.dispatchEvent(new Event('input', { bubbles: true }));
            }

            // Every emission is a filter applied or removed, committed at once.
            this._modelEvents?.commit();
        },

        // Anchor the teleported (fixed) panel to the trigger with flip/shift so it opens in the
        // direction with room and never lands off-frame or behind sibling content. The shift runs
        // along the trigger, which keeps the panel inside the viewport on narrow screens; a shift
        // across it would be vertical below the trigger and lift the panel over it. Placed once
        // on open (and again by _placeAgain()); the click.outside / escape close it.
        async _placePanel() {
            if (! this.$refs.trigger || ! this.$refs.panel) return;

            this._stopRepair?.();
            this._stopRepair = null;

            const turn = ++this._placements;
            const placement = await position(this.$refs.trigger, this.$refs.panel, {
                // Capped to the room on its side of the trigger on a short viewport and
                // scrolled inside, so a phone held sideways or a page zoomed to 400% keeps
                // every entry reachable (WCAG 1.4.10).
                fitViewport: true,
                placement: 'bottom-start',
                offset: 6,

                // Everything this call writes is inline style, and a framework update
                // patches the panel against its own template, whose `style` attribute
                // carries none of it: after a refresh the same node has no `top` and the
                // same box. The unchanged box is why this is `repairErasure` and not
                // `autoReposition`: no resize means `autoUpdate` sees nothing, because it
                // observes boxes rather than the style attribute.
                //
                // The node survives the refresh because an unnamed widget keeps the same
                // root id across renders; with a fresh one the morph would replace the
                // whole component, leaving nothing to re-place.
                repairErasure: true,
            });

            if (placement && typeof placement.stop === 'function') {
                if (this.isOpen && turn === this._placements) {
                    this._stopRepair = placement.stop;
                } else {
                    placement.stop();
                }
            }
        },

        // The two fields of a range stand taller than one, so a panel placed above its trigger
        // would grow over it. A builder that offers a range places its panel again after the
        // field or the operator changed.
        _placeAgain() {
            if (this.isOpen && this.fields.some((f) => this.operatorsFor(f.key).some((o) => this.takesRange(f.key, o.op)))) {
                this.$nextTick(() => this._placePanel());
            }
        },

        // Move focus into the popover when it opens (a11y). $nextTick waits for
        // the x-show'd panel to be in the DOM before focusing.
        _focusFirstControl() {
            this.$nextTick(async () => {
                await this._placePanel();
                // Not when the panel closed while it was opening. Alpine holds this callback while the
                // panel's transition starts, and an Escape in that frame closes the panel, hands the
                // focus to the trigger and lets the callback run: a focus moved into the leaving panel
                // would drop to the page as it hides. Nor when the reader already moved into the
                // panel while it was being positioned.
                if (this.isOpen && ! focusIsWithin(this.$refs.panel)) {
                    this.$refs.fieldSelect?.focus();
                }
            });
        },
    });
}
