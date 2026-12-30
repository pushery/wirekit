/**
 * `<x-wirekit::image-hotspots>`: the marker pressed last, the event it sends, and the labels that
 * Escape hides.
 *
 * Positions, labels and the strip of targets are the stylesheet's, so the component needs no script
 * to show any of them. This holds what markup cannot: which marker was pressed last, whose card the
 * strip on the phone marks, and which labels the reader dismissed.
 *
 * A pressed marker takes the focus where the engine did not give it one, so a quick view the page
 * opens for it hands the focus back there when it closes (utils/focus-clicked.js). Its card in the
 * strip scrolls into view sideways, never the page, and only while the strip shows.
 *
 * A label shown on hover or focus can be dismissed without moving either (WCAG 1.4.13): Escape
 * hides it until its marker loses the focus or the pointer. The key is heard on the window, so it
 * reaches a label under the pointer while the focus stands elsewhere, and a press that hid a label
 * is marked as handled, so a modal or a drawer around the image stays open on it.
 *
 * Where the server had no size of the image, the ratio of the phone's crop comes from here. The
 * image's size is read once its file has loaded: the box the browser draws it in, whose ratio is
 * the one a reader sees, also for an SVG without a size of its own, and the size the file reports
 * where the image is not drawn, such as inside a closed panel. The ratio is reckoned from that size
 * and the crop the box carries at the time, and bound to the box, so a Livewire update that writes
 * the server's style back, or hands the box another crop, keeps it.
 *
 * Lifecycle resources held on `this`:
 *   - _measuring ({ image, measure }): the `load` listener on the image, removed in destroy(),
 *     and null-guarded inside the listener against a load after it.
 *   - _stopTheFirstMeasure: the first reading of a file that arrived before the start, handed to
 *     measureOnceStarted and taken back in destroy() where it has not run yet.
 * The listener on the window is bound in the view, and Alpine removes it with the component.
 */
import { focusClicked } from '../utils/focus-clicked.js';
import { isComposing } from '../utils/ime.js';
import { measureOnceStarted } from '../utils/measure-once-started.js';
import { prefersReducedMotion, scrollBehavior } from '../utils/motion.js';

/** Whether the device hovers: Tailwind's hover variants, the label's among them, apply only then. */
function deviceHovers() {
    return typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(hover: hover)').matches;
}

/** A width and a height above 0, or null. */
function sizeOf(width, height) {
    const w = Number(width);
    const h = Number(height);

    return w > 0 && h > 0 ? { width: w, height: h } : null;
}

/** A side of a ratio, without the long tail a measured fraction brings. */
const side = (value) => String(Math.round(value * 1000) / 1000);

