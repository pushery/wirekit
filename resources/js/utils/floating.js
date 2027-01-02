/**
 * Floating UI wrapper for WireKit overlay positioning.
 *
 * Provides a simplified API around @floating-ui/dom for dropdown and tooltip
 * positioning with automatic flip and shift middleware.
 */
import { computePosition, autoUpdate, flip, shift, limitShift, size, offset as offsetMiddleware } from '@floating-ui/dom';
import { FOCUSABLE } from './first-control.js';
import { isRightToLeft } from './inline-direction.js';

/**
 * Is focus already inside `container`?
 *
 * Every overlay that places focus after awaiting `position()` needs this answer first. The panel
 * is visible and operable from the frame Alpine reveals it, and positioning resolves later, so a
 * reader who moves into the panel in between, with the keyboard, a screen reader or a script,
 * would otherwise have focus taken back to wherever the component meant to put it.
 *
 * Guarded rather than assumed: a unit harness does not have to provide `document`, and a panel
 * that is gone by the time a promise resolves is no reason to throw.
 *
 * @param {Element|null|undefined} container
 * @returns {boolean}
 */
export function focusIsWithin(container) {
    const active = typeof document !== 'undefined' ? document.activeElement : null;

    if (! container || ! active || typeof container.contains !== 'function') {
        return false;
    }

    return container.contains(active);
}

/**
 * The element a panel is placed against when its trigger is a wrapper around what the developer
 * wrote.
 *
 * `tooltip`, `popover` and `dropdown` hold their trigger in a wrapper inside a root that is
 * `relative inline-block`. In a flex or grid container that stretches its items, as `stack` does
 * by default, that root becomes a block as wide as the container, and the wrapper with it, while
 * the button inside keeps its own width. A panel centered on the wrapper then stands in the middle
 * of the row, away from the button, and one aligned to the end stands at the row's far edge.
 *
 * The panel is placed against what the reader sees instead: the first rendered control inside the
 * wrapper, else the one rendered element it holds. A wrapper with neither, such as a tooltip around
 * plain text whose wrapper takes the focus itself, keeps the wrapper. A disabled control counts,
 * since a tooltip on a disabled button says why it is disabled. `hover-card` places against its
 * control for the same reason.
 *
 * @param {Element|null|undefined} wrapper
 * @returns {Element|null|undefined}
 */
export function placementReference(wrapper) {
    if (! wrapper || typeof wrapper.querySelectorAll !== 'function') {
        return wrapper;
    }

    const rendered = (el) => el.getClientRects().length > 0;
    const control = [...wrapper.querySelectorAll(FOCUSABLE)].find(rendered);

    if (control) {
        return control;
    }

    const children = [...wrapper.children].filter(rendered);

    return children.length === 1 ? children[0] : wrapper;
}

/**
 * Lift a panel above the dialog its trigger stands in.
 *
 * Every panel teleports into the one overlay root, where it stacks against the modals and drawers
 * that live there too by z-index alone: a dropdown at `--z-wk-dropdown` and a tooltip at
 * `--z-wk-tooltip` sit below a dialog at `--z-wk-modal`. For a panel of the page that is right. For
 * one opened from inside the dialog it is not: the dialog's own layer would cover it, and a click on
 * a dropdown entry would land on that layer, which closes the dialog.
 *
 * So the panel is lifted just above the highest positioned ancestor of its trigger that stands at
 * dialog level or above, a tooltip one step higher than the rest, so that inside a dialog the two
 * keep the order they have on the page. A panel of the page finds no such ancestor and keeps its
 * own layer; a panel opened from a panel that was lifted is lifted above that one in turn.
 *
 * `position()` calls it before the first placement, and `erasureRepair()` again when it puts an
 * erased placement back.
 *
 * @param {HTMLElement} reference
 * @param {HTMLElement} floating
 */
