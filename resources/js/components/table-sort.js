/**
 * WireKit Table Sort Alpine Component.
 *
 * Provides client-side sorting for static tables without Livewire.
 * Sorts rows by reading text content or data-wk-sort-value from cells. A
 * record's details row moves with it.
 * Supports numeric and string sorting with locale-aware comparison.
 *
 * Usage: add alpine-sort to <x-wirekit::table> and column="name" to
 * sortable <x-wirekit::table.th> elements.
 *
 * Lifecycle resources held on `this`: _rowChanges (a MutationObserver on the
 * table that sorts again after a Livewire update), disconnected in destroy()
 * and null-guarded in its callback.
 *
 * @param {Object} config
 * @param {string} [config.warning]  a debug-only composition warning to emit at
 *   init. It arrives here rather than in its own x-init because an element
 *   cannot carry two Alpine components, and because an inline console.warn
 *   breaks the whole scope under the CSP build — see utils/dev-warning.js.
 */
import { devWarn } from '../utils/dev-warning.js';
import { sortCollator } from '../utils/sort-collator.js';

export default function wirekitTableSort(config = {}) {
    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        __separators: null,

        sortColumn: null,
        sortDirection: null,
        _originalOrder: [],
        _rowChanges: null,

        // The application's locale, so a formatted column can be read as a number rather
        // than only compared as text. Handed down from the Blade template — this file has
        // no access to App::getLocale(), and the browser's own locale is the reader's
        // machine, not the page.
        _locale: config.locale || 'en',

        /**
         * How this locale writes a number, worked out once from samples rather than
         * hardcoded: its group and decimal separators, the sizes of its groups, and its
         * digits. `Intl.NumberFormat` is the only thing that knows that German groups with
         * `.`, French with a narrow no-break space, Indian English in twos after the first
         * three, and Persian in digits of its own.
         *
         * `primary` is the size of the last group of an integer and `secondary` the size of
         * the groups before it: three and three in most locales, three and two in `en-IN`.
         * `digits` maps each digit of the locale's own script to its ASCII digit, and is
         * empty where the locale writes ASCII digits.
         */
        get _separators() {
            if (this.__separators) {
                return this.__separators;
            }

            let group = '';
            let decimal = '';
            let primary = 3;
            let secondary = 3;
            const digits = {};

            try {
                const integers = [];

                for (const part of new Intl.NumberFormat(this._locale).formatToParts(123456789.5)) {
                    if (part.type === 'group') group = part.value;
                    if (part.type === 'decimal') decimal = part.value;
                    if (part.type === 'integer') integers.push([...part.value].length);
                }

                if (integers.length > 1) {
                    primary = integers[integers.length - 1];
                    secondary = integers[integers.length - 2];
                }

                // The ten digits from nine down to zero, so the place of each says its value.
                // A mark of direction is no digit, and a sample that is not ten digits maps
                // nothing.
                const written = [...new Intl.NumberFormat(this._locale, { useGrouping: false }).format(9876543210)]
                    .filter((character) => !/[\u200e\u200f\u061c]/.test(character));

                if (written.length === 10) {
                    written.forEach((character, place) => {
                        const ascii = String(9 - place);

                        if (character !== ascii) {
                            digits[character] = ascii;
                        }
                    });
                }
            } catch {
                // An unknown locale tag throws. Empty separators disable the locale path
                // below, so the sort falls back to the locale-free comparison rather than
                // sorting by something invented here.
            }

            this.__separators = { group, decimal, primary, secondary, digits };

            return this.__separators;
        },

        /**
         * `raw` in ASCII digits: the locale's own digits as ASCII ones, the minus sign U+2212
         * as `-`, and without the marks of direction (LRM, RLM, ALM) a locale writes before a
         * sign. Swedish writes `−12,5`, Hebrew `-12.5` after a left-to-right mark, and Persian
         * both the mark and the minus sign before digits of its own.
         *
         * @param {string} raw
         */
        _inAsciiDigits(raw) {
            const { digits } = this._separators;
            const text = raw.replace(/[\u200e\u200f\u061c]/g, '').replace(/\u2212/g, '-');

            if (Object.keys(digits).length === 0) {
                return text;
            }

            return [...text].map((character) => digits[character] ?? character).join('');
        },

        /**
         * A cell's value as a number, or NaN when it is not one.
         *
         * Cell text is read the way the page's reader reads it: as a number in the page's
         * locale first, and in the machine spelling only when the locale cannot have written
         * it. On a German page "12.345" is twelve thousand three hundred and forty-five. Read
         * the machine way first it would be just over twelve, and a column of whole numbers
         * would sort "2.000", "12.345", "999". `Number()` cannot read "1.234,56" or
         * "1 234,56" at all, and the text comparison below splits on digit runs, so without
         * the locale reading those would sort on their leading digits too.
         *
         * A `data-wk-sort-value` is the other way round. It carries the machine spelling, so
         * that is read first, whatever the page's locale.
         *
         * @param {string} raw
         * @param {boolean} [machineFirst=false]  true for a `data-wk-sort-value`
         */
        _toNumber(raw, machineFirst = false) {
            if (raw === '') {
                return NaN;
            }

            if (machineFirst) {
                const machine = Number(raw);

                return isNaN(machine) ? this._localeNumber(raw) : machine;
            }

            const local = this._localeNumber(raw);

            return isNaN(local) ? Number(raw) : local;
        },

        /**
         * `raw` read as a number written in the page's locale, or NaN when the locale cannot
         * have written it.
         *
         * Deliberately strict, so it claims only what the locale's own formatting produces:
         * canonical groups of the locale's sizes after a first group that does not start
         * with a zero, or digits on both sides of the locale's decimal separator. "1.5" and
         * "0.125" on a German page are neither, so the machine spelling reads them as one and
         * a half and as an eighth. An ISO date such as `2025-01-15` is neither number, and the
         * text comparison sorts it chronologically.
         *
         * The digits are read in the locale's script, and a sign with the minus sign U+2212
         * or a mark of direction before it (`_inAsciiDigits()`). A whole number written with
         * the locale's own digits or with U+2212 is the locale's as well, since the machine
         * spelling has neither.
         * Where the locale groups in twos after the first three, as `en-IN` does, groups of
         * three throughout are read too: `number_format()` writes them, and a comma is never
         * the decimal separator there.
         */
        _localeNumber(raw) {
            const { group, decimal, primary, secondary } = this._separators;
            if (!group || !decimal || group === decimal) {
                return NaN;
            }

            const text = this._inAsciiDigits(raw);
            const esc = (c) => c.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

            // French groups with a narrow NO-BREAK space (U+202F), not the space on a
            // keyboard. A page that writes its numbers by hand, or through a tool that
            // normalizes whitespace, produces U+0020 or U+00A0 instead — visually identical
            // and a different code point. All three are accepted when the locale's group
            // separator is any kind of space, because refusing two of them would make this
            // work in `Intl`-formatted output and nowhere else.
            const isSpace = /^[\s\u00a0\u202f]$/.test(group);
            const g = isSpace ? '[\\s\\u00a0\\u202f]' : esc(group);
            const d = esc(decimal);
            // A first group of one digit up to a whole group, the groups before the last one,
            // and the last one: the locale's sizes, or groups of `primary` throughout.
            const groups = (size) => `[1-9]\\d{0,${size - 1}}(?:${g}\\d{${size}})*`;
            const lead = secondary === primary ? groups(primary) : `(?:${groups(secondary)}|${groups(primary)})`;
            const grouped = new RegExp(`^[+-]?${lead}${g}\\d{${primary}}(?:${d}\\d+)?$`);
            const plainDecimal = new RegExp(`^[+-]?\\d+${d}\\d+$`);
            const wholeInTheLocale = text !== raw && /^[+-]?\d+$/.test(text);

            if (!grouped.test(text) && !plainDecimal.test(text) && !wholeInTheLocale) {
                return NaN;
            }

            const stripped = isSpace
                ? text.replace(/[\s\u00a0\u202f]/g, '')
                : text.split(group).join('');

            return Number(stripped.replace(decimal, '.'));
        },

        init() {
            devWarn(config.warning);

            // Snapshot original row order so we can restore it when sort is cleared.
            // Use $root (the x-data <table>), not $el — see _reorderRows for why.
            this.$nextTick(() => {
                const tbody = this.$root.querySelector('tbody');
                if (tbody) {
                    this._originalOrder = this._own(tbody.querySelectorAll('tr'));
                }
            });

            this._followUpdates();
        },

        destroy() {
            this._rowChanges?.disconnect();
            this._rowChanges = null;
        },

        /**
         * Sort again after a Livewire update, while a sort is active.
         *
         * The rows are the server's markup, and the morph of an update puts them in the
         * server's order: it moves keyed rows there and writes the content of unkeyed ones in
         * place. The header went on announcing the sort over rows that no longer followed it.
         * The observer runs before the next paint, so the server's order never shows; a value
         * the update changed is sorted by as well. A sort that already holds moves no row,
         * which ends the round its own moves start.
         */
        _followUpdates() {
            if (typeof MutationObserver !== 'function') {
                return;
            }

            this._rowChanges = new MutationObserver(() => {
                // A change the browser queued before destroy() can arrive after it.
                if (! this._rowChanges || ! this.sortColumn || ! this.sortDirection) {
                    return;
                }

                this._reorderRows();
            });
            this._rowChanges.observe(this.$root, {
                childList: true,
                subtree: true,
                characterData: true,
                attributes: true,
                attributeFilter: ['data-wk-sort-value'],
            });
        },

        /**
         * Toggle sort on a column. Cycles: null → asc → desc → null.
         * @param {string} column - Column identifier matching data-wk-sort-column on th
         */
        sortBy(column) {
            if (this.sortColumn === column) {
                // Cycle direction: asc → desc → clear
                if (this.sortDirection === 'asc') {
                    this.sortDirection = 'desc';
                } else {
                    this.sortColumn = null;
                    this.sortDirection = null;
                }
            } else {
                this.sortColumn = column;
                this.sortDirection = 'asc';
            }

            this._reorderRows();
        },

        /**
         * Get current sort direction for a specific column.
         * Used by th elements to display the correct indicator arrow.
         * @param {string} column
         * @returns {string|null}
         */
        getSortDirection(column) {
            return this.sortColumn === column ? this.sortDirection : null;
        },

        /**
         * Reorder tbody rows based on current sort state.
         * Reads cell values from data-wk-sort-value attribute or textContent.
         */
        _reorderRows() {
            // $root, not $el. sortBy() is reached from an @click on the header's
            // sort <button>, so at call time Alpine binds $el to that button,
            // which has no <tbody> and no <thead th> descendants: $el.querySelector
            // would return null and this method would return early, so the
            // aria-sort indicator (a reactive binding) would flip while the rows
            // stayed where they were. $root is the x-data <table>, which owns
            // both, wherever inside it the handler sits.
            const tbody = this.$root.querySelector('tbody');
            if (!tbody) return;

            // No active sort — restore original DOM order
            if (!this.sortColumn || !this.sortDirection) {
                /*
                 * Only rows the table still has, and every row it has now.
                 *
                 * `_originalOrder` is a snapshot of node references taken once at init, and
                 * `appendChild` on a detached node RE-ATTACHES it. After a Livewire
                 * re-render — a filter applied, a page turned, a row deleted — restoring the
                 * whole snapshot would put the old nodes back into the table: rows the server
                 * has removed would return with stale content, showing data that no longer
                 * exists, and nothing would report it.
                 *
                 * The snapshot is still worth keeping: it is the only record of the order
                 * the server sent, and re-deriving it from the current DOM after a sort
                 * would just record the sorted order. So it is intersected with what is
                 * live, and anything the current table holds that the snapshot does not —
                 * rows added by that same re-render — keeps its place at the end rather
                 * than being dropped.
                 */
                const current = this._own(tbody.querySelectorAll('tr'));
                const live = new Set(current);
                const ordered = this._originalOrder.filter((row) => live.has(row));

                ordered.forEach((row) => live.delete(row));

                // Whatever the snapshot never saw, in the order the table has it.
                this._placeRows(tbody, current, [...ordered, ...live]);

                return;
            }

            // Find column index by matching data-wk-sort-column on th elements
            // ($root, not $el — see the tbody lookup above).
            const ths = this._own(this.$root.querySelectorAll('thead th'));
            let colIndex = -1;
            ths.forEach((th, i) => {
                if (th.dataset.wkSortColumn === this.sortColumn) {
                    colIndex = i;
                }
            });

            if (colIndex === -1) return;

            const rows = this._own(tbody.querySelectorAll('tr'));

            /*
             * Decorate, sort, undecorate.
             *
             * Everything the comparator needs is derived once per record here, because a
             * comparator runs O(n log n) times and none of this work depends on the pair
             * being compared. Read inside the comparator, a 500-row table would extract
             * text roughly 4,500 times instead of 500, and since `_toNumber` compiles its
             * regular expressions on every call, it would also build thousands of RegExp
             * objects to answer a question about 500 cells.
             */
            const keyed = this._records(rows).map((record) => {
                const cell = record[0].cells[colIndex];
                const sortValue = cell?.dataset.wkSortValue;

                // Prefer explicit sort value, fall back to trimmed text content
                const val = sortValue ?? cell?.textContent?.trim() ?? '';

                // Numeric comparison only when each value is fully numeric.
                // parseFloat() reads a leading number out of a non-numeric
                // string — "2025-01-15" → 2025 — which would collapse every ISO
                // date in a column to its year, so they would compare equal and
                // the column would not sort. Number() returns NaN unless the whole
                // string parses, so dates / "12px" / "$5" / "3 items" correctly
                // fall through to the locale comparison below (which orders ISO
                // dates chronologically via numeric:true). The `=== ''` guard
                // stops Number('') === 0 from treating empty cells as numeric.
                return { record, val, num: this._toNumber(val, sortValue !== undefined) };
            });

            /*
             * One collator for the whole sort.
             *
             * `String.prototype.localeCompare(other, locale, options)` has to build an
             * `Intl.Collator` to honor those options, and it builds a new one on every
             * call — the single most expensive thing a comparator can do. Hoisting it is
             * the documented reason `Intl.Collator` exists as a separate object.
             *
             * In the application's locale rather than the runtime's default, which is the
             * reader's browser: where a letter such as "Ä" sorts depends on the language the
             * page is written in, and only the server knows that.
             */
            const collator = sortCollator(this._locale);

            const direction = this.sortDirection === 'asc' ? 1 : -1;

            keyed.sort((a, b) => {
                if (!isNaN(a.num) && !isNaN(b.num)) {
                    return (a.num - b.num) * direction;
                }

                // Locale-aware string comparison with natural number ordering
                return collator.compare(a.val, b.val) * direction;
            });

            this._placeRows(tbody, rows, keyed.flatMap(({ record }) => record));
        },

        /**
         * The rows as records: each row with the details rows that follow it.
         *
         * `table.row` draws a record's details row (`data-wk-table-details`) right under it, one
         * cell across the columns. Sorted as a row of its own it would have no cell in the column,
         * sort as empty text before every record, and leave each record without its details, or
         * under another's. So a record moves with the details rows behind it, by its own cell.
         *
         * @param {Element[]} rows  the body's own rows, in document order
         * @returns {Element[][]}
         */
        _records(rows) {
            const records = [];

            for (const row of rows) {
                if (records.length > 0 && row.hasAttribute?.('data-wk-table-details')) {
                    records[records.length - 1].push(row);
                } else {
                    records.push([row]);
                }
            }

            return records;
        },

        /**
         * The elements that belong to this table, not to a table in one of its cells.
         *
         * A table in a cell has a head and rows of its own, which are descendants here as well:
         * sorted with these, its rows would be appended to this table's body, and a head of its own
         * that names the same column would decide which cell a row is sorted by.
         *
         * @param {Iterable<Element>} elements
         * @returns {Element[]}
         */
        _own(elements) {
            return [...elements].filter((el) => (el.closest?.('table') ?? this.$root) === this.$root);
        },

        /**
         * Put the rows in `wanted` order, unless they already stand that way.
         *
         * `appendChild` relocates an existing node, so moving every row always produces
         * mutations, also when the order was right. The observer that sorts again after an
         * update sees those as well, and a round that moves nothing is what ends it.
         */
        _placeRows(tbody, current, wanted) {
            if (wanted.length === current.length && wanted.every((row, i) => row === current[i])) {
                return;
            }

            wanted.forEach((row) => tbody.appendChild(row));
        },
    };
}
