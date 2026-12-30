/**
 * WireKit Color Picker (popover mode) — a from-scratch HSV picker.
 *
 * State is held as HSV + alpha (the natural space for the saturation/value plane
 * and hue slider). The plane, sliders, and text field stay in sync; the chosen
 * value is mirrored into a hidden <input> (as the active format) for form submit
 * + wire:model. No third-party library — all conversions live in utils/color.js.
 */
import { hsvToRgb, rgbToHsv, rgbToHex, parseColor, formatColor } from '../utils/color.js';
import { asciiOfTypedText } from '../utils/typed-digits.js';
import { position } from '../utils/floating.js';
import { onFormReset } from '../utils/form-reset.js';
import { createFocusTrap } from '../utils/focus-trap.js';
import { withOpenAlias } from '../utils/open-alias.js';
import { watchModelEvents } from '../utils/model-events.js';
import { watchCurrent } from '../utils/watch-current.js';
import { controlIsDisabled, watchFieldsetDisabled } from '../utils/fieldset-disabled.js';
import { followPageModel, hasModelBinding, observeServerValue, ownValues, WK_SERVER_VALUE_ATTRIBUTE } from '../utils/server-value.js';
import { pressedTrigger } from '../utils/trigger-press.js';
import { keepLazyEntriesThroughRenders } from '../utils/lazy-entries.js';
import { buildLazyPanel, lazyPanelTemplate } from '../utils/lazy-panel.js';

/**
 * A hex value typed without its `#`, `B87334` as design tools and the system pickers copy one, with
 * the `#` put back; null for anything else. Only the text field reads a value so. A preset or a
 * stored recent is drawn into a `style`, where a bare hex is no color, and `parseColor()` refuses
 * it there as the server does.
 *
 * @param {unknown} value
 * @returns {?string}
 */
