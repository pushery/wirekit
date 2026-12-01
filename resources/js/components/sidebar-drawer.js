/**
 * Sidebar drawer — a column beside the content that, below the shell's breakpoint, leaves the
 * flow and opens as a drawer behind a floating button.
 *
 * A sidebar with `drawer` stands in the content as any column does from `lg` up. Below it a
 * column at the end of a phone's screen would leave the content a sliver of the width, and a
 * folded one would still be a strip of icons beside it. So there the column is out of the flow,
 * and a floating button opens it as a drawer from its side, over the content and behind a
 * backdrop, as the shell's own navigation opens behind its menu button.
 *
 * The drawer is an overlay of the kit (utils/overlay.js): the trap that keeps the focus inside
 * while it is open, Escape and a click on the backdrop to close it, the focus back on the button
 * that opened it, and the page's scroll held while it is open. What this adds is the width test.
 * Beside the content the column is layout and no dialog, so it opens only below the breakpoint,
 * and a window widened past it while the drawer is open closes it without moving the focus: the
 * column stands in the row again, and the button that opened it is hidden at that width.
 *
 * The width test is asked of `matchMedia`, as the shell's is: the dialog's role is an attribute,
 * and an attribute cannot follow a media query by itself.
 */
import { createOverlay } from '../utils/overlay.js';

/**
 * Cleanup: `_onViewportChange` is the listener on `_viewport`, released in `destroy()` together
 * with the overlay's own handles (`destroyOverlay()`).
 *
 * @param {Object}  config
 * @param {string}  [config.name]               the drawer's name for the show and close events
 * @param {boolean} [config.lockScroll=true]    whether opening holds the page's scroll
 */
export default function wirekitSidebarDrawer(config = {}) {
    const overlay = createOverlay({
        name: config.name || '',
        dismissible: true,
        showEvent: 'wirekit:sidebar-drawer-show',
        closeEvent: 'wirekit:sidebar-drawer-close',
        dismissedEvent: 'wirekit:sidebar-drawer-dismissed',
        lockScroll: config.lockScroll !== false,
    });
    const openOverlay = overlay.show;

    return {
        ...overlay,

        /** Whether the column is a drawer right now: below the breakpoint. False without `matchMedia`. */
        isDrawer: false,

        /** The `lg` query, or null on a host without media queries. */
        _viewport: null,

        _onViewportChange: null,

        _syncViewport() {
            this.isDrawer = this._viewport ? this._viewport.matches !== true : false;
        },

        init() {
            this.initOverlay();

            this._viewport = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
                ? window.matchMedia('(min-width: 64rem)')
                : null;

            this._syncViewport();

            this._onViewportChange = () => {
                this._syncViewport();

                // Widened past the breakpoint while open: the column stands in the row again, and
                // the button the focus would go back to is hidden there, so the focus stays put.
                if (! this.isDrawer && this.isOpen) {
                    this._closeLeavingFocus();
                }
            };

            this._viewport?.addEventListener?.('change', this._onViewportChange);
        },

        /** Opens the drawer, below the breakpoint only: beside the content the column is no dialog. */
        show(from = null) {
            this._syncViewport();

            if (! this.isDrawer) {
                return;
            }

            openOverlay.call(this, from);
        },

        destroy() {
            if (this._onViewportChange) {
                this._viewport?.removeEventListener?.('change', this._onViewportChange);
                this._onViewportChange = null;
            }

            this._viewport = null;
            this.destroyOverlay();
        },
    };
}