export function liftAboveTriggerDialog(reference, floating) {
    if (! reference || ! floating || typeof getComputedStyle !== 'function') {
        return;
    }

    // The panel's own layer, from its classes: a previous lift is cleared before it is read.
    floating.style.zIndex = '';

    const tokens = getComputedStyle(document.documentElement);
    const dialogLevel = parseInt(tokens.getPropertyValue('--z-wk-modal'), 10);
    const tooltipLevel = parseInt(tokens.getPropertyValue('--z-wk-tooltip'), 10);
    const own = parseInt(getComputedStyle(floating).zIndex, 10);

    if (! Number.isFinite(dialogLevel)) {
        return;
    }

    let layer = null;

    for (let el = reference.parentElement; el && el !== document.body; el = el.parentElement) {
        const style = getComputedStyle(el);
        const z = parseInt(style.zIndex, 10);

        if (style.position !== 'static' && Number.isFinite(z) && z >= dialogLevel && (layer === null || z > layer)) {
            layer = z;
        }
    }

    if (layer === null) {
        return;
    }

    const step = Number.isFinite(own) && Number.isFinite(tooltipLevel) && own >= tooltipLevel ? 2 : 1;
    floating.style.zIndex = String(layer + step);
}

/**
 * A placement as Floating UI takes it. `start` and `end` name the sides of the line and follow
 * the page at the reference: `end` is the right on a page that reads from the left and the left
 * on one that reads from the right. Every other word passes through as it is.
 *
 * @param {string} placement - e.g. 'end' or 'end-start'
 * @param {?Element} reference - the element whose direction decides
 * @returns {string}
 */
export function physicalPlacement(placement, reference) {
    const [side, ...alignment] = String(placement).split('-');

    if (side !== 'start' && side !== 'end') {
        return placement;
    }

    const physical = (side === 'end') !== isRightToLeft(reference) ? 'right' : 'left';

    return [physical, ...alignment].join('-');
}

/**
 * Is a placement beside its reference rather than above or below it?
 *
 * The axes of `shift` turn with it: beside the reference the main axis is the vertical one and the
 * cross axis the horizontal one, above or below it the other way round.
 *
 * @param {string} placement - Floating UI placement (e.g. 'right-start')
 * @returns {boolean}
 */
export function isSideways(placement) {
    return ['left', 'right', 'start', 'end'].includes(String(placement).split('-')[0]);
}

/**
 * The middleware `position()` places a panel with, without the writes around it.
 *
 * Built apart from `position()` so the geometry can be computed against a stand-in platform: the
 * unit harness proves where a panel lands without a DOM. The options are `position()`'s, and
 * `mayWrite`, which the size pass asks before it writes the height cap and the widths.
 *
 * @param {Object} options
 * @returns {Array<Object>}
 */
export function placementMiddleware({
    placement = 'bottom-start',
    offset = 8,
    crossAxisShift = false,
    fitViewport = false,
    minHeight = 48,
    matchReferenceWidth = false,
    minReferenceWidth = false,
    mayWrite = () => true,
} = {}) {
    // Whether the panel also shifts across the placement, decided for the placement `flip` chose
    // rather than the one asked for: a sideways panel that turned below its trigger is no longer
    // sideways.
    const across = (current) => crossAxisShift === true || (crossAxisShift === 'sideways' && isSideways(current));

    const middleware = [
        offsetMiddleware(offset),
        // A panel placed beside its reference that fits on neither side turns to the other axis
        // and opens below or above it, where the main axis keeps it inside the viewport and
        // `fitViewport` caps its height. Without this `flip` tries the opposite side only, and then
        // keeps the side that overflows less: a 288px card beside a trigger on a 375px phone stood
        // partly outside the window, where neither a scroll nor the focus brings it back. Above or
        // below a reference the other axis is not offered; a panel there is capped instead.
        flip(isSideways(placement) ? { padding: 8, fallbackAxisSideDirection: 'end' } : { padding: 8 }),
        // Without a cross-axis shift and its limiter this is the plain `shift({ padding: 8 })`
        // that the callers without `crossAxisShift` get.
        shift((state) => ({
            crossAxis: across(state.placement),
            limiter: across(state.placement) ? limitShift() : undefined,
            padding: 8,
        })),
    ];

    if (fitViewport || matchReferenceWidth || minReferenceWidth) {
        // After flip on purpose: `availableHeight` describes the placement that
        // was actually chosen. Computed before the flip it would report the room
        // on the side floating-ui just rejected, and the cap would be wrong in
        // exactly the situation the cap exists for.
        middleware.push(size({
            padding: 8,
            apply({ availableHeight, availableWidth, rects, elements }) {
                if (! mayWrite()) {
                    return;
                }

                if (fitViewport) {
                    elements.floating.style.maxHeight = `${Math.max(availableHeight, minHeight)}px`;
                }

                if (matchReferenceWidth) {
                    elements.floating.style.width = `${rects.reference.width}px`;
                } else if (minReferenceWidth) {
                    elements.floating.style.minWidth = `${rects.reference.width}px`;
                    elements.floating.style.maxWidth = `${Math.max(availableWidth, rects.reference.width)}px`;
                }
            },
        }));
    }

    return middleware;
}

