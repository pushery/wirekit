/**
 * WireKit Status Matrix Alpine component.
 *
 * A 2D grid of typed status cells (rows x columns). Four cell types:
 *   - tristate: inherit -> allow -> deny (cycles on click / Enter / Space)
 *   - toggle:   off <-> on
 *   - status:   read-only status badge
 *   - heat:     read-only value with a color-scaled background
 *
 * Editable cell types (tristate / toggle) manage their value here and emit the
 * normalized cell map [rowKey:colKey => value] on every change — via a bubbling
 * `cell-change` event and a JSON hidden input (so wire:model / a form bridge).
 * A `_baseline` snapshot powers the `isChanged` diff highlight (role-matrix).
 *
 * Keyboard grid navigation: arrow keys move focus between interactive cells
 * (roving focus via data-r / data-c coordinates), Home / End jump to the first
 * and last cell of the row and Ctrl+Home / Ctrl+End to the first and last of the
 * grid; Enter / Space activates. Navigation works in a read-only matrix too —
 * only activation is gated on `editable`.
 *
 * Lifecycle resources held on `this`, released in destroy():
 *   - _modelEvents — `change` and `blur` on the JSON bridge for `wire:model.change` and
 *     `wire:model.blur`, which listen on that input alone (utils/model-events.js): `change`
 *     with every cell changed, and `blur` when the reader leaves the matrix. It holds the
 *     document-scoped focus listeners this component otherwise has none of.
 *   - _stopFormReset — the listener that puts the starting cells back when the form is reset
 *     (utils/form-reset.js).
 *   - _stopServerValue — the observer on the cells the server renders on the root
 *     (utils/server-value.js).
 *   - _stopKeepingTabStop — the observer that puts the tab stop back on the cell that held it
 *     after a Livewire update (utils/roving-focus.js).
 *
 * @param {Object} config
 * @param {Object} [config.cells] - initial value map { "rowKey:colKey": value }; without it, the
 *   root's `data-wk-server-value`
 * @param {string} config.cellType - tristate | toggle | status | heat
 * @param {boolean} config.editable - whether interactive cell types mutate
 * @param {Object} [config.stateLabels] - translated tristate state words, keyed
 *   allow / deny / inherit. They arrive from the server because a literal here
 *   passes through no `__()` and is therefore localizable by nobody.
 * @param {Object} [config.changePhrases] - sample count -> template, from
 *   PluralPhrases; the unsaved-changes counter's translated plural forms.
 * @param {string} [config.locale] - the application's locale, for Intl.PluralRules.
 */
import { inlineKey } from '../utils/inline-direction.js';
import { pluralizeGrouped } from '../utils/plural.js';
import { keepTabStop } from '../utils/roving-focus.js';
import { onFormReset } from '../utils/form-reset.js';
import { watchModelEvents } from '../utils/model-events.js';
import { hasModelBinding, jsonValue, observeServerValue, ownValues, WK_SERVER_VALUE_ATTRIBUTE } from '../utils/server-value.js';
import { phpTrim, switchWord } from '../utils/switch-word.js';

/**
 * The state a tristate cell names: one of its three words in any case, or 'inherit'. The word is
 * trimmed as the server trims it before it reports a value, so the two never disagree on a cell.
 */
function tristateWord(value) {
    const word = typeof value === 'string' ? phpTrim(value).toLowerCase() : '';

    return ['inherit', 'allow', 'deny'].includes(word) ? word : 'inherit';
}

/** Whether two cell maps hold the same value in every cell, a missing cell counting as none. */
function sameCells(a, b) {
    const keys = new Set([...Object.keys(a), ...Object.keys(b)]);

    return [...keys].every((k) => (a[k] ?? null) === (b[k] ?? null));
}

