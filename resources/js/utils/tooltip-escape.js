/**
 * Escape for every tooltip on the page, heard by one listener.
 *
 * WCAG 1.4.13 asks that content shown on hover or focus can be dismissed without moving the
 * pointer or the focus, and Escape is the key it names. A tooltip is opened by pointing at its
 * trigger, and a pointer moves no focus, so the key is heard on the window, not on the tooltip. It
 * is heard in the capture phase: a modal or a drawer around the reader reads Escape later, on the
 * document and on the window, and finds a press that a tooltip on screen marked as handled.
 *
 * One listener serves the whole page: the tooltips with a component of their own and those the
 * page's host drives (utils/shared-tooltips.js). A page with a few hundred triggers adds one
 * listener to the window, not one per trigger. The listener and its groups are
 * held on the window under a registered symbol, so two bundles on one page share them as well.
 *
 * A group is a set of tooltips its owner keeps: the host keeps the tooltips it made, the
 * components share one group. The next Escape closes a tooltip whose element has left the page
 * and takes it out of its group.
 */

const KEY = Symbol.for('wirekit.tooltipEscape');

/**
 * The window's groups, with the listener that reaches them, made on the first call.
 *
 * @param {Window|null|undefined} win
 * @returns {Set<Set<object>>|null}
 */
function groupsOn(win) {
    if (! win || typeof win.addEventListener !== 'function') {
        return null;
    }

    if (win[KEY]) {
        return win[KEY].groups;
    }

    const groups = new Set();

    win.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' && event.key !== 'Esc') {
            return;
        }

        for (const group of groups) {
            for (const tooltip of group) {
                if (tooltip.$root?.isConnected === false) {
                    tooltip._forceClose?.();
                    group.delete(tooltip);

                    continue;
                }

                tooltip.keydownEscape(event);
            }
        }
    }, true);

    win[KEY] = { groups, components: null };

    return groups;
}

/**
 * Let the page's one Escape listener reach every tooltip in `tooltips`, a set its owner keeps.
 *
 * @param {Window|null|undefined} win
 * @param {Set<object>} tooltips
 */
export function hearEscapeFor(win, tooltips) {
    groupsOn(win)?.add(tooltips);
}

/**
 * The group of the tooltips with a component of their own, which each adds itself to as it
 * starts and leaves as it is destroyed. Null where there is no window to listen on.
 *
 * @param {Window|null|undefined} win
 * @returns {Set<object>|null}
 */
export function componentTooltipsOnEscape(win) {
    if (! groupsOn(win)) {
        return null;
    }

    const held = win[KEY];

    if (! held.components) {
        held.components = new Set();
        held.groups.add(held.components);
    }

    return held.components;
}
