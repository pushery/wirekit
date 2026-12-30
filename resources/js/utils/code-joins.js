/**
 * The joins and lines of code that wraps, in the browser: the counterpart to `Support\CodeWrapJoins`.
 *
 * In a code block with `wrap`, and in a code block of a prose body, the server stands each run of
 * hyphens inside a token with the character after it in a `<span data-wk-join>`, which the
 * stylesheet does not wrap, so `->` or `--force` never ends one line and starts the next. It also
 * stands each line that starts with an indent in a `<span data-wk-line>` that carries the indent in
 * columns, so the rest of the line, once it wraps, stands under its own text.
 *
 * A highlighter that runs in the browser writes the block anew from its text, and the joins and
 * lines go with the markup it replaces. highlight.js also warns about every block that holds an
 * element when it starts, as it would about markup a page forgot to escape. `release()` takes them
 * out and leaves their text, `apply()` writes them into whatever markup the highlighter left, and
 * the two hooks of the object below run them around highlight.js:
 *
 *   hljs.addPlugin(window.wirekitCodeJoins);
 *
 * `apply()` writes them only where they belong: into a code block with `wrap`, and into a block
 * `release()` took them out of, which is how a code block of a prose body is told apart. So it can
 * run after every block a highlighter wrote. A join or a line can hold the characters of several
 * tokens: it then holds a copy of each token's element with its own characters, so the colors stay.
 * Only elements are added, so the text a copy reads stays the same.
 *
 * Importable on its own as `resources/js/utils/code-joins.js`: it has no dependencies.
 *
 * @module
 */

/**
 * A run of hyphens and the one character after it, unless that is a space, a digit or another
 * hyphen. The rule of `CodeWrapJoins::html()`, read here from text rather than from markup, so
 * an entity of the markup is the character it stands for. tests/fixtures/code-join-cases.json
 * holds both to the same answers.
 */
const JOIN = /-+[^\s\p{Nd}-]/gu;

/** The same rule, for a join that starts where it is asked. */
const JOIN_HERE = /^-+[^\s\p{Nd}-]/u;

/** A tab advances to the next multiple of this many columns, the browser's default `tab-size`. */
const TAB_SIZE = 8;

/**
 * A backslash before a capital letter: the seam between two parts of a namespaced name, where a
 * block that wraps may break. The rule of the breaks of `CodeWrapJoins::html()`; both sides give the
 * same answers.
 */
const BREAK = /\\(?=\p{Lu})/gu;

/** The elements this module writes, all of which `release()` takes out again. */
const WRITTEN = '[data-wk-join], [data-wk-line], [data-wk-lead], [data-wk-indent], [data-wk-break]';

/** `NodeFilter.SHOW_TEXT`, written out so the module also loads where `NodeFilter` is not defined. */
const SHOW_TEXT = 4;

/** The code elements `release()` took joins or lines out of, until `apply()` writes them back. */
const released = new WeakSet();

/**
 * Where the joins of a text go, as `[start, end)` offsets in UTF-16 code units, which are the
 * offsets of a text node's data.
 *
 * @param {string} text
 * @returns {Array<[number, number]>}
 */
export function codeJoinRanges(text) {
    const ranges = [];

    for (const match of String(text ?? '').matchAll(JOIN)) {
        ranges.push([match.index, match.index + match[0].length]);
    }

    return ranges;
}

/**
 * Where a block that wraps may break after a backslash, as offsets in UTF-16 code units: each one
 * stands right after a backslash that a capital letter follows.
 *
 * @param {string} text
 * @returns {number[]}
 */
export function codeBreakOffsets(text) {
    const offsets = [];

    for (const match of String(text ?? '').matchAll(BREAK)) {
        offsets.push(match.index + 1);
    }

    return offsets;
}

/**
 * The lines of a text that start with an indent and hold more than it, as offsets in UTF-16 code
 * units: where the line starts and ends (its newline left out), where its indent ends, and where its
 * lead ends, which is the indent and the first character after it, or the join that starts there.
 * `columns` is the indent in columns, a tab taking the line to the next multiple of eight. The rule
 * of the lines of `CodeWrapJoins::html()`; both sides give the same answers.
 *
 * @param {string} text
 * @returns {Array<{ start: number, end: number, indent: number, lead: number, columns: number }>}
 */
export function codeLineLeads(text) {
    const source = String(text ?? '');
    const lines = [];
    let start = 0;

    for (;;) {
        const newline = source.indexOf('\n', start);
        const end = newline < 0 ? source.length : newline;
        let columns = 0;
        let at = start;

        for (; at < end; at++) {
            if (source[at] === ' ') {
                columns++;
            } else if (source[at] === '\t') {
                columns = (Math.floor(columns / TAB_SIZE) + 1) * TAB_SIZE;
            } else {
                break;
            }
        }

        const rest = source.slice(at, end);

        // A line that holds more than its indent: a character that is no space, no tab and no
        // carriage return.
        if (columns > 0 && /[^ \t\r]/.test(rest)) {
            const join = rest.match(JOIN_HERE);
            const first = join ? join[0].length : String.fromCodePoint(rest.codePointAt(0)).length;

            lines.push({ start, end, indent: at, lead: at + first, columns });
        }

        if (newline < 0) {
            return lines;
        }

        start = newline + 1;
    }
}

/** Replaces each element this module wrote with its contents. Answers whether there was one. */
function unwrap(code) {
    const written = Array.from(code?.querySelectorAll?.(WRITTEN) ?? []);

    for (const element of written) {
        element.replaceWith(...element.childNodes);
    }

    if (written.length > 0) {
        code.normalize();
    }

    return written.length > 0;
}