export default function wirekitStatusMatrix(config = {}) {
    // The cell maps this matrix hands to its model, so the answer to one is not taken for cells
    // the server set (utils/server-value.js).
    const own = ownValues(sameCells);

    return {
        _modelEvents: null,
        _stopFormReset: null,
        _stopServerValue: null,
        _stopKeepingTabStop: null,
        // The cell the arrows moved the tab stop to, null while the server's (0,0) holds it.
        _tabStop: null,

        init() {
            // The cells are not in `x-data`, so that the expression stays the same for every map: a
            // Livewire morph that changed it would start the matrix again, and the answer to a
            // `wire:model.live` edit would put back the cells of the request. `$root` is checked
            // rather than assumed, as a unit harness hands a bare stub.
            if (config.cells === undefined && typeof this.$root?.getAttribute === 'function') {
                const seed = jsonValue(this.$root.getAttribute(WK_SERVER_VALUE_ATTRIBUTE));

                if (seed && typeof seed === 'object' && ! Array.isArray(seed)) {
                    this.cells = { ...seed };
                    this._baseline = { ...seed };
                }
            }

            this._modelEvents = watchModelEvents(this.$root, () => this.$refs?.model);
            this._stopFormReset = onFormReset(this.$root, () => this.$refs?.model, () => this._restore());

            // The cells the server renders are the saved ones, which the changed ring measures
            // against. They reach the grid as well, unless the grid already shows them or they
            // answer an edit of the reader's: with `.live` the reader can be an edit further when
            // the answer arrives, and Livewire leaves its property alone then too.
            this._stopServerValue = observeServerValue(this.$root, (raw) => {
                const value = jsonValue(raw);

                if (! value || typeof value !== 'object' || Array.isArray(value)) {
                    return;
                }

                this._baseline = { ...value };

                const answered = hasModelBinding(this.$refs?.model) && own.answers(value);

                if (answered || sameCells(value, this.cells)) {
                    return;
                }

                this.cells = { ...value };

                if (this.$refs?.model) {
                    this.$refs.model.value = this.cellsJson();
                }
            });

            // Every cell renders its tabindex on the server, (0,0) the `0`, so a Livewire update
            // would send the stop back to the corner. It stays on the cell that held it; a cell the
            // update removed leaves the server's in place.
            this._stopKeepingTabStop = keepTabStop(this.$root, '[data-r][data-c]', () => this._tabStop, () => {
                this._tabStop = null;
            });
        },

        destroy() {
            this._modelEvents?.dispose();
            this._modelEvents = null;
            this._stopFormReset?.();
            this._stopFormReset = null;
            this._stopServerValue?.();
            this._stopServerValue = null;
            this._stopKeepingTabStop?.();
            this._stopKeepingTabStop = null;
        },

        /**
         * Back to the cells the page started with after a form reset, which leaves nothing
         * unsaved. The hidden field takes them as well; silent, as a reset changes a native
         * field without an event.
         */
        _restore() {
            this.cells = { ...this._baseline };

            if (this.$refs?.model) {
                this.$refs.model.value = this.cellsJson();
            }
        },

        /**
         * The cell grid, serialized for the hidden input a form
         * (or wire:model) submits. `JSON` is unreachable from a directive under
         * Alpine's CSP build — the evaluator resolves names against the Alpine
         * scope alone — so the encoding happens here.
         */
        cellsJson() {
            return JSON.stringify(this.cells);
        },

        cells: config.cells && typeof config.cells === 'object' ? { ...config.cells } : {},
        cellType: config.cellType || 'status',
        editable: !!config.editable,
        rowCount: Number(config.rowCount) || 0,
        colCount: Number(config.colCount) || 0,

        // Tristate cycle order. inherit is the neutral default.
        tristateOrder: ['inherit', 'allow', 'deny'],

        // The spoken state of a tristate cell, and the plural forms of the
        // unsaved-changes counter. Both are translated on the server and handed
        // over: a string that never passes through `__()` cannot be localized by
        // any application, not even by publishing the views. The English values
        // below are the standalone fallback for a factory built by hand — the
        // Blade component always supplies its own, in the reader's language.
        _stateLabels: Object.assign(
            { allow: 'Allowed', deny: 'Denied', inherit: 'Inherited' },
            config.stateLabels || {},
        ),
        _changePhrases: config.changePhrases || {},
        _locale: config.locale || 'en',
        // The application's own marks, where it has them: the count of changes is text a reader sees.
        _separators: config.separators && typeof config.separators === 'object' ? config.separators : null,

        // Snapshot for the diff highlight; cloned so later edits don't mutate it.
        _baseline: config.cells && typeof config.cells === 'object' ? { ...config.cells } : {},

        key(rowKey, colKey) {
            return `${rowKey}:${colKey}`;
        },
        // The keys of a cell: a row key and a column key as they come, or an element inside a cell,
        // which the template passes as `$el`. A cell writes its keys once, as `data-rk` and `data-ck`
        // on its button, and every binding of the cell reads them there, so a matrix of many cells
        // carries each key once per cell rather than in every binding. Null for an element outside
        // every cell, which then reads as an empty cell and changes nothing.
        _cellKeys(rowKey, colKey) {
            if (rowKey === null || typeof rowKey !== 'object') {
                return [rowKey, colKey];
            }

            const cell = typeof rowKey.closest === 'function' ? rowKey.closest('[data-rk]') : null;

            return cell ? [cell.getAttribute('data-rk'), cell.getAttribute('data-ck')] : [null, null];
        },
        cellValue(rowKey, colKey) {
            const k = this.key(rowKey, colKey);
            return Object.prototype.hasOwnProperty.call(this.cells, k) ? this.cells[k] : null;
        },

        // tristate resolves a missing value to 'inherit' so a sparse seed still
        // renders a meaningful default state. One of the three words is read in any case and
        // with spaces around it; any other value names no state and reads as 'inherit', as the
        // server reads it after reporting it.
        tristateValue(rowKey, colKey) {
            const [row, col] = this._cellKeys(rowKey, colKey);

            return tristateWord(this.cellValue(row, col));
        },
        tristateLabel(rowKey, colKey) {
            return this._stateLabels[this.tristateValue(rowKey, colKey)];
        },
        // A cell is on for every value a switch reads as on, as the server writes its
        // `aria-checked`: `1` from a column without a cast as well as `true`.
        toggleOn(rowKey, colKey) {
            const [row, col] = this._cellKeys(rowKey, colKey);

            return switchWord(this.cellValue(row, col)) === true;
        },

        setCell(rowKey, colKey, value) {
            // Reassign the whole object so Alpine reliably tracks the change.
            this.cells = { ...this.cells, [this.key(rowKey, colKey)]: value };
            this._emit();
        },
        cycleTristate(rowKey, colKey) {
            if (!this.editable) return;
            const order = this.tristateOrder;
            const idx = order.indexOf(this.tristateValue(rowKey, colKey));
            this.setCell(rowKey, colKey, order[(idx + 1) % order.length]);
        },
        toggleCell(rowKey, colKey) {
            if (!this.editable) return;
            const [row, col] = this._cellKeys(rowKey, colKey);
            if (row === null) return;
            this.setCell(row, col, !this.toggleOn(row, col));
        },

        // Activate the right mutation for the cell type (Enter / Space / click).
        activate(rowKey, colKey) {
            const [row, col] = this._cellKeys(rowKey, colKey);
            if (row === null) return;
            if (this.cellType === 'tristate') this.cycleTristate(row, col);
            else if (this.cellType === 'toggle') this.toggleCell(row, col);
        },

        // Diff vs the seeded baseline — drives the "changed since save" ring.
        isChanged(rowKey, colKey) {
            const k = this.key(...this._cellKeys(rowKey, colKey));
            return (this._baseline[k] ?? null) !== (this.cells[k] ?? null);
        },
        get changedCount() {
            const keys = new Set([...Object.keys(this.cells), ...Object.keys(this._baseline)]);
            let n = 0;
            keys.forEach((k) => {
                if ((this._baseline[k] ?? null) !== (this.cells[k] ?? null)) n += 1;
            });
            return n;
        },

        // The whole sentence, not the number: `Intl.PluralRules` chooses the form
        // here because the count only exists here. Two forms are enough for
        // English and German and are not enough for Polish, which is why the
        // server sends every form rather than a singular and a plural.
        get changedLabel() {
            return pluralizeGrouped(this._changePhrases, this.changedCount, this._locale, this._separators);
        },

        // ── Heat scaling ─────────────────────────────────────────────────
        // Normalize a numeric value into [0,1] across the matrix's min..max so
        // the cell background can color-mix between the surface and the scale
        // color. The value label is always rendered too (never color-only).
        heatRatio(value) {
            const min = Number(config.heatMin ?? 0);
            const max = Number(config.heatMax ?? 100);
            if (max <= min) return 0;
            const v = Number(value);
            if (Number.isNaN(v)) return 0;
            return Math.max(0, Math.min(1, (v - min) / (max - min)));
        },

        // ── Keyboard grid navigation (roving focus) ──────────────────────
        // Home / End are part of the grid pattern, not an extra: with a single
        // tab stop into the matrix, arrows are the only way across, so a wide
        // permission matrix costs one keypress per column to cross and there is
        // no way back to the row label but to hold the key down. Ctrl+Home /
        // Ctrl+End are the whole-grid pair, same as in a spreadsheet.
        //
        // The handler is bound whether or not the matrix is editable. Reading a
        // frozen grid is a legitimate use, and a role="grid" that promises
        // navigation and delivers none is worse than a plain table.
        moveFocus(e, r, c) {
            const deltas = {
                ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1],
            };

            // Declared without a seed: every branch below either assigns both or
            // returns, so a seed would be a value no statement can read — and one
            // that suggests "unchanged" is a reachable outcome here.
            let nr;
            let nc;

            // The columns run from the right on a right-to-left page, so the side keys swap there.
            const key = inlineKey(e, e.target);

            if (key in deltas) {
                nr = r + deltas[key][0];
                nc = c + deltas[key][1];
            } else if (e.key === 'Home') {
                // Ctrl+Home is the first cell of the grid; bare Home the first of the row.
                nr = e.ctrlKey || e.metaKey ? 0 : r;
                nc = 0;
            } else if (e.key === 'End') {
                nr = e.ctrlKey || e.metaKey ? this.rowCount - 1 : r;
                nc = this.colCount - 1;
            } else {
                return;
            }

            e.preventDefault();
            nr = Math.max(0, Math.min(this.rowCount - 1, nr));
            nc = Math.max(0, Math.min(this.colCount - 1, nc));

            const target = this.$root.querySelector(`[data-r="${nr}"][data-c="${nc}"]`);

            if (! target) {
                return;
            }

            /*
             * Move the tab stop, do not just move focus. This only did the second half.
             *
             * The template nails `tabindex="0"` to cell (0,0) and gives every other cell
             * `-1`, which is the correct starting state and was also the permanent one:
             * arrowing to a cell focused it and left the stop where it was. So a reader who
             * navigated to the middle of a permission matrix, tabbed out to check something,
             * and tabbed back landed at (0,0) and had to cross the whole grid again — one
             * keypress per column, which is exactly the cost the Home/End comment above
             * describes as the reason those keys exist.
             *
             * The comment on this handler calls it "roving focus", and the roving half was
             * the part that was missing. Nothing could see it: the focus lands correctly,
             * the grid is in a valid state, and only leaving and returning shows the loss.
             */
            this._moveTabStopTo(target);
            target.focus();
        },

        /**
         * Make `el` the grid's single tab stop.
         *
         * The whole point of the pattern is that a composite widget takes one stop, so the
         * previous holder has to give it up in the same breath — two cells at `0` is two tab
         * stops in a grid the reader is told has one.
         */
        _moveTabStopTo(el) {
            this._tabStop = el;

            const previous = this.$root.querySelector('[data-r][data-c][tabindex="0"]');

            if (previous && previous !== el) {
                previous.setAttribute('tabindex', '-1');
            }

            if (el.getAttribute?.('tabindex') !== '0') {
                el.setAttribute('tabindex', '0');
            }
        },

        _emit() {
            this.$dispatch('cell-change', { cells: this.cells });
            own.note({ ...this.cells });
            if (this.$refs.model) {
                this.$refs.model.value = JSON.stringify(this.cells);
                this.$refs.model.dispatchEvent(new Event('input', { bubbles: true }));
            }

            // Every emission is a cell changed, committed at once.
            this._modelEvents?.commit();
        },
    };
}