/**
 * Run `place` again one frame after the window or its visual viewport is resized, until the
 * returned teardown is called.
 *
 * The cap is measured against the visual viewport, whose height floating-ui reads as the
 * viewport's, and the visual viewport changes size without the window: a pinch zoom, the
 * on-screen keyboard of a phone. So both are followed, as floating-ui's own `autoUpdate` follows
 * both, and a resize of each in the same frame places the panel once.
 *
 * The frame is the one `position()` defers autoUpdate's recompute to, and the teardown cancels it,
 * so a panel closed between the resize and the frame is not placed after it is gone.
 *
 * @param {() => unknown} place
 * @returns {(() => void)|null} the teardown, or null where there is no window to listen to
 */
function followWindowSize(place) {
    if (typeof window === 'undefined' || typeof window.addEventListener !== 'function' || typeof requestAnimationFrame !== 'function') {
        return null;
    }

    let queued = 0;

    const onResize = () => {
        if (queued) {
            return;
        }

        queued = requestAnimationFrame(() => {
            queued = 0;
            place();
        });
    };

    const targets = [window, window.visualViewport].filter((target) => target && typeof target.addEventListener === 'function');

    for (const target of targets) {
        target.addEventListener('resize', onResize, { passive: true });
    }

    return () => {
        for (const target of targets) {
            target.removeEventListener('resize', onResize);
        }

        if (queued) {
            cancelAnimationFrame(queued);
            queued = 0;
        }
    };
}

/**
 * The callback of the observer `repairErasure` sets on a placed panel's `style`. It puts back what a
 * render took: the layer above the dialog the trigger stands in, what the caller writes besides the
 * placement, and the placement itself. Where the trigger stands in no dialog, the panel keeps the
 * `z-index` the render left on it, such as one of the caller's own in the panel's template.
 *
 * It acts only while `top` is empty and while no repair of its own is running. `top` alone ends a
 * repair that has placed the panel, but not one that is still placing it: `place` writes `top` after
 * an `await`, and the layer and the caller's styles are written before it. Each of those writes calls
 * the observer again while `top` is still empty, so without the second condition every such call
 * would start another repair until the first had placed the panel. Once the caller has stopped the
 * placement, or the reference has left the page, a repair writes nothing more.
 *
 * Built apart from `position()`, so it runs against stand-in objects, without a DOM.
 *
 * @param {HTMLElement} reference
 * @param {HTMLElement} floating
 * @param {Object} steps
 * @param {function(function(): boolean): Promise<unknown>} steps.place - places the panel, and asks
 *   the predicate it is given before it writes
 * @param {?function(HTMLElement): void} [steps.restore] - what the caller writes besides the placement
 * @param {function(): boolean} [steps.stopped] - whether the caller has stopped the placement
 * @param {function(HTMLElement, HTMLElement): void} [steps.lift] - writes the layer, and leaves
 *   `z-index` empty where there is none to write
 * @returns {function(): (Promise<unknown>|undefined)} the observer's callback, which hands back the
 *   placement of the repair it started
 */