/**
 * Takes the joins, lines and breaks out of a code element, leaves their text where it was, and remembers
 * the element for `applyCodeJoins()`.
 *
 * @param {Element} code
 * @returns {boolean} whether the element held a join, a line or a break
 */
export function releaseCodeJoins(code) {
    const held = unwrap(code);

    if (held) {
        released.add(code);
    }

    return held;
}

/** Every text node under `root` in document order, with the offsets of the text it holds. */
function textNodes(doc, root) {
    const nodes = [];
    let length = 0;
    const walker = doc.createTreeWalker(root, SHOW_TEXT);

    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        nodes.push({ node, start: length, end: length + node.data.length });
        length += node.data.length;
    }

    return nodes;
}

/**
 * Moves the text of `[start, end)` under `root` into `element`, across whatever markup it stands
 * in, and puts the element where the text was. A token the range cuts comes along as a copy of its
 * element that holds the cut part, and a token the element took every character of stays behind
 * empty and is removed. Answers the element, or null when the offsets fall outside the text.
 */
function wrap(doc, root, nodes, start, end, element) {
    const at = (offset) => nodes.find((node) => offset >= node.start && offset < node.end);
    const first = at(start);
    const last = at(end - 1);

    if (! first || ! last) {
        return null;
    }

    const range = doc.createRange();
    range.setStart(first.node, start - first.start);
    range.setEnd(last.node, end - last.start);

    element.appendChild(range.extractContents());
    range.insertNode(element);

    prune(first.node, root);
    prune(last.node, root);

    return element;
}

/** A `<span>` with the one attribute that marks what it is. */
function marked(doc, attribute) {
    const element = doc.createElement('span');
    element.setAttribute(attribute, '');

    return element;
}

/**
 * Writes the joins and lines into a code element with `wrap`, or into one `releaseCodeJoins()` took
 * them out of, across whatever markup its text stands in. Any other element stays as it is. A second
 * call on the same block changes nothing, since it takes out what the first one wrote before it
 * writes it again.
 *
 * @param {Element} code
 * @returns {boolean} whether it wrote them
 */
export function applyCodeJoins(code) {
    if (! code || (! released.has(code) && ! code.matches?.('[data-wk-wrap]'))) {
        return false;
    }

    released.delete(code);

    const doc = code.ownerDocument;

    if (! doc) {
        return false;
    }

    unwrap(code);

    const nodes = textNodes(doc, code);
    const text = nodes.map(({ node }) => node.data).join('');
    const lines = codeLineLeads(text);
    const inLine = (offset) => lines.some((line) => offset >= line.start && offset < line.end);

    // The joins outside an indented line, and the indented lines, from the last to the first:
    // extracting a piece changes the text nodes from its start on, so the offsets of every piece
    // before it still hold. A line takes its own joins.
    const pieces = [
        ...codeJoinRanges(text).filter(([start]) => ! inLine(start)).map(([start, end]) => ({ start, end })),
        ...lines.map((line) => ({ ...line, line: true })),
    ].sort((a, b) => b.start - a.start);

    for (const piece of pieces) {
        if (! piece.line) {
            wrap(doc, code, nodes, piece.start, piece.end, marked(doc, 'data-wk-join'));

            continue;
        }

        const line = marked(doc, 'data-wk-line');
        line.style.setProperty('--wk-code-indent', String(piece.columns));

        if (! wrap(doc, code, nodes, piece.start, piece.end, line)) {
            continue;
        }

        // Inside the line, with offsets from its start: its joins from the last to the first, then
        // the lead, which takes a join that starts at its first character, then the indent in it.
        const own = textNodes(doc, line);

        for (const [start, end] of codeJoinRanges(text.slice(piece.start, piece.end)).reverse()) {
            wrap(doc, line, own, start, end, marked(doc, 'data-wk-join'));
        }

        const lead = wrap(doc, line, textNodes(doc, line), 0, piece.lead - piece.start, marked(doc, 'data-wk-lead'));

        if (lead) {
            wrap(doc, lead, textNodes(doc, lead), 0, piece.indent - piece.start, marked(doc, 'data-wk-indent'));
        }
    }

    // The breaks last, from the last to the first, into the text as the joins and lines left it:
    // each one splits the text node it falls in and stands between the halves.
    const after = textNodes(doc, code);

    for (const offset of codeBreakOffsets(text).reverse()) {
        const holder = after.find((node) => offset > node.start && offset < node.end);

        if (! holder) {
            continue;
        }

        const rest = holder.node.splitText(offset - holder.start);
        const wbr = doc.createElement('wbr');
        wbr.setAttribute('data-wk-break', '');
        rest.parentNode.insertBefore(wbr, rest);
    }

    return true;
}

/** Removes a text node left empty, and each element that holds nothing once it is gone, up to `stop`. */
function prune(node, stop) {
    let current = node;

    while (current && current !== stop && current.parentNode
        && (current.nodeType === 3 ? current.data === '' : current.childNodes.length === 0)) {
        const parent = current.parentNode;
        parent.removeChild(current);
        current = parent;
    }
}

/**
 * A highlight.js plugin, and the two operations for any other highlighter.
 *
 * Before highlight.js reads a block, the joins and lines come out, so it finds text only and does
 * not warn. After it has written the block, `apply()` writes them into the colored one. highlight.js
 * fires its first hook for a block it highlighted before as well, then leaves that block alone and
 * fires no second one, so the first hook does not touch such a block.
 */
export const wirekitCodeJoins = {
    apply: applyCodeJoins,
    release: releaseCodeJoins,

    'before:highlightElement'({ el } = {}) {
        if (el && ! el.dataset?.highlighted) {
            releaseCodeJoins(el);
        }
    },

    'after:highlightElement'({ el } = {}) {
        if (el) {
            applyCodeJoins(el);
        }
    },
};
