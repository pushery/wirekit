/**
 * The width of the window that a box pinned to it can be seen in.
 *
 * `innerWidth` counts a classic scrollbar on the document, as Windows draws one and macOS does with
 * scrollbars always shown, and the scrollbar covers what stands under it. The root's `clientWidth`
 * leaves the scrollbar out, as the viewport boundary of the panels' positioning does. Zoomed in on a
 * phone, `innerWidth` is the narrower one, the part of the page in view. The narrower of the two is
 * the width a pinned box keeps inside. Where one of them cannot be read, as outside a browser, the
 * other is the answer.
 *
 * @param {Window} [view] the window, which a box in a frame takes from its own document
 * @returns {number}
 */
export function visibleWidth(view = window) {
    const inner = view.innerWidth;
    const doc = view.document ?? (typeof document === 'undefined' ? undefined : document);
    const client = doc?.documentElement?.clientWidth;

    if (! (client > 0)) {
        return inner;
    }
    if (! (inner > 0)) {
        return client;
    }

    return Math.min(inner, client);
}