export function erasureRepair(reference, floating, { place, restore = null, stopped = () => false, lift = liftAboveTriggerDialog }) {
    let running = false;
    const mayWrite = () => ! stopped() && reference?.isConnected !== false;

    // `lift` empties the panel's `z-index` before it looks for a dialog, so where it finds none,
    // what was there goes back.
    const raise = () => {
        const left = floating.style.zIndex;
        lift(reference, floating);

        if (floating.style.zIndex === '') {
            floating.style.zIndex = left;
        }
    };

    return () => {
        if (running || floating.style.top !== '' || ! mayWrite()) {
            return undefined;
        }

        running = true;
        raise();
        restore?.(floating);

        // The layer as this repair leaves it. A render that comes while the placement is waited for
        // takes it again, and the call that render makes is turned away above.
        const layer = floating.style.zIndex;

        return place(mayWrite).finally(() => {
            running = false;

            if (floating.style.zIndex !== layer && mayWrite()) {
                raise();
            }
        });
    };
}

/**
 * Position a floating element relative to a reference element.
 *
 * @param {HTMLElement} reference - The trigger/anchor element
 * @param {HTMLElement} floating - The floating panel element
 * @param {Object} options - Positioning options
 * @param {string} options.placement - Floating UI placement (e.g. 'bottom-start')
 * @param {number} options.offset - Distance in px between reference and floating
 * @param {boolean|'sideways'} options.crossAxisShift - Also shift along the cross
 *   axis to keep the panel inside the viewport. Floating UI's default `shift()`
 *   only shifts along the placement's main axis — which for `left`/`right`
 *   placements is the Y (vertical) axis, so a `right`-placed panel that
 *   overflows the right viewport edge is never pulled back horizontally. For a
 *   `top`/`bottom` placement the cross axis is the vertical one, and the shift
 *   lifts a panel taller than the room beside its trigger over the trigger.
 *   `'sideways'` shifts across only while the placement in use is `left` or
 *   `right`, which is what an overlay with explicit left/right placements wants;
 *   `true` shifts across always, for a panel that hangs from a point rather than
 *   a trigger. Opt-in (default `false`), so a dropdown keeps the plain main-axis
 *   shift. A `limitShift()` limiter prevents the panel from over-shifting off
 *   its anchor.
 * @param {boolean} options.fitViewport - Cap the panel's height to the space
 *   actually available and let it scroll instead of overflowing. Without it a
 *   panel taller than the room below its trigger is pinned to the viewport edge
 *   by `shift` and then clipped by the panel's own `overflow-hidden`, so the
 *   entries at the top — usually the important ones — simply disappear. Opt-in
 *   for the same reason as `crossAxisShift`: most of the overlay family calls
 *   this helper, and a caller that does not ask keeps its geometry. The cap is
 *   measured again when the window changes size: by autoUpdate with
 *   `autoReposition`, and otherwise for as long as the caller holds the `stop`
 *   that `repairErasure` returns.
 * @param {number} options.minHeight - Floor for `fitViewport`. Below this the
 *   panel stops shrinking and is allowed to overflow, because a menu too short to
 *   show two entries is worse than one that reaches past the fold. Two rows, not
 *   more: a higher floor would push a panel past the edge of a fixed layer on a
 *   short viewport (a phone held sideways, a page zoomed to 400%) while it still
 *   had room to scroll, and neither scrolling the page nor moving the focus
 *   would bring the rest into view (WCAG 1.4.10).
 * @param {boolean} options.matchReferenceWidth - Set the panel's width from the
 *   reference element. A panel positioned `absolute` inside its field wrapper
 *   inherits the field's width through `w-full`; one positioned `fixed` (which
 *   is what lets it escape a clipping ancestor) has no such parent, so the width
 *   has to be carried over explicitly.
 * @param {boolean} options.minReferenceWidth - Let the panel be wider than its reference but
 *   never narrower, and never wider than the viewport allows. For a panel that sizes itself by
 *   its content or by a width its caller chose: it starts at the field's width, grows to what it
 *   asks for, and is capped at the room the chosen placement leaves. Opt-in like the options
 *   above; `matchReferenceWidth` wins when both are set, since an exact width leaves nothing to
 *   bound.
 * @param {boolean} options.autoReposition - Keep the panel pinned to its trigger
 *   while it is open: re-run the same middleware pipeline on scroll, resize, and
 *   ancestor-scroll via Floating UI's `autoUpdate`. Opt-in (default `false`, like
 *   `fitViewport`/`crossAxisShift`), so a caller that does not ask places once. When
 *   enabled, `position()` resolves with a `stop` cleanup function on the result —
 *   the caller must call it on close/destroy or the scroll/resize listeners leak
 *   (the caller owns teardown). No `animationFrame` option: the default
 *   scroll+resize listeners are cheap; a per-frame rAF loop would burn CPU here.
 * @param {boolean|function(HTMLElement): void} options.repairErasure - Put the placement back when something removes it.
 *   A framework that re-renders the panel patches it against its own template, whose `style`
 *   attribute carries none of what this function writes — so `top`, `left`, the width and the
 *   height cap all disappear at once, while the state that opened the panel never changed and
 *   nothing asks for a new placement. A `fixed` element with no `top` then sits at its static
 *   position, which for a teleported panel is the end of the document.
 *
 *   `autoReposition` does not cover this. `autoUpdate` recomputes when something it observes
 *   changes, and it observes the two elements' boxes — so it repairs an erasure only where the
 *   erasure also resizes the panel. A menu whose `max-height` was never binding keeps its box when
 *   `top` and `max-height` are erased, so no observer fires and the placement stays gone.
 *
 *   This option watches the `style` attribute instead, which is the thing that is actually taken
 *   away. The mutation record arrives with `top` already empty when the callback runs, early
 *   enough to put it back.
 *
 *   The layer above a dialog goes back with the placement: the template carries no `z-index`
 *   either.
 *
 *   It re-places only when `top` is empty and no repair is already running, and both conditions are
 *   what ends it rather than an optimization: a write from inside the callback re-enters the
 *   observer, so an unconditional repair loops forever. A written `top` makes every later call see a
 *   placed panel, and until the placement has written it the running repair turns the calls away.
 *   See `erasureRepair()`.
 *
 *   Opt-in, like the options above. Like `autoReposition` it returns a `stop` the caller owns.
 *
 *   A function instead of `true` is called with the panel before the placement is put back, for a
 *   caller that writes inline style of its own besides the placement. The same update removes that
 *   too: a tooltip copies its colors onto its teleported panel, and without the callback it would
 *   come back placed but in the default colors. The two conditions above still end it: a write from
 *   the callback re-enters the observer like any other, and the running repair turns it away.
 * @param {(() => void)|null} options.onReferenceGone - Called once with `autoReposition` when the
 *   reference has left the page by the time a reposition comes, a row a render removed for one.
 *   An element off the page has no box: its rectangle is 0x0 at the origin, and the panel would
 *   be moved to the corner of the window. So the following stops instead, the panel stays where
 *   it stood, and the caller, which owns the panel, closes it.
 * @returns {Promise<{x: number, y: number, placement: string, stop?: () => void}>}
 */