export default function wirekitImageHotspots() {
    return {
        // The index of the marker pressed last, or null.
        active: null,
        // The indexes of the markers whose label Escape hid.
        quieted: [],
        // The size of the image as the page read it once the file had loaded; null before.
        imageSize: null,
        _measuring: null,
        _stopTheFirstMeasure: null,

        init() {
            this._measureImage();
        },

        destroy() {
            this._stopTheFirstMeasure?.();
            this._stopTheFirstMeasure = null;

            if (this._measuring) {
                this._measuring.image.removeEventListener('load', this._measuring.measure);
                this._measuring = null;
            }
        },

        /**
         * The style of a crop's box the server had no size for: the ratio from the image's size and
         * the part's width and height in percent, which the box names,
         * `data-wk-hotspots-measure="40 100"`, over the ratio the server wrote, which holds the
         * part's place until the file arrives. An object, which Alpine sets property by property
         * beside the server's style.
         *
         * @param {Element} box
         */
        cropStyle(box) {
            const part = String(box?.getAttribute?.('data-wk-hotspots-measure') ?? '').split(' ');
            const crop = sizeOf(part[0], part[1]);
            const size = this.imageSize;

            return crop === null || size === null
                ? {}
                : { '--wk-hotspot-crop-ratio': `${side(size.width * crop.width)} / ${side(size.height * crop.height)}` };
        },

        /**
         * A marker was pressed: give it the focus, mark its card, and tell the page which target it
         * names through `wirekit:image-hotspots-select`.
         */
        select(index, target, label, el) {
            focusClicked(el);
            this.active = index;
            this.quieted = [];
            this._showCard(index);
            this.$dispatch('wirekit:image-hotspots-select', { index, target, label });
        },

        isActive(index) {
            return this.active === index;
        },

        /**
         * Escape anywhere: hide the labels on screen, beside the marker the keyboard stands on and
         * beside the one under the pointer.
         *
         * Heard on the window in the capture phase, as a tooltip hears it. A label shown on hover
         * is dismissed without moving the pointer or the focus, and the focus then often stands
         * outside the image, where a key bound to a marker never hears the press. A press that hid
         * a label is marked as handled, so a modal or a drawer around the image, which reads Escape
         * later, leaves it alone. A press with no label on screen is left to them: the next Escape
         * closes the modal.
         *
         * @param {KeyboardEvent} [event]
         */
        dismiss(event) {
            // An Escape that abandons an input method's conversion belongs to the input method.
            if (isComposing(event)) {
                return;
            }

            const shown = this._shownLabels();

            if (shown.length === 0) {
                return;
            }

            event?.preventDefault?.();
            this.quieted = [...this.quieted, ...shown];
        },

        loud(index) {
            if (this.isQuiet(index)) {
                this.quieted = this.quieted.filter((quiet) => quiet !== index);
            }
        },

        isQuiet(index) {
            return this.quieted.includes(index);
        },

        /**
         * The style of a marker's label: a label Escape hid goes by its opacity, so the marker keeps
         * the name the label gives it, and lets the pointer through to what lies under it. An object,
         * which Alpine sets property by property.
         */
        labelStyle(index) {
            return this.isQuiet(index) ? { opacity: 0, pointerEvents: 'none' } : {};
        },

        /**
         * The markers whose label is on screen, by the stylesheet's own conditions: on a visible
         * focus, and on hover where the device hovers. A label Escape hid already is not.
         */
        _shownLabels() {
            const root = this.$root;
            const markers = root && typeof root.querySelectorAll === 'function' ? [...root.querySelectorAll('[data-wk-hotspot]')] : [];
            const hovers = deviceHovers();

            return markers
                .filter((marker) => marker.matches(':focus-visible') || (hovers && marker.matches(':hover')))
                .map((marker) => Number(marker.getAttribute('data-wk-hotspot')))
                .filter((index) => ! this.isQuiet(index));
        },

        /**
         * Read the image's size once its file has loaded, and again on every load, so another file
         * in the same place is read as well. Read for every image, also one the server knew the size
         * of: an update can take that size away while the file stays, and loads it no second time.
         */
        _measureImage() {
            const root = this.$root;
            const image = root && typeof root.querySelector === 'function' ? root.querySelector('picture > img') : null;

            if (! image || typeof image.addEventListener !== 'function') {
                return;
            }

            const measure = () => {
                // Null-guard against a load that fires after destroy().
                if (! this._measuring) {
                    return;
                }

                // The drawn box first where a crop waits for the size: an SVG without a size of its
                // own reports 0, or a size the browser assumes for it, and is drawn in the ratio of
                // its view box. A box of 0 is an image that is not drawn, which leaves the size the
                // file reports. Elsewhere the file's size is all, and no layout is read for it.
                const waits = typeof image.closest === 'function' && image.closest('[data-wk-hotspots-measure]') !== null;
                const drawn = waits && typeof image.getBoundingClientRect === 'function' ? image.getBoundingClientRect() : null;
                const size = sizeOf(drawn?.width, drawn?.height) ?? sizeOf(image.naturalWidth, image.naturalHeight);

                if (size !== null) {
                    this.imageSize = size;
                }
            };

            this._measuring = { image, measure };
            image.addEventListener('load', measure);

            // A file that arrived before the start is read with the other components started in
            // this task, once it is done, so the page is laid out once for all of them.
            if (image.complete) {
                this._stopTheFirstMeasure = measureOnceStarted(measure);
            }
        },

        /** Scroll the strip sideways until the card of `index` is in view, when the strip shows. */
        _showCard(index) {
            const root = this.$root;
            const strip = root && typeof root.querySelector === 'function' ? root.querySelector('[data-wk-image-hotspots-strip]') : null;
            const card = strip ? strip.querySelector(`[data-wk-hotspot-card="${index}"]`) : null;

            // A strip the stylesheet hides has no box, and there is nothing to bring into view.
            if (! card || strip.clientWidth === 0 || typeof strip.scrollTo !== 'function') {
                return;
            }

            const stripBox = strip.getBoundingClientRect();
            const cardBox = card.getBoundingClientRect();

            if (cardBox.left >= stripBox.left && cardBox.right <= stripBox.right) {
                return;
            }

            // Physical coordinates and no clamp of our own, so the same arithmetic holds on a
            // right-to-left page, where `scrollLeft` runs from 0 into the negatives. The browser
            // holds `scrollTo()` to the strip's range on either side.
            const left = strip.scrollLeft + (cardBox.left - stripBox.left) - (strip.clientWidth - cardBox.width) / 2;

            strip.scrollTo({ left, behavior: scrollBehavior(! prefersReducedMotion()) });
        },
    };
}
