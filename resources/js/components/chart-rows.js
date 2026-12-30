/**
 * The rows of a long chart table, written by the browser.
 *
 * A chart offers its data as a table under it (`table` on a chart, Charts\ChartDataTable). A table
 * of more rows than `ChartDataTable::MOST_ROWS_IN_THE_MARKUP` leaves its body empty and carries its
 * rows as text in the `<script type="application/json" data-wk-chart-rows>` beside the table: one
 * list per row, its label first and then its cells, each written as the table writes it. This writes
 * them into the body: behind a summary the first time the reader opens it, and for a table kept out
 * of sight once the page has painted, since no reader opens that one. A chart of every minute of a
 * day then sends 1,440 short lists rather than 1,440 rows of markup.
 *
 * The factory stands on every chart table, a short one included: a Livewire update can bring a long
 * table to a chart that rendered a short one, and the summary keeps its own attributes through an
 * update (`wire:ignore.self`). A table whose rows the server wrote has no text beside it, and this
 * leaves it alone.
 *
 * The body of a long table carries `wire:ignore`, so an update leaves the written rows in place,
 * while the text beside it is updated like any other element. A new text is written at once while
 * the table is open or out of sight, and on the next opening while it is closed. An update that
 * turns a long table into a short one brings a body of another key with the server's rows, which
 * the morph puts in place of this one, and takes the text away; one that turns it long again brings
 * an empty body and the text, and the rows are written from it.
 *
 * Cleanup contract: the observer, the listener and a pending first write are released in destroy().
 */

/** The text a body's rows were written from, kept on the body itself. */
const WRITTEN_FROM = '_wkChartRowsFrom';

/**
 * Write a table's rows from their text into its body, unless the body already holds them.
 *
 * @param {HTMLTableSectionElement} body  the body of the table
 * @param {string} text  the rows, as `ChartDataTable::rowsJson()` writes them
 * @returns {boolean} whether the rows were written now
 */
export function writeChartRows(body, text) {
    if (body[WRITTEN_FROM] === text) {
        return false;
    }

    let rows;

    try {
        rows = JSON.parse(text);
    } catch {
        return false;
    }

    if (! Array.isArray(rows)) {
        return false;
    }

    const doc = body.ownerDocument;
    const fragment = doc.createDocumentFragment();

    for (const row of rows) {
        if (! Array.isArray(row) || row.length === 0) {
            continue;
        }

        // The markup the server writes for a short table: a row header, then one cell per column.
        const tr = doc.createElement('tr');
        tr.setAttribute('data-wk-prose-skip', '');

        const th = doc.createElement('th');
        th.setAttribute('scope', 'row');
        th.textContent = String(row[0] ?? '');
        tr.append(th);

        for (let i = 1; i < row.length; i++) {
            const td = doc.createElement('td');
            td.textContent = String(row[i] ?? '');
            tr.append(td);
        }

        fragment.append(tr);
    }

    body.replaceChildren(fragment);
    body[WRITTEN_FROM] = text;

    return true;
}

export default function wirekitChartRows() {
    return {
        /** @type {MutationObserver|null} */
        observer: null,

        /** @type {(() => void)|null} */
        onToggle: null,

        /** The pending first write of a table out of sight. */
        frame: null,
        timer: null,

        init() {
            const wrapper = this.$el;

            this.onToggle = () => this.write();
            wrapper.addEventListener('toggle', this.onToggle);

            // The text and the body change only through an update of the page, and the rows follow
            // them. Writing the rows is a change in this subtree too, and finds them written.
            if (typeof MutationObserver !== 'undefined') {
                this.observer = new MutationObserver(() => this.write());
                this.observer.observe(wrapper, { childList: true, subtree: true, characterData: true });
            }

            if (wrapper.tagName === 'DETAILS') {
                // Closed, as the server renders it, this waits for the reader; open, because the
                // reader opened it before the script started, it writes now.
                this.write();

                return;
            }

            // Out of sight, after the page has painted, so the rows do not hold back its first
            // paint.
            if (typeof requestAnimationFrame === 'function') {
                this.frame = requestAnimationFrame(() => {
                    this.frame = null;
                    this.timer = setTimeout(() => {
                        this.timer = null;
                        this.write();
                    }, 0);
                });
            } else {
                this.timer = setTimeout(() => {
                    this.timer = null;
                    this.write();
                }, 0);
            }
        },

        write() {
            const wrapper = this.$el;

            if (! wrapper || (wrapper.tagName === 'DETAILS' && ! wrapper.open)) {
                return;
            }

            const text = wrapper.querySelector(':scope > script[data-wk-chart-rows]')?.textContent;
            const body = wrapper.querySelector('table > tbody');

            if (typeof text !== 'string' || ! body) {
                return;
            }

            writeChartRows(body, text);
        },

        destroy() {
            this.observer?.disconnect();
            this.observer = null;

            if (this.onToggle) {
                this.$el?.removeEventListener('toggle', this.onToggle);
                this.onToggle = null;
            }

            if (this.frame !== null && typeof cancelAnimationFrame === 'function') {
                cancelAnimationFrame(this.frame);
            }

            if (this.timer !== null) {
                clearTimeout(this.timer);
            }

            this.frame = null;
            this.timer = null;
        },
    };
}