export async function position(reference, floating, {
    placement = 'bottom-start',
    offset = 8,
    strategy = 'fixed',
    crossAxisShift = false,
    fitViewport = false,
    minHeight = 48,
    matchReferenceWidth = false,
    minReferenceWidth = false,
    autoReposition = false,
    repairErasure = false,
    onReferenceGone = null,
} = {}) {
    // A side of the line is resolved here, once, so every overlay that places through this takes it.
    placement = physicalPlacement(placement, reference);

    // Set by the teardown the caller gets: a placement still waiting for a frame or for Floating UI
    // writes nothing after it.
    let stopped = false;

    // One code path for the initial placement and every autoUpdate tick, so the
    // first paint and the repositioned geometry never drift — important because the
    // `size`/`matchReferenceWidth` middleware mutate inline styles on every run.
    const run = async (mayWrite = () => ! stopped) => {
        // A panel with no box yet reads as 0x0, and every placement that
        // subtracts the panel's own size then lands one panel-width off:
        // `bottom-end` computes `reference.left + reference.width - floating.width`,
        // and with a width of zero the panel starts at the trigger's right edge.
        //
        // Alpine's `$nextTick` fires after the DOM mutation, which is enough for
        // Blink to have laid the panel out but not always for WebKit, so callers
        // that anchor from `$nextTick` (the documented, correct thing to do) can
        // still read nothing. Waiting up to three frames costs nothing in the
        // normal case: a panel that already has a box never enters the loop, and
        // the cap keeps a legitimately zero-width panel from waiting forever.
        for (let frame = 0; frame < 3 && floating.getBoundingClientRect().width === 0; frame++) {
            await new Promise((resolve) => requestAnimationFrame(resolve));
        }

        const result = await computePosition(reference, floating, {
            strategy,
            placement,
            middleware: placementMiddleware({
                placement,
                offset,
                crossAxisShift,
                fitViewport,
                minHeight,
                matchReferenceWidth,
                minReferenceWidth,
                mayWrite,
            }),
        });

        if (mayWrite()) {
            Object.assign(floating.style, {
                left: `${result.x}px`,
                top: `${result.y}px`,
            });
        }

        return result;
    };

    liftAboveTriggerDialog(reference, floating);

    const result = await run();

    // Put the placement back when something takes it away. See the option's docblock for why
    // `autoReposition` cannot do this and what makes it terminate.
    let stopRepair = null;

    if (repairErasure && typeof MutationObserver === 'function') {
        const observer = new MutationObserver(erasureRepair(reference, floating, {
            place: run,
            restore: typeof repairErasure === 'function' ? repairErasure : null,
            stopped: () => stopped,
        }));

        observer.observe(floating, { attributes: true, attributeFilter: ['style'] });
        stopRepair = () => observer.disconnect();
    }

    if (! autoReposition) {
        if (! stopRepair) {
            return result;
        }

        // A height cap is the room the window left when the panel was placed. A panel that does
        // not follow its reference keeps that cap when the window changes size: grown, it stays
        // short and scrolls inside itself with room to spare; shrunk, it runs past the new edge,
        // where neither a scroll of the page nor the focus brings its end back (WCAG 1.4.10). So
        // a capped panel is placed again when the window or its visual viewport is resized, through
        // the same `run()`, for as long as its caller holds the teardown. Only a caller that gets
        // one back gets the listeners, so nothing outlives a panel nobody can close.
        const stopFollowingTheWindow = fitViewport ? followWindowSize(run) : null;

        return {
            ...result,
            stop: () => {
                stopped = true;
                stopRepair();
                stopFollowingTheWindow?.();
            },
        };
    }

    // Follow the trigger on scroll / resize / ancestor-scroll. autoUpdate also
    // fires `run` once immediately (a harmless recompute of what we just placed);
    // the returned `stop` is the caller's teardown handle — call it on close.
    //
    // The recompute is deferred to the next frame, and that is not a micro-optimization.
    // autoUpdate observes with a ResizeObserver, and `run` writes the panel's position —
    // a write, inside the observer's own callback, that the browser can see as another
    // resize. When something else resizes the page in the same frame, which a Livewire
    // morph does, the browser reports `ResizeObserver loop completed with undelivered
    // notifications`.
    //
    // Nothing renders wrong, and that is exactly why it matters: it is a console error,
    // and the developers most likely to meet it are the ones gating their browser suite
    // on a clean console. They would get a red run from our component with nothing they
    // could do about it.
    //
    // A frame's delay is invisible for a panel that is following its trigger, and it
    // moves the write out of the observer's callback, which is the whole cause.
    let queued = 0;

    const stopAutoUpdate = autoUpdate(reference, floating, () => {
        if (queued) {
            return;
        }

        queued = requestAnimationFrame(() => {
            queued = 0;

            // A reference off the page reads as a box of 0x0 at the origin. A virtual reference
            // has no `isConnected`, and is always placed.
            if (reference && reference.isConnected === false) {
                stop();

                if (typeof onReferenceGone === 'function') {
                    onReferenceGone();
                }

                return;
            }

            run();
        });
    });

    // The frame outlives the teardown unless it is canceled, because the recompute above
    // is deferred. `autoUpdate`'s own stop detaches the observers and knows
    // nothing about a frame we queued ourselves — so a panel closed between the observer
    // firing and the frame running gets one more `run()`: a `computePosition` against a
    // reference that may be detached, and a style write onto an element the caller has
    // already finished with.
    // So `stop` cancels the frame as well; `stopAutoUpdate` alone would leave it running.
    const stop = () => {
        stopped = true;
        stopAutoUpdate();
        stopRepair?.();

        if (queued) {
            cancelAnimationFrame(queued);
            queued = 0;
        }
    };

    return { ...result, stop };
}