function withHash(value) {
    const text = typeof value === 'string' ? value.trim() : '';

    return /^(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(text) ? '#' + text : null;
}

const clamp = (n, min, max) => Math.min(max, Math.max(min, n));

/**
 * @param {Object} config
 * @param {string} [config.value]  the starting color; without it, the root's `data-wk-server-value`
 */
export default function wirekitColorPicker(config = {}) {
    // The colors this picker hands to its model, so the answer to one is not taken for a color
    // the server set (utils/server-value.js).
    const own = ownValues();

    return withOpenAlias({
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        _rect: null,

        /**
         * The alpha slider announces a whole percentage, not the 0–1 fraction it
         * stores. `Math` is unreachable from a directive under Alpine's CSP
         * build — the evaluator resolves names against the Alpine scope only —
         * so the rounding happens here.
         */
        alphaPercent() {
            return Math.round(this.a * 100);
        },

        isOpen: false,
        // Floating UI autoUpdate teardown handle — set in _anchor(), cleared when
        // the panel closes (the open $watch else-branch) and on destroy(). Keeps the
        // fixed panel anchored to the swatch on scroll/resize without leaking
        // listeners (every teardown path must call stop()).
        _stopAutoUpdate: null,
        // `change` and `blur` on the hidden field for `wire:model.change` and `wire:model.blur`,
        // which listen on that field alone (utils/model-events.js): `change` with every pick, and
        // `blur` when the reader leaves the picker and its panel. Released in destroy().
        _modelEvents: null,
        // Puts the starting color back when the form is reset (utils/form-reset.js). Released in
        // destroy().
        _stopFormReset: null,
        // The fieldsets around the picker, whose `disabled` locks it as it locks a native control
        // (utils/fieldset-disabled.js), released in destroy(). The panel is teleported out of
        // every fieldset, and its sliders are no native controls, so nothing in it would follow.
        fieldsetDisabled: false,
        _stopFieldsetWatch: null,
        // Focus trap over the teleported panel — created when the panel opens,
        // released in every close path (close / _closeFromTrap / destroy). The
        // panel carries role="dialog", so a trap plus a focus return to the
        // trigger is the contract, not a nicety.
        _trap: null,
        // Inline copy feedback: copy() flips one of these true for ~1.5s, so the
        // button swaps its icon to a checkmark and announces "Copied", or to a
        // warning and announces "Copy failed" — self-contained, unlike the
        // wirekit-toast dispatch which needs an external toast listener.
        copied: false,
        copyFailed: false,
        _copyTimer: null,
        h: 0,
        s: 100,
        v: 100,
        a: 1,
        // The color as it was last read, a typed or a starting value, with the HSV it was read as
        // (see _readAs()). Null until one is read and after a clear.
        _lastRead: null,
        // The color the page started with, or the one the server rendered last: what a form reset
        // returns to. Not in `x-data`, so that the expression stays the same for every color: a
        // Livewire morph that changed it would start the picker again and close an open panel
        // under a drag (utils/server-value.js).
        _startValue: config.value,
        // The value the picker stands for right now, the starting one or the last it handed to its
        // field, which a server value equal to it leaves alone.
        _shownValue: null,
        _stopServerValue: null,
        format: ['hex', 'rgb', 'hsl', 'oklch'].includes(config.format) ? config.format : 'hex',
        withAlpha: config.withAlpha !== false,
        // Opt-in "no color" affordance (popover mode only). `cleared` true means
        // the bound form value is empty; applying any color flips it back to
        // false via _sync(). Inert when withClear is false (button not rendered).
        withClear: config.withClear === true,
        cleared: false,
        // Opt-in escape hatch: on touch-primary devices, swap the popover
        // trigger for the platform's native color sheet (the non-popover
        // variant gets that for free via <input type="color">; the popover
        // variant otherwise always opens the custom panel, even on mobile).
        nativeOnMobile: config.nativeOnMobile === true,
        useNative: false,
        invalidInput: false,
        recents: [],
        _recentsKey: config.recentsKey || 'wk-color-picker-recents',
        // `with-recents="false"`: the picker keeps no recent colors and neither reads nor writes
        // the browser's storage. Left out, it keeps them, as the prop's default does.
        _withRecents: config.withRecents !== false,
        // The cleared readout, translated on the server. This file has no translator and
        // the string is spoken through an aria-live region, so it travels with the config.
        // The English fallback keeps a directly-constructed factory working.
        _noColorLabel: config.noColorLabel || 'No color',
        _copiedLabel: config.copiedLabel || 'Copied :value',
        _hexErrorLabel: config.hexErrorLabel || 'Not a valid color value. Example: :example',

        /**
         * The text of the hex field's error region.
         *
         * A getter rather than a template expression: the region has to be always present and
         * always referenced by `aria-describedby` — a description pointing at a `display:
         * none` element is ignored — so it is emptied rather than hidden, and the emptying is
         * a value rather than a `x-show`.
         *
         * The message gives an example the field reads: the last color it read, written in the
         * format the toggle shows, so the reader sees what a right value looks like (WCAG 3.3.3).
         * An unreadable value never reaches the color, so that is the value before the mistake.
         */
        get hexError() {
            return this.invalidInput ? this._hexErrorLabel.replace(':example', this.formattedValue) : '';
        },

        /**
         * Whether the picker takes no input now: disabled by its own attribute, by a fieldset
         * around it, or by a state Livewire set after the page loaded. Read from the hidden field,
         * which carries the picker's `disabled` and which a fieldset disables, at each change.
         */
        get locked() {
            return this.fieldsetDisabled || controlIsDisabled(this.$refs?.input);
        },

        /**
         * Refuse a change while the picker is locked, and close a panel still open: a locked
         * picker shows no panel that takes input, as its trigger opens none.
         */
        _refused() {
            if (! this.locked) {
                return false;
            }

            this._endDrag();
            this.close();

            return true;
        },
        _drag: null,
        _moveHandler: null,
        _upHandler: null,

        hasEyeDropper: typeof window !== 'undefined' && 'EyeDropper' in window,

        init() {
            // `$root` is checked rather than assumed, as a unit harness hands a bare stub.
            if (this._startValue === undefined && typeof this.$root?.getAttribute === 'function') {
                this._startValue = this.$root.getAttribute(WK_SERVER_VALUE_ATTRIBUTE) ?? undefined;
            }

            this._applyStart();
            // A picker without recents leaves the storage unread as well: the list under the key
            // may be another picker's, and a page that turns recents off may not touch the
            // browser's storage at all.
            if (this._withRecents) {
                this._loadRecents();
            }
            // Decide native-vs-popover once at mount. `(pointer: coarse)` is the
            // touch-primary discriminator (true on phones/tablets, false on
            // desktops — including desktops with a touchscreen but a mouse as
            // the primary pointer). Guarded so node-based logic tests and SSR
            // environments without matchMedia stay on the popover path.
            this.useNative = this.nativeOnMobile
                && typeof window !== 'undefined'
                && typeof window.matchMedia === 'function'
                && window.matchMedia('(pointer: coarse)').matches;
            // Do not sync on init: the hidden input already carries the developer's
            // exact value (server-rendered). Syncing here would re-write it as the
            // HSV-rounded value (±1 per channel), drifting an untouched form field.
            // We sync only once the user actually changes the color.

            // Anchor and focus the teleported panel whenever it opens (any trigger
            // path: swatch click, programmatic). The panel teleports to the overlay
            // root at the end of <body>, so it needs Floating UI to position it
            // relative to the swatch — and for
            // the same reason it needs the focus handling below: in the document it
            // sits last, so a reader who activated the swatch would otherwise tab
            // through the whole rest of the page to reach the sliders.
            // A render of the Livewire component around a lazy picker must neither remove the panel it
            // built nor keep a panel the server no longer draws.
            if (lazyPanelTemplate(this.$root)) {
                keepLazyEntriesThroughRenders();
            }

            watchCurrent(this, 'isOpen', (isOpen) => {
                if (isOpen) {
                    // An opening by markup writing `isOpen` still finds its panel, built before the tick
                    // below anchors it.
                    this.preparePanel();
                    this.$nextTick(() => this._openPanel());
                } else {
                    this._stopAutoUpdate?.();
                    this._stopAutoUpdate = null;
                }
            });

            this._modelEvents = watchModelEvents(this.$root, () => this.$refs?.input);
            this._stopFormReset = onFormReset(this.$root, () => this.$refs?.input, () => this._restore());

            // A color the server sets reaches the plane and the field, with the panel left as it
            // is. The one the picker shows needs nothing, and neither does the answer to a color of
            // the reader's: with `.live` the reader can be a drag further when it arrives, and
            // Livewire leaves its property alone then too.
            this._stopServerValue = observeServerValue(this.$root, (value) => {
                this._startValue = value;

                const answered = hasModelBinding(this.$refs?.input) && own.answers(value);

                if (answered || value === this._shownValue) {
                    return;
                }

                this._applyStart();
                this.invalidInput = false;

                if (this.$refs?.input) {
                    this.$refs.input.value = value;
                }
            });

            // A color an Alpine page's model writes into the field reaches the plane, as one the
            // server renders does (utils/server-value.js).
            this.$nextTick?.(() => followPageModel(this, this.$refs?.input, (value) => {
                if (typeof value !== 'string' || value === '' || value === this._shownValue) {
                    return;
                }

                this._startValue = value;
                this._applyStart();
                this.invalidInput = false;
            }));

            // A page locks a section for a moment as well, `wire:loading.attr="disabled"` on a
            // fieldset for the length of a request. A panel open at that moment closes.
            this._stopFieldsetWatch = watchFieldsetDisabled(this.$root, (disabled) => {
                this.fieldsetDisabled = disabled;

                if (disabled) {
                    this._endDrag();
                    this.close();
                }
            });
        },

        /** The state of the color the page started with: its HSV and alpha, and whether it is none. */
        _applyStart() {
            this.h = 0;
            this.s = 100;
            this.v = 100;
            this.a = 1;
            this._lastRead = null;

            const parsed = parseColor(this._startValue || '#000000');
            if (parsed) {
                this._readAs(parsed);
            }
            // withClear + an empty initial value starts in the cleared ("no
            // color") state instead of defaulting the HSV plane to red.
            this.cleared = this.withClear && !this._startValue;
            this._shownValue = this._startValue == null ? '' : String(this._startValue);
        },

        /**
         * Back to the starting color after a form reset.
         *
         * The hidden field takes the developer's exact value again, not the HSV-rounded one, for
         * the reason init() does not sync. The native sheet of a touch device is a native field,
         * which the reset put back to its own default; it shows the color again. Silent, as the
         * reset changes a native field without an event.
         */
        _restore() {
            this._applyStart();
            this.invalidInput = false;

            if (this.$refs?.input) {
                this.$refs.input.value = this._startValue == null ? '' : String(this._startValue);
            }

            const native = this.useNative && typeof this.$root?.querySelector === 'function'
                ? this.$root.querySelector('input[type="color"]')
                : null;

            if (native) {
                native.value = this.hex;
            }
        },

        destroy() {
            this._modelEvents?.dispose();
            this._modelEvents = null;
            this._stopFormReset?.();
            this._stopFormReset = null;
            this._stopServerValue?.();
            this._stopServerValue = null;
            this._stopFieldsetWatch?.();
            this._stopFieldsetWatch = null;
            this._endDrag();
            this._stopAutoUpdate?.();
            this._stopAutoUpdate = null;
            // The copy confirmation runs for 1.5s after the click, which is long
            // enough for a Livewire morph to take this element away underneath it.
            // The callback only clears a flag today, so the write lands on a torn
            // down scope and nothing visible happens — but a timer that outlives
            // its component is the null-callback class whatever it writes, and the
            // next edit to that callback is the one that turns it into an error.
            clearTimeout(this._copyTimer);
            this._copyTimer = null;
            // returnFocus false: the element is going away, and the trigger it
            // would hand focus back to is going away with it.
            this._trap?.deactivate({ returnFocus: false });
            this._trap = null;
        },

        // ── Open / close ──────────────────────────────────────────────

        /**
         * Build the panel of a lazy picker before it is needed, on the pointer or the focus on the
         * picker and as it opens. A picker that is not lazy, or is built, is left alone.
         */
        preparePanel() {
            buildLazyPanel(lazyPanelTemplate(this.$root));
        },

        /**
         * Trigger toggle. Closing goes through close() so focus is handed back.
         *
         * Not called `toggle`: this component can sit inside the optimistic layer, which
         * declares `toggle()` as part of its own contract, and the two then share one
         * merged Alpine scope. Today this one wins inside its own markup and the layer
         * never calls the name itself, so nothing misfires — a guarantee that holds only
         * until either side moves.
         */
        togglePanel() {
            if (this.isOpen) {
                this.close();

                return;
            }

            // A locked picker opens nothing, as its trigger does not once a fieldset disables it.
            if (this.locked) {
                return;
            }

            this.preparePanel();
            this.isOpen = true;
        },

        /**
         * Position the panel and take focus into it.
         *
         * Runs from the `open` watcher rather than from the trigger handler, so a
         * programmatic `open = true` gets the same treatment as a click.
         */
        async _openPanel() {
            if (! this.isOpen) {
                return;
            }

            await this._anchor();

            // Closed while the panel was being placed: `close()` found no trap to release
            // then, so one armed now would hold a hidden panel.
            //
            // And one trap at a time. An opening that began after this one can have armed the
            // panel first; that trap is kept rather than released, because releasing it runs
            // its `onDeactivate`, which is the close path, and would shut the picker it holds.
            if (! this.isOpen || this._trap) {
                return;
            }

            const panel = this.$refs.panel;
            if (! panel) {
                return;
            }

            this._trap = createFocusTrap(panel, {
                escapeDeactivates: true,
                onDeactivate: () => this._closeFromTrap(),
                // Let a click on the trigger (and on anything else outside) through:
                // the trigger's own toggle and the panel's click.outside handler are
                // what close the panel, and a trap that swallowed those would leave
                // the reader with a panel that only Escape can dismiss.
                allowOutsideClick: true,
                // The saturation/value plane, not the panel wrapper: it is the first
                // control and it announces itself, while the wrapper is a plain div
                // that would be a stop saying nothing.
                initialFocus: () => this.$refs.plane ?? panel,
                // Where focus goes when the trap lets go, named explicitly. The trap
                // otherwise returns focus to whatever held it at activation, and the
                // panel is teleported out of this subtree, so focus would land on
                // <body>, which drops a keyboard reader back to the top of the page
                // (WCAG 2.4.3).
                setReturnFocus: () => this.$refs.trigger ?? false,
            });
            this._trap.activate();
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

        /**
         * Close the panel and hand focus back to the swatch.
         *
         * Reached from the trigger toggle, from the panel's click.outside, and from
         * the window-level Escape handler in the template.
         */
        close() {
            if (! this.isOpen) {
                return;
            }

            // Was the reader inside the panel? Asked before anything hides, because
            // it decides whether focus is ours to move at all. Programmatic closes
            // and closes that arrive while focus sits elsewhere leave it alone —
            // taking focus from somebody who never had it in the panel would be a
            // jump they did not ask for.
            const panel = this.$refs.panel;
            const hadFocus = panel ? panel.contains(document.activeElement) : false;

            // Release the trap before moving focus and before the hide. While a trap
            // is active it pulls any outside focus straight back in, so a focus()
            // call made first would simply bounce; and hiding the subtree that holds
            // focus makes the browser drop it on <body>, after which our call would
            // have accomplished nothing.
            if (this._trap) {
                this._trap.deactivate({ returnFocus: hadFocus });
                this._trap = null;
            } else if (hadFocus) {
                this.$refs.trigger?.focus({ preventScroll: true });
            }

            this.isOpen = false;
            this._stopAutoUpdate?.();
            this._stopAutoUpdate = null;
        },

        /**
         * Close triggered by the trap deactivating itself (Escape).
         *
         * Deliberately does not call deactivate() again — this runs from inside it.
         * The focus return is the trap's own, through `setReturnFocus` above.
         */
        _closeFromTrap() {
            if (! this.isOpen) {
                return;
            }

            this._trap = null;
            this.isOpen = false;
            this._stopAutoUpdate?.();
            this._stopAutoUpdate = null;
        },

        // Position the teleported (fixed) panel below the swatch with the
        // house-standard popover gap (offset 8) and escape any clipping/stacking
        // ancestor — same separation as every other WireKit popover, so the panel
        // reads as a positioned surface, not a flush extension of the swatch.
        // The shift along the swatch keeps the 18rem panel on-screen on narrow
        // viewports and when the swatch is near the right edge. There is no shift
        // across it: below the swatch that axis is the vertical one, and a shift
        // there would lift the panel over the swatch that shows the value.
        async _anchor() {
            if (this.$refs.trigger && this.$refs.panel) {
                this._stopAutoUpdate?.();
                const { stop } = await position(this.$refs.trigger, this.$refs.panel, {
                    // Capped to the room on its side of the swatch on a short viewport and scrolled
                    // inside, so a phone held sideways or a page zoomed to 400% keeps every entry
                    // reachable (WCAG 1.4.10).
                    fitViewport: true,
                    placement: 'bottom-start',
                    offset: 8,
                    // Follow the swatch on scroll/resize; torn down on close/destroy.
                    autoReposition: true,
                    // A framework update patches the teleported panel against its template, whose
                    // `style` carries none of what this call writes: the placement is gone while the
                    // panel stays open, with its box unchanged, so `autoReposition`, which watches
                    // boxes, sees nothing. This watches the attribute that is actually removed.
                    repairErasure: true,
                });

                // The placement can wait frames for the panel to get a box, and the picker can
                // close meanwhile: its observer would then follow a hidden panel.
                if (! this.isOpen) {
                    stop();

                    return;
                }

                // One observer at a time: an opening that began after this one may have
                // stored its own first.
                this._stopAutoUpdate?.();
                this._stopAutoUpdate = stop;
            }
        },

        // ── Derived values ────────────────────────────────────────────

        get rgb() {
            const read = this._lastRead;

            if (read && read.h === this.h && read.s === this.s && read.v === this.v) {
                return read.rgb;
            }

            return hsvToRgb({ h: this.h, s: this.s, v: this.v });
        },

        get hex() {
            return rgbToHex(this.rgb);
        },

        get cssColor() {
            const { r, g, b } = this.rgb;

            return `rgba(${r}, ${g}, ${b}, ${this.a})`;
        },

        get hueCss() {
            const { r, g, b } = hsvToRgb({ h: this.h, s: 100, v: 100 });

            return `rgb(${r}, ${g}, ${b})`;
        },

        /** Neither a copy nor a failed one is being shown: the button shows its own glyph. */
        get copyIdle() {
            return ! this.copied && ! this.copyFailed;
        },

        get formattedValue() {
            return formatColor({ ...this.rgb, a: this.a }, this.format, this.withAlpha);
        },

        // Readout text. The cleared ("no color") state overrides the formatted
        // value; withClear off keeps cleared false, so this always returns the
        // formatted value.
        get displayValue() {
            return this.cleared ? this._noColorLabel : this.formattedValue;
        },

        // Popover value-field text. Like displayValue but blank (not "No color")
        // while cleared, so the editable field shows its placeholder rather than a
        // stale color. withClear off keeps cleared false → always formattedValue.
        get popoverValue() {
            return this.cleared ? '' : this.formattedValue;
        },

        // Marker positions as percentages for inline style binding.
        get planeLeft() { return `${this.s}%`; },
        get planeTop() { return `${100 - this.v}%`; },
        get hueLeft() { return `${(this.h / 360) * 100}%`; },
        get alphaLeft() { return `${this.a * 100}%`; },

        /**
         * The styles, built here rather than in the template.
         *
         * A template literal is one of the forms Alpine's CSP build cannot
         * parse, and this component is nothing but positioned gradients — so
         * under a strict Content-Security-Policy the picker rendered with every
         * marker stacked at the origin and no gradient at all.
         *
         * The getters above already produced the individual values; these only
         * assemble them, which is why they sit next to each other. An object, so Alpine sets it property by property through the element's `style`: a string
         * it writes with `setAttribute()`, which takes every other inline style with it and which a
         * `style-src` without `'unsafe-inline'` refuses.
         */
        get swatchStyle() { return { backgroundColor: this.cssColor }; },
        get planeStyle() { return { backgroundColor: this.hueCss }; },
        get planeMarkerStyle() {
            return { left: this.planeLeft, top: this.planeTop, backgroundColor: this.hex };
        },
        get hueMarkerStyle() { return { left: this.hueLeft }; },
        get alphaTrackStyle() { return { background: `linear-gradient(to right, transparent, ${this.hex})` }; },
        get alphaMarkerStyle() { return { left: this.alphaLeft }; },
        recentStyle(recent) { return { backgroundColor: recent }; },

        // ── Pointer drag (plane + sliders) ────────────────────────────

        startPlane(e) { this._startDrag('plane', e); },
        startHue(e) { this._startDrag('hue', e); },
        startAlpha(e) { this._startDrag('alpha', e); },

        _startDrag(which, e) {
            if (this._refused()) {
                return;
            }

            // The gesture starts here, at pointerdown — not at the pointerup that
            // commits it. `_apply` below already moves the color, and every frame
            // in between moves it again, so a baseline taken at commit time would
            // be the value being handed over.
            this._markGesture();
            this._drag = which;
            // Cache the target's rect once per drag — the element is stationary while
            // dragging, so re-reading getBoundingClientRect on every pointermove (a hot
            // path) would force a needless layout read per frame.
            this._rect = this.$refs[which].getBoundingClientRect();
            this._apply(e);
            this._moveHandler = (ev) => this._apply(ev);
            this._upHandler = () => this._endDrag();
            // passive: the handler only reads pointer coords + updates state (no
            // preventDefault); touch-scroll is stopped via the plane's `touch-none`.
            document.addEventListener('pointermove', this._moveHandler, { passive: true });
            document.addEventListener('pointerup', this._upHandler);
            // pointercancel ends a drag too, and no pointerup follows it — the
            // browser fires it when it takes the pointer away (a touch that
            // becomes a scroll, a system gesture). Without this the move handler
            // stays on document for the life of the page, recomputing a value
            // for a drag the user finished long ago, with text selection still
            // disabled from the drag start.
            document.addEventListener('pointercancel', this._upHandler);
            // Stop text selection during the drag.
            document.body.style.userSelect = 'none';
        },

        _endDrag() {
            if (this._moveHandler) {
                document.removeEventListener('pointermove', this._moveHandler);
                document.removeEventListener('pointerup', this._upHandler);
                document.removeEventListener('pointercancel', this._upHandler);
                this._moveHandler = null;
                this._upHandler = null;
            }
            if (this._drag) {
                document.body.style.userSelect = '';
                this._drag = null;
                this._commitRecent();
            }
        },

        _apply(e) {
            // Locked mid-drag, the color stays where the lock found it.
            if (this._refused()) {
                return;
            }

            const rect = this._rect;
            if (this._drag === 'plane') {
                this.s = Math.round(clamp((e.clientX - rect.left) / rect.width, 0, 1) * 100);
                this.v = Math.round((1 - clamp((e.clientY - rect.top) / rect.height, 0, 1)) * 100);
            } else if (this._drag === 'hue') {
                this.h = Math.round(clamp((e.clientX - rect.left) / rect.width, 0, 1) * 360);
            } else if (this._drag === 'alpha') {
                this.a = +clamp((e.clientX - rect.left) / rect.width, 0, 1).toFixed(2);
            }
            this._sync(false);
        },

        // ── Keyboard on plane / sliders (WAI-ARIA slider keys) ────────

        nudgePlane(dx, dy) {
            if (this._refused()) {
                return;
            }

            this.s = clamp(this.s + dx, 0, 100);
            this.v = clamp(this.v + dy, 0, 100);
            this._sync();
        },
        /**
         * Home / End on the saturation-brightness plane.
         *
         * The hue and opacity sliders have had these since they were written — the comment
         * below says why, and it applies here identically: the plane announces `role="slider"`,
         * and a reader who follows that pattern and gets no response has been told something
         * untrue. It was the one of the three without them.
         *
         * They move the saturation axis and leave brightness alone. A plane has two ranges and
         * one Home key, so it has to pick: saturation is the axis the left and right arrows
         * already drive, and jumping both at once would move the color somewhere the reader
         * did not ask for.
         */
        planeHome() { if (this._refused()) { return; } this.s = 0; this._sync(); },
        planeEnd() { if (this._refused()) { return; } this.s = 100; this._sync(); },

        nudgeHue(d) { if (this._refused()) { return; } this.h = clamp(this.h + d, 0, 360); this._sync(); },
        nudgeAlpha(d) { if (this._refused()) { return; } this.a = +clamp(this.a + d, 0, 1).toFixed(2); this._sync(); },

        // Home / End on a slider jump to the ends of its range — part of the
        // pattern the `role="slider"` on these strips announces, so a reader who
        // follows it and gets no response has been told something untrue. They
        // live here rather than as an inline `h = 0; _sync()`: that is two
        // statements, and Alpine's CSP build parses one expression per binding.
        setHue(v) { if (this._refused()) { return; } this.h = clamp(v, 0, 360); this._sync(); },
        setAlpha(v) { if (this._refused()) { return; } this.a = +clamp(v, 0, 1).toFixed(2); this._sync(); },

        // ── Text field + format toggle ────────────────────────────────

        onInput(value) {
            if (this._refused()) {
                return;
            }

            // A color an input method writes in full width reads as its ASCII form
            // (utils/typed-digits.js).
            const typed = asciiOfTypedText(value);
            const parsed = parseColor(withHash(typed) ?? typed);
            if (!parsed) {
                this.invalidInput = true;

                return;
            }
            this.invalidInput = false;
            this._readAs(parsed);
            this._sync(false);
        },

        /**
         * Take a parsed color as the state.
         *
         * The plane and the hue strip hold HSV in whole numbers, which reach about one in eight of
         * the colors a hex value can name: `#b87334` read as HSV comes back as `#b87333`. So the
         * color is also kept as it was read, and stands for as long as the state is the HSV it was
         * read as. A move on the plane or the hue strip changes that state, and the HSV speaks.
         */
        _readAs(parsed) {
            const hsv = rgbToHsv(parsed);
            this.h = hsv.h;
            this.s = hsv.s;
            this.v = hsv.v;
            this.a = parsed.a ?? 1;
            this._lastRead = { h: hsv.h, s: hsv.s, v: hsv.v, rgb: { r: parsed.r, g: parsed.g, b: parsed.b } };
        },

        cycleFormat() {
            const order = ['hex', 'rgb', 'hsl', 'oklch'];
            this.format = order[(order.indexOf(this.format) + 1) % order.length];
            this._sync(false);
        },

        // ── Actions ───────────────────────────────────────────────────

        async eyedropper() {
            if (!this.hasEyeDropper || this._refused()) { return; }
            try {
                const result = await new window.EyeDropper().open();
                this.onInput(result.sRGBHex);
                this._commitRecent();
            } catch {
                // user canceled — no-op
            }
        },

        async copy() {
            // navigator.clipboard is absent outside a secure context, and writeText
            // rejects when the permission is denied. Either way the button says so,
            // as the clipboard button and the code block do, rather than doing
            // nothing a reader can see or hear.
            if (typeof navigator === 'undefined' || ! navigator.clipboard || ! navigator.clipboard.writeText) {
                this._showCopyResult(false);

                return;
            }

            try {
                await navigator.clipboard.writeText(this.formattedValue);
            } catch {
                this._showCopyResult(false);

                return;
            }

            // Inline confirmation (button icon → checkmark + sr-only announce),
            // self-contained so it works without any external listener. The
            // wirekit-toast dispatch stays as a bonus for apps that show toasts.
            this._showCopyResult(true);
            // Not `'Copied ' + value`: concatenation freezes the word order to English,
            // and several locales put the value first. The template comes from the server
            // with a `:value` placeholder the locale can move.
            this.$dispatch('wirekit-toast', { message: this._copiedLabel.replace(':value', this.formattedValue), variant: 'success' });
        },

        /** Show the result of a copy for 1.5s: the checkmark, or the warning when it failed. */
        _showCopyResult(succeeded) {
            this.copied = succeeded;
            this.copyFailed = ! succeeded;
            clearTimeout(this._copyTimer);
            this._copyTimer = setTimeout(() => {
                this.copied = false;
                this.copyFailed = false;
            }, 1500);
        },

        pickColor(value) {
            if (this._refused()) {
                return;
            }

            this.onInput(value);
            this._commitRecent();
        },

        // Clear to "no color": empty the bound form value + dispatch input/change
        // so wire:model picks up the empty string, and reset the picker apparatus
        // to its neutral default so the popover stops displaying the just-cleared
        // color — the plane marker, hue, and value field all reset (matching a
        // fresh empty `withClear` picker). The next applied color un-clears via
        // _sync(). Popover mode only — see the Blade @props note.
        clear() {
            if (this._refused()) {
                return;
            }

            this.cleared = true;
            this.h = 0;
            this.s = 0;
            this.v = 0;
            this.a = 1;
            this._lastRead = null;
            this._shownValue = '';
            own.note('');
            if (this.$refs.input) {
                this.$refs.input.value = '';
                this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
                this._fieldChanged();
            }
        },

        /**
         * Fire `change` on the hidden field, through the model events once they are armed, so
         * that leaving the picker afterwards does not fire it a second time.
         */
        _fieldChanged() {
            if (this._modelEvents) {
                this._modelEvents.commit();

                return;
            }

            this.$refs.input?.dispatchEvent(new Event('change', { bubbles: true }));
        },

        // ── Sync + recents ────────────────────────────────────────────

        _sync(commitRecent = true) {
            // Applying any color leaves the cleared ("no color") state.
            this.cleared = false;
            this._shownValue = this.formattedValue;
            own.note(this._shownValue);
            if (this.$refs.input) {
                this.$refs.input.value = this._shownValue;
                this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
                this._fieldChanged();
            }
            if (commitRecent) {
                this._commitRecent();
            }
        },

        /**
         * The commit boundary, and this method already was one before any of
         * this existed. It is called from exactly the four places where a color is
         * settled rather than moving: the end of a drag, the eyedropper, a swatch
         * or recent, and `_sync(true)` for a typed value or an arrow-key nudge.
         * That is also why a color lands in "recents" here and nowhere else.
         *
         * `_sync(false)` runs for every frame of a drag and deliberately does not
         * reach this. So the boundary is an event the component already knew about
         * — never a timer, and nothing new had to be invented to find it.
         */
        _commitRecent() {
            // A picker without recents still commits: the value reaches the layer and the
            // server through `_commit()` either way, only the list and its key are left out.
            if (this._withRecents) {
                const hex = this.hex;
                this.recents = [hex, ...this.recents.filter((c) => c !== hex)].slice(0, 8);
                try {
                    window.localStorage.setItem(this._recentsKey, JSON.stringify(this.recents));
                } catch {
                    // storage blocked / full — ignore
                }
            }
            this._commit();
        },

        /**
         * Mark the start of a gesture, so the layer's rollback baseline is the
         * color from before the drag rather than the one the drag produced.
         *
         * `failure: 'keep'` was very nearly the argument for leaving this out —
         * a refused save never rolls back, so why hold a baseline at all? Because
         * `keep` covers only the SERVER's refusal. A canceled request still
         * restores, and canceling is exactly what a second drag started during
         * the first one's round trip does. Without a mark, that restore writes
         * back the value the drag itself produced: the plane marker stays put and
         * the cancellation is invisible.
         *
         * Looked up rather than assumed, like `run` below: without a layer this
         * component behaves as a plain field.
         */
        _markGesture() {
            if (typeof this.mark === 'function') {
                this.mark();
            }
        },

        /**
         * Hand the settled color to the optimistic layer, if one wraps this.
         *
         * `run` is looked up rather than assumed: without a layer this component
         * behaves as a plain field — the property the
         * whole opt-in shape rests on.
         */
        _commit() {
            if (typeof this.run === 'function') {
                this.run(this.formattedValue);
            }
        },

        _loadRecents() {
            try {
                const raw = window.localStorage.getItem(this._recentsKey);
                const parsed = raw ? JSON.parse(raw) : [];
                // Coerce to an array: a corrupted write, a key collision, or another
                // script could leave a non-array value here, which would crash
                // _commitRecent (`.filter`) and the x-for that iterates recents.
                // And keep only colors: each entry is written into a swatch's `style`,
                // where a string that carries more than a color would style the swatch.
                this.recents = Array.isArray(parsed)
                    ? parsed.filter((entry) => parseColor(entry) !== null).slice(0, 8)
                    : [];
            } catch {
                this.recents = [];
            }
        },
    });
}
