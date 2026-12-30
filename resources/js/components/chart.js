import { keepRaw } from '../utils/keep-raw.js';
import { resolveThemeColors, palette, seriesColors, paletteSchemeOf, withOpacity, themeModeOf } from '../utils/chart-theme-colors.js';
import { prefersReducedMotion, watchReducedMotion } from '../utils/motion.js';
import { awaitPeer } from '../utils/await-peer.js';
import { chartServerDataNow, followChartServerData } from '../utils/chart-server-data.js';
import { queueChartBuild } from '../utils/chart-build-queue.js';
import { followPointLink, pointLink, takePointLinks } from '../utils/chart-point-links.js';
import { takeTooltipExtras, tooltipExtraRows } from '../utils/chart-tooltip-extras.js';
import { applyTokenColors, tokenColorsOf, tokenColorsSignature } from '../utils/chart-token-colors.js';
import { ownThemeOptionsOf } from '../utils/chart-own-theme-options.js';
import { developerStepsTheValueAxis, stepsTheXAxisOfItsPoints, stepTheValueAxisInWholeNumbers, stepTheXAxisInWholeNumbers } from '../utils/chart-whole-steps.js';

/**
 * How much of a series' fill shows, by chart type, in each palette. The semantic colors are strong,
 * so a bar, a polar segment and the area under a line are thinned to let the grid read through
 * them. The categorical fills are pastels already: a bar is drawn in its fill as it is, its edge
 * carrying the outline, and a polar segment or an area is thinned less. A slice of a pie or a
 * doughnut is solid in both, as it has no grid behind it.
 */
const FILL_OPACITY = {
    semantic: { polarArea: 0.55, bar: 0.6, line: 0.18 },
    categorical: { polarArea: 0.75, bar: 1, line: 0.35 },
};

/**
 * Global registry of every Chart.js instance created by `wirekitChartJs`.
 * Maintained on `window` so the proactive-sweep sees stale instances from
 * earlier Alpine mounts on this page (a docs.wirekit.app preview-replay button can
 * replace its iframe's innerHTML in place, which detaches the old canvas
 * without firing Alpine's `destroy()` hook — Chart.js's per-chart RAF loop survives
 * and crashes on the next frame when `chart.ctx` resolves null against the
 * detached canvas). On every fresh init, we sweep the registry and destroy
 * any chart whose canvas is no longer in the document before the new chart's
 * animator schedules its first RAF — preventing the "two charts racing on
 * the same global Chart.animator" crash class that the per-instance
 * beforeDraw plugin alone can't catch (the stale chart's animator has
 * already queued multiple RAFs before any draw hook can fire).
 */
const REGISTRY_KEY = '__wirekit_chartjs_registry__';
function getRegistry() {
    if (typeof window === 'undefined') return new Set();
    if (!window[REGISTRY_KEY]) window[REGISTRY_KEY] = new Set();
    return window[REGISTRY_KEY];
}

/**
 * One-shot global patch of `Chart.prototype.draw`. The native draw method
 * dereferences `this.ctx` deep inside `_drawDataset` via `ctx.save()`. If
 * `chart.destroy()` set `ctx = null` between an animator-scheduled RAF and
 * the RAF callback firing, the next draw call crashes with `Cannot read
 * properties of null (reading 'save')`. The registry-sweep + per-chart
 * `beforeDraw` plugin handle the common case but race with the animator
 * on the rapid-multi-replay path (every fresh `new Chart()` schedules a
 * cascade of RAF callbacks via `animator.start()`; if any of them target
 * a previous-mount chart whose destroy is in-flight, they slip past the
 * plugin guard because plugin hooks run after `draw()` already entered).
 *
 * Wrapping `Chart.prototype.draw` at the prototype level catches every
 * draw entry-point, regardless of how the animator scheduled it. Null-ctx
 * → early-return + cleanup the animator registration. Non-null ctx →
 * delegate to native draw. The patch installs once per page; subsequent
 * Alpine inits see `Chart.__wirekitDrawPatched` and skip re-patching.
 * Pie / doughnut charts didn't crash before this patch only because
 * their renderer doesn't enter the bar / line-stroke code path that
 * touches `ctx.save()` per-element — the underlying race was identical.
 */
function patchChartDrawOnce() {
    if (typeof Chart === 'undefined') return;
    if (Chart.__wirekitDrawPatched) return;
    if (typeof Chart.prototype !== 'object' || typeof Chart.prototype.draw !== 'function') return;
    Chart.__wirekitDrawPatched = true;
    const originalDraw = Chart.prototype.draw;
    Chart.prototype.draw = function (...args) {
        if (!this.ctx || (this.canvas && !this.canvas.isConnected)) {
            try { Chart.animator?.remove?.(this); } catch { /* defensive */ }
            return;
        }
        return originalDraw.apply(this, args);
    };
}

function sweepStaleCharts() {
    if (typeof Chart === 'undefined') return;
    const registry = getRegistry();
    // Two-pass to avoid mutating the Set during iteration on some engines.
    const stale = [];
    for (const c of registry) {
        if (!c.canvas || !c.canvas.isConnected) stale.push(c);
    }
    for (const c of stale) {
        try { Chart.animator?.remove?.(c); } catch { /* defensive */ }
        try { c.stop?.(); } catch { /* defensive */ }
        try { c.destroy?.(); } catch { /* defensive */ }
        registry.delete(c);
    }
}

/**
 * WireKit Chart.js Alpine Component.
 *
 * Initializes a Chart.js instance with automatic WireKit theming via CSS
 * variables. A MutationObserver on <html> watches for .dark class toggles
 * and re-applies theme colors (grid, ticks, legend, datasets) instantly. The
 * print events and the print media type re-apply them at once, so the chart goes
 * onto paper in the colors the page prints in.
 *
 * @param {Object} config - Chart.js configuration object (type, data, options).
 *   Passed from the Blade component via Alpine x-data. Alpine hands a factory its
 *   argument as given and makes only the returned object reactive, so this is the
 *   plain object; `Alpine.raw()` before Chart.js keeps it plain for a caller who
 *   passes a reactive one.
 *
 * Lifecycle:
 * - init(): Queues the chart's build, which runs in a task of its own once the start is done
 *   (utils/chart-build-queue.js)
 * - destroy(): Cleans up chart, observer, the print listeners, and Livewire event listener
 *
 * Cleanup is automatic on Livewire SPA navigation (livewire:navigating)
 * and Alpine component teardown (destroy() lifecycle hook).
 */
export default function wirekitChartJs(config) {
    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        // The chart's build, queued until its turn (utils/chart-build-queue.js), and the payload
        // the component rendered beside the chart when it started, which the chart is built from.
        _cancelBuild: null,
        _dataAtStart: null,
        _motionCleanup: null,
        _wireStreamHandler: null,

        chart: null,
        _navCleanup: null,
        _darkModeObserver: null,
        _darkModeDebounce: null,
        // The print events and the print media type, heard to draw the chart for paper.
        _onPrintTurn: null,
        _printMedia: null,

        // The palette the chart is currently painted with. See the dark-mode observer:
        // it fires on class mutations that have nothing to do with the theme, and this
        // is what tells those apart from a real one.
        _themeSignature: null,

        // Stops the wait for a library that was not on the page at init() — utils/await-peer.js.
        _stopAwaitingLibrary: null,

        // Track which datasets had user-provided colors at init time.
        // These datasets are excluded from dark mode re-theming.
        _manualColorIndices: new Set(),

        // The colors the configuration names by a token, with where each stands, so a change of
        // mode resolves them again. See utils/chart-token-colors.js.
        _tokenColors: [],

        // The colors and fonts of the axes, the legend and the tooltip the developer set, which a
        // change of mode leaves as written. See utils/chart-own-theme-options.js.
        _ownThemeOptions: new Set(),
        // Whether the kit steps the value axis, and the x-axis of a scatter or a bubble chart, in
        // whole numbers (`utils/chart-whole-steps.js`).
        _wholeSteps: false,
        _wholeStepsX: false,
        // Stops following the data the component renders beside the chart; set once the
        // chart exists. See utils/chart-server-data.js.
        _stopFollowingServerData: null,

        // Where the data points lead, one row per dataset, or null when none does. See
        // utils/chart-point-links.js.
        _links: null,

        // The tooltip's further values, or null when the chart has none. See
        // utils/chart-tooltip-extras.js.
        _tooltipExtras: null,

        // The palette the series are drawn in, `semantic` or `categorical`, as the server named it.
        // Read once from the factory's argument, so a second build of the chart reads the same.
        _scheme: paletteSchemeOf(config),

        /**
         * Paint a visible advisory where the chart would have been.
         *
         * Without this, a missing peer library would look like a styling bug: an empty box
         * after a console.error, which the wrapper still announces as a chart — broken CSS to
         * a developer, an empty chart to a screen reader, and the one message explaining it in
         * a console nobody has open. The ApexCharts adapter paints the same kind of panel for
         * this case.
         *
         * The canvas is replaced rather than filled: a <canvas> renders no HTML children, so
         * there is nowhere inside it to put a message. It is hidden and the panel takes its
         * place in the flow.
         *
         * Inline styles only — no Tailwind utilities and no CSS-variable lookups. The
         * developer may have a misconfiguration there too, and the fallback has to paint no
         * matter what state the surrounding theme is in. Same reasoning, same shape, as the
         * ApexCharts panel.
         */
        _renderMissingLibraryPanel() {
            this.$nextTick(() => {
                const canvas = this.$refs.canvas;
                if (!canvas || !canvas.parentElement) {
                    return;
                }

                if (canvas.parentElement.querySelector('[data-wk-chart-missing]')) {
                    return;
                }

                // How much room the panel actually has, read before the canvas is
                // hidden: hiding it first collapses an inline host to zero, and the
                // reading then says the opposite of the truth.
                //
                // An inline sparkline host is 4rem wide by design, and the full panel
                // written into it would become a column of a few characters per line in
                // the middle of a running sentence, at any viewport width: the width
                // that decides it is the host's.
                // An empty mount can measure 0 — the panel is what will give it width —
                // so a bare `width > 0` test defaults to the full panel exactly where the
                // compact one is needed. Walk out to the nearest ancestor that has a
                // resolved width; that is the room the panel will actually get.
                const roomFor = (el) => {
                    let n = el;
                    while (n && n !== document.body) {
                        const w = Math.round(n.getBoundingClientRect().width);
                        if (w > 0) return w;
                        n = n.parentElement;
                    }
                    return 0;
                };
                const availablePx = roomFor(canvas.parentElement);
                const compact = availablePx > 0 && availablePx < 240;

                canvas.style.display = 'none';

                const panel = document.createElement('div');
                panel.setAttribute('data-wk-chart-missing', compact ? 'compact' : 'full');

                // `role="alert"` on an element the reader can actually reach. The canvas
                // carries aria-hidden; this panel is a sibling, so it is not inside that
                // subtree — an alert within an aria-hidden subtree is never announced, which
                // is a trap the ApexCharts panel had to be repaired for.
                // The compact form exists because the instructional one cannot be made to
                // fit: it carries a <pre> with two npm/import lines, and a code block in a
                // 64px box is unreadable at any font size. Nothing is lost — the same
                // instructions go to the console (deduplicated, see init()), and the
                // visually-hidden sentence below keeps the full message on the
                // accessibility tree, where the `role="alert"` announces it either way.
                /*
                 * The background is opaque. A translucent fill has no contrast ratio of its
                 * own — it has whatever the thing behind it makes, and on a dark page a
                 * half-alpha amber under dark amber text falls far below 4.5:1. So the pair
                 * is the two tokens the design system aligns for exactly this, warning-text
                 * on warning-bg, both opaque and above 4.5:1 in either mode.
                 *
                 * The insets keep a tint rather than a fixed white, for the same reason one
                 * level down: a fixed white is a light surface in both modes, and in dark
                 * mode it would sit under text that has turned light.
                 *
                 * `--color-wk-border-warning` is deliberately not used — it is one of the two
                 * state-border tokens this library does not ship, and the guard's
                 * $absentByDesign list fails the build on introducing one.
                 */
                panel.innerHTML = compact ? `
                    <span role="alert"
                          style="
                             display: inline-block;
                             max-width: 100%;
                             overflow: hidden;
                             text-overflow: ellipsis;
                             white-space: nowrap;
                             padding: 0 0.25rem;
                             border: 1px solid color-mix(in oklab, var(--color-wk-warning-text, #78350f) 40%, transparent);
                             border-radius: 0.25rem;
                             background: var(--color-wk-warning-bg, #fffbeb);
                             color: var(--color-wk-warning-text, #78350f);
                             font-family: system-ui, -apple-system, sans-serif;
                             font-size: 0.6875rem;
                             line-height: 1.4;
                          ">
                        <span aria-hidden="true">! Chart.js missing</span>
                        <span style="position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;">Chart.js is not loaded. Install the chart.js npm package and register its built-ins; the browser console carries the commands.</span>
                    </span>
                ` : `
                    <div role="alert"
                         style="
                            padding: 1rem 1.25rem;
                            border: 1px solid color-mix(in oklab, var(--color-wk-warning-text, #78350f) 40%, transparent);
                            border-left: 4px solid var(--color-wk-warning-text, #b45309);
                            border-radius: 0.375rem;
                            background: var(--color-wk-warning-bg, #fffbeb);
                            color: var(--color-wk-warning-text, #78350f);
                            font-family: system-ui, -apple-system, sans-serif;
                            font-size: 0.8125rem;
                            line-height: 1.5;
                         ">
                        <div style="font-weight: 600; margin-bottom: 0.5rem;">
                            Chart.js is not loaded.
                        </div>
                        <p style="margin: 0 0 0.5rem 0;">
                            WireKit's Chart.js adapter glue is loaded, but the
                            <code style="font-family: ui-monospace, monospace; font-size: 0.85em; padding: 0.05rem 0.25rem; background: color-mix(in oklab, var(--color-wk-warning-text, #78350f) 12%, transparent); border-radius: 0.2rem;">chart.js</code>
                            npm package is missing or its registerables were never registered.
                        </p>
                        <p style="margin: 0 0 0.5rem 0;">
                            Install it and register the built-ins:
                        </p>
                        <pre tabindex="0" style="margin: 0; padding: 0.625rem 0.75rem; outline-offset: 2px; background: color-mix(in oklab, var(--color-wk-warning-text, #78350f) 12%, transparent); border-radius: 0.25rem; font-family: ui-monospace, monospace; font-size: 0.75rem; line-height: 1.5; overflow-x: auto;">npm install chart.js

// resources/js/app.js
import { Chart, registerables } from 'chart.js';
Chart.register(...registerables);</pre>
                    </div>
                `;

                canvas.parentElement.insertBefore(panel, canvas);
            });
        },

        init() {
            // Asked until it can be answered — utils/await-peer.js. The library may land after
            // Alpine has mounted this chart (a lazily imported chart.js), so the panel and the
            // console hint wait for the load plus a grace period instead of speaking at once.
            this._dataAtStart = chartServerDataNow(this.$el);
            this._stopAwaitingLibrary = awaitPeer({
                isReady: () => typeof Chart !== 'undefined',
                onReady: () => {
                    this._clearMissingLibraryPanel();
                    this._boot();
                },
                onMissing: () => {
                    this._warnMissingLibrary();
                    this._renderMissingLibraryPanel();
                },
            });
        },

        /**
         * The one-time console hint — DX signal when the Chart.js peer dependency is missing.
         * Deduplicated through a window flag, so a page with N charts says it once.
         */
        _warnMissingLibrary() {
            if (typeof window !== 'undefined') {
                window.__wirekit_chartjs_missing_warned__ ??= false;
                if (!window.__wirekit_chartjs_missing_warned__) {
                    window.__wirekit_chartjs_missing_warned__ = true;
                    console.error(
                        'WireKit: Chart.js is not loaded. Install it via npm:\n' +
                        '  npm install chart.js\n' +
                        'And import it in your app.js:\n' +
                        '  import { Chart, registerables } from "chart.js";\n' +
                        '  Chart.register(...registerables);'
                    );
                }
            }
        },

        /** The library arrived after the panel: take the panel down and show the canvas again. */
        _clearMissingLibraryPanel() {
            const canvas = this.$refs.canvas;
            if (!canvas || !canvas.parentElement) return;

            canvas.parentElement.querySelector('[data-wk-chart-missing]')?.remove();
            canvas.style.display = '';
        },

        /** Build the chart — at once when the library is on the page, or the moment it lands. */
        _boot() {
            // One-shot prototype patch — defensive race-condition guard.
            patchChartDrawOnce();

            this._cancelBuild?.();
            this._cancelBuild = queueChartBuild(() => {
                this._cancelBuild = null;

                // Sweep any stale chart from a previous mount whose canvas got
                // detached (replay-button flow). Doing this right before the new
                // chart's constructor runs is critical, which is why it waits for
                // the build's turn: once `new Chart()` schedules its first RAF the
                // global animator is iterating every active chart per frame, so a
                // stale chart's null-ctx crash takes the whole animator down
                // (including the new chart's render). Plus: hand the new canvas to
                // `Chart.getChart` first — if Chart.js already has an instance on
                // this exact canvas (rare, but possible in hmr / hot-reload
                // contexts), destroy that one too.
                sweepStaleCharts();

                const canvas = this.$refs.canvas;
                if (!canvas) return;
                const existing = Chart.getChart?.(canvas);
                if (existing) {
                    try { Chart.animator?.remove?.(existing); } catch { /* defensive */ }
                    try { existing.stop?.(); } catch { /* defensive */ }
                    try { existing.destroy?.(); } catch { /* defensive */ }
                    getRegistry().delete(existing);
                }
                const ctx = canvas.getContext('2d');

                // Read CSS variables from the canvas element — this resolves
                // correctly regardless of whether .dark is on <html> or <body>.
                const style = getComputedStyle(this.$refs.canvas);
                const colors = this._resolveThemeColors(style);

                // Font family from WireKit theming
                const fontFamily = style.getPropertyValue('--font-wk-sans').trim()
                    || 'ui-sans-serif, system-ui, sans-serif';

                // Apply theme via Chart.js global defaults — this avoids
                // mutating the config object directly, which would break
                // Chart.js's internal Proxy-based option resolution
                // (causes "setContext is not a function" errors).
                this._applyGlobalDefaults(colors, fontFamily);

                // Chart.js must receive a plain object: it wraps the options in
                // Proxies of its own for option resolution (setContext), and a
                // reactive Proxy underneath breaks that chain. `config` is the
                // factory's argument, which Alpine passes through unwrapped, so
                // for the server-rendered payload Alpine.raw() returns it as it
                // is; the call covers a caller who passes a reactive object.
                const rawConfig = Alpine.raw(config);

                // The palette is the component's, read above; Chart.js has no use for the key.
                delete rawConfig.wkPalette;

                // What the developer set where the theme writes as well, read before the factory
                // adds options of its own below.
                this._ownThemeOptions = ownThemeOptionsOf(rawConfig.options);

                // Whole steps on the value axis while every value it shows is a whole number, where
                // the developer chose no steps of their own; read again with each update of the data.
                this._wholeSteps = ! developerStepsTheValueAxis(rawConfig.type, rawConfig.options);
                if (this._wholeSteps) {
                    rawConfig.options = rawConfig.options || {};
                    stepTheValueAxisInWholeNumbers(rawConfig.options, rawConfig.data?.datasets || []);
                }
                // The x-axis of a scatter and a bubble chart, whose points stand at numbers on it.
                this._wholeStepsX = stepsTheXAxisOfItsPoints(rawConfig.type, rawConfig.options);
                if (this._wholeStepsX) {
                    rawConfig.options = rawConfig.options || {};
                    stepTheXAxisInWholeNumbers(rawConfig.options, rawConfig.data?.datasets || []);
                }

                // Where the data points lead: out of the configuration before Chart.js reads it, and
                // onto a click and the pointer over a point.
                this._links = takePointLinks(rawConfig);
                this._linkPoints(rawConfig);

                // The tooltip's further values: out of the configuration as well, and under the values.
                this._tooltipExtras = takeTooltipExtras(rawConfig);
                this._extendTooltip(rawConfig);

                // Record which datasets have user-provided colors before
                // we apply theme defaults. These are excluded from dark
                // mode re-theming to preserve manual color choices.
                (rawConfig.data?.datasets || []).forEach((dataset, i) => {
                    if (dataset.backgroundColor || dataset.borderColor) {
                        this._manualColorIndices.add(i);
                    }
                });

                // Apply theme colors to datasets (only if not manually set)
                this._applyThemeToDatasets(rawConfig, colors);

                // A color named by a token, `'var(--color-wk-accent)'` on a dataset or an
                // annotation: the Canvas ignores a color it cannot parse, so each is resolved
                // here, and where it stands is kept for the next change of mode.
                this._tokenColors = tokenColorsOf(rawConfig);
                applyTokenColors(rawConfig, this._tokenColors, style, this.$el);

                // Defensive detach-guard plugin. The docs.wirekit.app replay button
                // replaces the preview frame's HTML in-place (innerHTML
                // reassignment, not Alpine teardown), which severs our
                // canvas from the document without firing the Alpine
                // `destroy()` lifecycle hook. Chart.js's animation loop
                // keeps running on the detached canvas, and on the next
                // requestAnimationFrame it crashes with
                // `Cannot read properties of null (reading 'save')` in
                // `_drawDataset` — the 2D context returns null once the
                // canvas leaves the document. A per-draw plugin hook
                // tests `canvas.isConnected` and tears the chart down
                // before the broken save() call is reached.
                rawConfig.plugins = (rawConfig.plugins || []).concat([{
                    id: 'wirekit-detach-guard',
                    beforeDraw(chart) {
                        if (!chart.canvas || !chart.canvas.isConnected) {
                            try { chart.stop(); } catch { /* idempotent */ }
                            try { chart.destroy(); } catch { /* idempotent */ }
                            return false;
                        }
                    },
                }]);

                // Honor prefers-reduced-motion: switch Chart.js entrance +
                // update animations off entirely when the OS preference is set,
                // so bars/lines don't grow/sweep for motion-sensitive users.
                // Mirrors the chart-apex adapter's reduced-motion handling.
                if (this._reducedMotion()) {
                    rawConfig.options = rawConfig.options || {};
                    rawConfig.options.animation = false;
                    rawConfig.options.animations = false;
                }

                // Kept out of Alpine's reactivity, so `this.chart` is the chart itself wherever it is
                // read; `_rawChart()` stays the way every call reaches it.
                const chart = keepRaw(new Chart(ctx, rawConfig));
                this.chart = chart;
                getRegistry().add(chart);

                // A Livewire update renders new labels and series beside the chart, outside its
                // `wire:ignore`; follow them and update the chart in place.
                this._stopFollowingServerData = followChartServerData(this.$el, (payload) => this._applyServerData(payload), this._dataAtStart);

                // Set up dark mode observer after chart is created.
                // This avoids the race condition where the observer fires
                // before the build has run and this.chart is still null.
                // Seed the theme signature from what the chart was just built with, so
                // the first unrelated class toggle after construction is a no-op rather
                // than a full re-theme that lands on the identical palette.
                if (this.$refs.canvas) {
                    const initialStyle = getComputedStyle(this.$refs.canvas);
                    this._themeSignature = (initialStyle.getPropertyValue('--font-wk-sans').trim()
                        || 'ui-sans-serif, system-ui, sans-serif')
                        + '|' + JSON.stringify(this._resolveThemeColors(initialStyle))
                        + '|' + tokenColorsSignature(this._tokenColors, initialStyle);
                }

                this._setupDarkModeObserver();
            });

            // Reduced motion is a live preference, not a construction-time constant.
            // It was read once at `new Chart()` and never again, so a reader who turns
            // motion down while the page is open kept every animation — and the OS
            // preference is not even the common case here: WireKit's own site-level
            // toggle writes `data-reduce-motion` onto <html>, which a chart already on
            // screen had no way to notice. `watchReducedMotion` was built for exactly
            // this and, until now, only the carousel used it.
            this._motionCleanup = watchReducedMotion((reduced) => {
                if (! this.chart) {
                    return;
                }

                // The chart itself, not Alpine's reactive Proxy of it: see `_rawChart()`.
                const chart = this._rawChart();
                chart.options.animation = reduced ? false : undefined;
                chart.options.animations = reduced ? false : undefined;

                // `'none'` — repaint without animating the change itself. Animating the
                // switch to no-animation is the one transition nobody asked for.
                chart.update('none');
            });

            // Cleanup on Livewire navigation (SPA mode)
            // Not for a chart inside `@persist`: Livewire carries that element to the next page as
            // it is, and a chart destroyed here would stand there empty.
            this._navCleanup = () => {
                if (! this.$el?.closest?.('[x-persist]')) {
                    this.destroy();
                }
            };
            document.addEventListener('livewire:navigating', this._navCleanup, { once: true });

            // Wire-streaming setup — read data-wire-stream-*
            // attributes off the root and register a window listener so
            // Livewire $dispatch('<event>', { point }) calls feed the live chart.
            this._setupWireStream();

            // Annotations plugin warning — Chart.js requires
            // chartjs-plugin-annotation. Emit a console.warn at init time when
            // annotations are present but the plugin is missing, so developers
            // see the cause without a silent visual no-op.
            if (config.options?.plugins?.annotation && typeof Chart !== 'undefined' && !Chart.registry?.plugins?.get?.('annotation')) {
                console.warn(
                    'WireKit: chart annotations supplied but chartjs-plugin-annotation is not registered. '
                    + 'Install via npm i chartjs-plugin-annotation and register: '
                    + 'import annotationPlugin from "chartjs-plugin-annotation"; '
                    + 'Chart.register(annotationPlugin);'
                );
            }
        },

        /**
         * Take the labels and series of a Livewire update into the chart that is already drawn.
         *
         * The datasets are rebuilt the way the first render built them: a dataset the server
         * colored keeps its colors and is recorded as manual, the rest take the theme palette by
         * position. The existing dataset objects are updated in place rather than replaced, so
         * Chart.js animates each series from its old values to its new ones instead of drawing
         * it anew; a dataset the update no longer carries is dropped.
         *
         * @param {{data?: {labels?: Array, datasets?: Array<object>}}} payload
         */
        _applyServerData(payload) {
            const chart = this._rawChart();
            const next = payload?.data;

            // New points bring their own addresses, and an update without any takes the old ones away,
            // with the pointer a point that had one may still be showing.
            this._links = takePointLinks(payload);
            this._tooltipExtras = takeTooltipExtras(payload);

            if (! this._links && chart?.canvas) {
                chart.canvas.style.cursor = '';
            }

            if (! chart || ! next || ! Array.isArray(next.datasets)) {
                return;
            }

            const incoming = next.datasets.map((dataset) => ({
                ...dataset,
                data: Array.isArray(dataset.data) ? dataset.data.slice() : [],
            }));

            this._manualColorIndices = new Set();
            incoming.forEach((dataset, i) => {
                if (dataset.backgroundColor || dataset.borderColor) {
                    this._manualColorIndices.add(i);
                }
            });

            if (this.$refs?.canvas) {
                const style = getComputedStyle(this.$refs.canvas);
                const update = { type: chart.config.type, data: { datasets: incoming } };

                this._applyThemeToDatasets(update, this._resolveThemeColors(style));

                // The datasets replace the chart's, and so do the tokens they name: rooted where
                // the chart's own stand, `data.datasets.<index>`, which is where they land below.
                const tokens = tokenColorsOf({ data: update.data });
                applyTokenColors({ data: update.data }, tokens, style, this.$el);
                this._tokenColors = [...this._tokenColors.filter(({ path }) => path[0] !== 'data'), ...tokens];
            }

            chart.data.labels = Array.isArray(next.labels) ? next.labels.slice() : [];

            incoming.forEach((dataset, i) => {
                if (chart.data.datasets[i]) {
                    Object.assign(chart.data.datasets[i], dataset);
                } else {
                    chart.data.datasets.push(dataset);
                }
            });
            chart.data.datasets.length = incoming.length;

            // The new values decide the steps of the axes again.
            if (this._wholeSteps) {
                stepTheValueAxisInWholeNumbers(chart.options, chart.data.datasets);
            }
            if (this._wholeStepsX) {
                stepTheXAxisInWholeNumbers(chart.options, chart.data.datasets);
            }

            chart.update();
        },

        /**
         * Follow a click on a data point to its address, and show a pointer over a point that has one.
         *
         * The point is the one under the pointer, among the elements the chart's interaction mode
         * reports for the event, and the nearest of them where none is under it: in `index` mode a
         * column reports every dataset, and the one the reader aims at is the one to follow. The
         * handlers are set on every chart and do nothing until a point has an address, so a Livewire
         * update that brings the first one needs no rebuild.
         *
         * @param {Object} config - The Chart.js configuration, completed in place.
         */
        _linkPoints(config) {
            const target = (event, elements) => {
                if (! this._links || ! Array.isArray(elements) || elements.length === 0) {
                    return null;
                }

                const under = elements.find(({ element }) => typeof element?.inRange === 'function' && element.inRange(event.x, event.y));
                const chosen = under || elements.reduce((best, item) => {
                    const distance = Math.hypot((item.element?.x ?? 0) - event.x, (item.element?.y ?? 0) - event.y);

                    return ! best || distance < best.distance ? { item, distance } : best;
                }, null)?.item;

                return chosen ? pointLink(this._links, chosen.datasetIndex, chosen.index) : null;
            };

            config.options = config.options || {};
            config.options.onClick = (event, elements) => {
                const url = target(event, elements);

                if (url) {
                    followPointLink(url, event.native ?? null);
                }
            };
            config.options.onHover = (event, elements, chart) => {
                if (! this._links || ! chart?.canvas) {
                    return;
                }

                chart.canvas.style.cursor = target(event, elements) ? 'pointer' : '';
            };
        },

        /**
         * Name the point's further values under the tooltip's values, one line each.
         *
         * Read when the tooltip draws, so a Livewire update that brings new values reaches the next
         * tooltip, and set on every chart, doing nothing until the chart has some. The tooltip draws
         * on the canvas, so the values are written as text.
         *
         * @param {Object} config - The Chart.js configuration, completed in place.
         */
        _extendTooltip(config) {
            config.options = config.options || {};
            config.options.plugins = config.options.plugins || {};
            config.options.plugins.tooltip = config.options.plugins.tooltip || {};
            config.options.plugins.tooltip.callbacks = { ...config.options.plugins.tooltip.callbacks };
            config.options.plugins.tooltip.callbacks.afterBody = (items) => tooltipExtraRows(this._tooltipExtras, items?.[0]?.dataIndex)
                .map(({ label, value }) => `${label}: ${value}`);
        },

        /**
         * The chart itself, for every call that changes or redraws it.
         *
         * `this.chart` read through the component is Alpine's reactive Proxy of the chart. A change
         * or an `update()` through that Proxy runs into Chart.js's own option Proxies until the call
         * stack overflows, so the data is set and the chart is never drawn again. Every such call
         * goes through the chart Alpine wraps.
         *
         * @returns {Chart|null}
         */
        _rawChart() {
            return this.chart ? Alpine.raw(this.chart) : null;
        },

        /**
         * Read data-wire-stream-* attributes off the root element and register
         * a window-level listener for the configured event. Each event delivers
         * a `point` payload (or { datasetIndex, point }) that is appended to
         * the active chart via Chart.js's data.datasets[i].data.push +
         * chart.update('none') (no animation; the new point appears at the
         * far right of the visible window).
         *
         * 'strict' mode (default) shifts FIFO at wireStreamCap data points.
         * 'stream' mode grows unboundedly — developer's responsibility to
         * trim or rotate.
         */
        _setupWireStream() {
            const root = this.$el;
            const eventName = root?.dataset?.wireStreamEvent;
            if (!eventName) return;

            const mode = root.dataset.wireStreamMode || 'strict';
            const cap = parseInt(root.dataset.wireStreamCap, 10) || 100;

            this._wireStreamHandler = (event) => {
                if (!this.chart) return;
                const detail = event.detail || {};
                const datasetIndex = detail.datasetIndex ?? 0;
                const point = detail.point;
                if (point === undefined) return;

                // The chart itself, not Alpine's reactive Proxy of it: see `_rawChart()`.
                const chart = this._rawChart();
                const dataset = chart.data.datasets[datasetIndex];
                if (!dataset) return;

                dataset.data.push(point);
                if (mode === 'strict' && dataset.data.length > cap) {
                    dataset.data.shift();
                    if (Array.isArray(chart.data.labels) && chart.data.labels.length > cap) {
                        chart.data.labels.shift();
                    }
                }
                // A point that is not a whole number gives the axis its steps back.
                if (this._wholeSteps) {
                    stepTheValueAxisInWholeNumbers(chart.options, chart.data.datasets);
                }
                if (this._wholeStepsX) {
                    stepTheXAxisInWholeNumbers(chart.options, chart.data.datasets);
                }
                chart.update('none');
            };

            window.addEventListener(eventName, this._wireStreamHandler);
        },

        /**
         * Watch for dark mode changes on <html> element.
         *
         * Chart.js reads CSS variables once at init — it doesn't re-read
         * them when .dark toggles. MutationObserver detects class changes
         * and re-applies theme colors + updates the chart.
         *
         * Debounced at 50ms to handle rapid toggles gracefully (e.g.
         * system preference changes that fire multiple mutations).
         */
        _setupDarkModeObserver() {
            this._darkModeObserver = new MutationObserver((mutations) => {
                const hasClassChange = mutations.some(
                    (m) => m.attributeName === 'class'
                );
                if (!hasClassChange || !this.chart) return;

                // Debounce: coalesce rapid toggles into one update
                clearTimeout(this._darkModeDebounce);
                this._darkModeDebounce = setTimeout(() => this._retheme(false), 50);
            });

            // Observe both <html> and <body> — different apps place .dark
            // on different elements. Tailwind's dark variant matches either.
            const observerOpts = { attributes: true, attributeFilter: ['class'] };
            this._darkModeObserver.observe(document.documentElement, observerOpts);
            // `observe(null)` throws, and the throw would leave the chart uninitialized
            // rather than merely un-themed. <html> is always there; <body> may not be.
            if (document.body) {
                this._darkModeObserver.observe(document.body, observerOpts);
            }

            // Before the page prints, `print-in-light` takes `.dark` off, and the browser lays the
            // page out for paper once the handlers of the print events and the microtasks they
            // queued have run, before any timer. So the chart takes the colors of the page in that
            // turn, without its animation, and its own again after printing. `print-in-light`
            // starts with the bundle, before any chart, so its listeners have run by then.
            if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
                this._onPrintTurn = () => this._retheme(true);
                window.addEventListener('beforeprint', this._onPrintTurn);
                window.addEventListener('afterprint', this._onPrintTurn);
                this._printMedia = typeof window.matchMedia === 'function' ? window.matchMedia('print') : null;
                this._printMedia?.addEventListener?.('change', this._onPrintTurn);
            }
        },

        /**
         * Draw the chart in the colors its place on the page resolves to now, when they differ from
         * the ones it drew last: after a change of the mode or of the preset, and in the turn the
         * page goes onto paper and comes back. `instant` draws without the animation, since paper
         * takes the canvas as it stands at that moment.
         *
         * @param {boolean} instant - draw at once, without the animation
         */
        _retheme(instant) {
            if (!this.chart || !this.$refs.canvas) return;

            // The chart itself, not Alpine's reactive Proxy of it: see `_rawChart()`.
            const chart = this._rawChart();

            // Read from canvas element — resolves correctly regardless
            // of whether .dark is on <html>, <body>, or a wrapper.
            const style = getComputedStyle(this.$refs.canvas);
            const colors = this._resolveThemeColors(style);
            const fontFamily = style.getPropertyValue('--font-wk-sans').trim()
                || 'ui-sans-serif, system-ui, sans-serif';

            /*
             * Nothing below runs unless the theme actually changed.
             *
             * The observer's only gate is "was the mutated attribute `class`",
             * and html/body carry a great many classes that have nothing to do
             * with the theme — a scroll lock, an open navigation, a Livewire
             * state flag, the application's own. Without this gate every one of
             * them would re-resolve the palette, re-apply it to every dataset
             * and run a full Chart.js style pass with an animated redraw, on
             * every chart on the page. On a dashboard that is the most
             * expensive thing a class toggle can cost.
             *
             * Compared on the resolved values rather than on the presence of a
             * `.dark` class: a theme preset can change the palette without
             * touching that class, and a dark-flag test would call it unchanged
             * and leave the chart on the old colors. This costs one string
             * comparison and misses no change a class-based test would see.
             */
            // The tokens the configuration names count as well: one outside the palette
            // may change with the mode while every palette color stays.
            const signature = fontFamily + '|' + JSON.stringify(colors)
                + '|' + tokenColorsSignature(this._tokenColors, style);
            if (signature === this._themeSignature) {
                return;
            }
            this._themeSignature = signature;

            // Re-apply global defaults with new dark/light colors.
            // Note: Chart.js v4 caches resolved options per chart
            // instance at construction time, so changing Chart.defaults
            // alone does not propagate to existing charts. This call
            // is still useful for any *new* charts created afterwards.
            this._applyGlobalDefaults(colors, fontFamily);

            // Mutate this chart instance's options directly so the
            // new colors actually show up on the next update(). Without
            // this, grid / tick / legend / tooltip colors stay frozen
            // on whatever was resolved at `new Chart(...)` time, until
            // the page loads again.
            this._applyThemeToChartOptions(chart, colors, fontFamily);

            // Re-apply dataset colors (skip manually colored datasets)
            this._reapplyThemeToDatasets(chart.config, colors);

            // A color named by a token follows the mode: resolved again where it stands,
            // after the theme above, so a token on a scale or a legend is the one drawn.
            applyTokenColors(chart.config, this._tokenColors, style, this.$el);

            // Redraw with new colors. Using update() (not "none") forces
            // Chart.js v4 to run the full style-resolver pass, which picks
            // up mutated dataset colors. "none" skips that pass when only
            // style properties changed (no data/layout change), leaving old
            // colors on the canvas. The update animates to the new colors.
            if (! instant) {
                chart.update();

                return;
            }

            // Paper takes the canvas as it stands once this turn ends, so it is drawn now: without
            // its animation for this one update, which leaves the chart's own setting as it was.
            const animation = chart.options.animation;
            chart.options.animation = false;
            chart.update();
            chart.options.animation = animation;
        },

        /**
         * Destroy chart instance, release references, and remove listeners.
         * Safe to call multiple times (idempotent).
         */
        destroy() {
            // A library that lands after this chart is gone must not build it, nor a turn that
            // comes after it.
            this._stopAwaitingLibrary?.();
            this._stopAwaitingLibrary = null;
            this._cancelBuild?.();
            this._cancelBuild = null;

            this._stopFollowingServerData?.();
            this._stopFollowingServerData = null;

            // Clear debounce timer first to prevent stale callbacks
            clearTimeout(this._darkModeDebounce);

            if (this._darkModeObserver) {
                this._darkModeObserver.disconnect();
                this._darkModeObserver = null;
            }
            if (this._onPrintTurn) {
                window.removeEventListener('beforeprint', this._onPrintTurn);
                window.removeEventListener('afterprint', this._onPrintTurn);
                this._printMedia?.removeEventListener?.('change', this._onPrintTurn);
                this._onPrintTurn = null;
                this._printMedia = null;
            }
            if (this._navCleanup) {
                document.removeEventListener('livewire:navigating', this._navCleanup);
                this._navCleanup = null;
            }
            if (this._motionCleanup) {
                this._motionCleanup();
                this._motionCleanup = null;
            }
            if (this._wireStreamHandler) {
                const eventName = this.$el?.dataset?.wireStreamEvent;
                if (eventName) {
                    window.removeEventListener(eventName, this._wireStreamHandler);
                }
                this._wireStreamHandler = null;
            }
            // The chart itself: Chart.js's animator keeps its charts by identity and does not know
            // Alpine's Proxy of one, so it lets go only of the chart itself.
            const chart = this._rawChart();
            if (chart) {
                getRegistry().delete(chart);
                try { Chart.animator?.remove?.(chart); } catch { /* defensive */ }
                try { chart.stop?.(); } catch { /* defensive */ }
                try { chart.destroy(); } catch { /* defensive */ }
                this.chart = null;
            }
        },

        /**
         * Theme-color readers — thin wrappers around the shared util in
         * resources/js/utils/chart-theme-colors.js — single source of truth.
         * Both wirekitChartJs and wirekitApexChart consume the same helpers
         * so dataset palettes, fallbacks, and probe behavior stay in lockstep.
         */
        _resolveThemeColors(style) { return resolveThemeColors(style, this.$refs?.canvas ?? null, { categorical: this._scheme === 'categorical' }); },
        _palette(colors)           { return palette(colors); },
        _seriesColors(colors)      { return seriesColors(colors, this._scheme); },
        _withOpacity(color, op)    { return withOpacity(color, op); },

        // Read the OS-level prefers-reduced-motion preference. Mirrors the
        // chart-apex adapter; consulted once at new Chart() time to switch
        // Chart.js animations off for motion-sensitive users.
        _reducedMotion() {
            return typeof window !== 'undefined'
                && window.matchMedia
                && prefersReducedMotion();
        },

        /**
         * Apply theme colors to datasets that don't have manual colors set.
         *
         * Called once at init on the raw config before Chart.js wraps it.
         * Datasets with existing backgroundColor/borderColor are skipped
         * (tracked in _manualColorIndices for dark mode re-theming).
         */
        _applyThemeToDatasets(config, colors) {
            const series = this._seriesColors(colors);

            (config.data?.datasets || []).forEach((dataset, i) => {
                // A dataset that names a color of its own is the developer's, whole: the rule the
                // re-theme below follows. A border named alone is neither replaced here nor left in
                // this mode's palette color by the next change of mode.
                if (dataset.backgroundColor || dataset.borderColor) {
                    return;
                }

                Object.assign(dataset, this._datasetColors(config.type, dataset, i, series));

                // Line widths are set here only, never on a re-theme: a change of mode recolors
                // a chart and leaves its lines as they were drawn.
                if (config.type === 'bar') {
                    dataset.borderWidth = 1;
                } else if (!['pie', 'doughnut', 'polarArea'].includes(config.type)) {
                    dataset.borderWidth = 2;
                }
            });
        },

        /**
         * Re-apply theme colors to an existing chart's datasets on dark
         * mode toggle. Only updates auto-themed datasets — datasets with
         * user-provided colors (tracked in _manualColorIndices) are skipped.
         */
        _reapplyThemeToDatasets(config, colors) {
            const series = this._seriesColors(colors);

            (config.data?.datasets || []).forEach((dataset, i) => {
                // Skip datasets with user-provided manual colors
                if (this._manualColorIndices.has(i)) return;

                Object.assign(dataset, this._datasetColors(config.type, dataset, i, series));
            });
        },

        /**
         * The colors of one dataset in the chart's palette, by chart type.
         *
         * A pie, a doughnut and a polar area color each slice or segment, so the series run along
         * the data. Every other type colors the dataset as a whole: the edge draws the line, the
         * outline of a bar and the points, and the fill the area under them, thinned as
         * `FILL_OPACITY` says. In the semantic palette fill and edge are the same color.
         *
         * @param {string} type - the chart's type
         * @param {object} dataset
         * @param {number} i - the dataset's index
         * @param {{fill: string, edge: string}[]} series - from `_seriesColors()`
         * @returns {object} the color properties to assign
         */
        _datasetColors(type, dataset, i, series) {
            const opacity = FILL_OPACITY[this._scheme];
            const thinned = (color, amount) => (amount >= 1 ? color : this._withOpacity(color, amount));

            if (['pie', 'doughnut', 'polarArea'].includes(type)) {
                const slices = series.slice(0, dataset.data?.length || 1);

                return {
                    backgroundColor: slices.map(({ fill }) => thinned(fill, opacity[type] ?? 1)),
                    borderColor: slices.map(({ edge }) => edge),
                };
            }

            const { fill, edge } = series[i % series.length];

            if (type === 'bar') {
                return { backgroundColor: thinned(fill, opacity.bar), borderColor: edge };
            }

            // Line, area, radar, scatter and bubble: the area under a line, the inside of a radar's
            // polygon and of a bubble are the thinned fill.
            return {
                backgroundColor: thinned(fill, opacity.line),
                borderColor: edge,
                pointBackgroundColor: edge,
            };
        },

        /**
         * Apply WireKit theme to a specific chart instance's options.
         *
         * Chart.js v4 resolves option values at construction time and caches
         * them per-chart — subsequent changes to `Chart.defaults.*` do not
         * propagate to existing charts. To make dark-mode switching work
         * without a page refresh, we must mutate `chart.options.*` on the
         * live instance for every property we care about (grid, ticks,
         * legend, tooltip, global text color), then call chart.update().
         *
         * Scale keys (`x`, `y`, `r`, etc.) are discovered via `chart.scales`,
         * the runtime map of scale instances Chart.js creates for this chart.
         * This works for cartesian (bar, line), radial (radar, polarArea)
         * and scale-less (pie, doughnut) charts alike.
         */
        _applyThemeToChartOptions(chart, colors, fontFamily) {
            const options = chart.options;
            const isDark = themeModeOf(this.$refs?.canvas ?? null) === 'dark';

            // A value the developer set at one of these places is theirs, as a color named on a
            // dataset is: it stays as written, and the theme recolors the rest. A token among them
            // is resolved again after this pass, by the token colors.
            const own = this._ownThemeOptions;
            const put = (target, key, path, value) => {
                if (! own.has(path)) {
                    target[key] = value;
                }
            };

            // Global text color + font family
            put(options, 'color', 'color', colors.textMuted);
            if (!options.font) options.font = {};
            put(options.font, 'family', 'font.family', fontFamily);

            // Per-scale grid + tick + axis-border colors. Walk chart.scales
            // (runtime instances) rather than options.scales (user config) so
            // we also reach auto-created scales that were never explicitly
            // configured by the caller.
            //
            // In Chart.js v4 the axis line itself lives under `scale.border`
            // (separate from `scale.grid` which is the inner tick lines). If
            // we only update grid.color the axis line stays stuck on whatever
            // was resolved at construction time — this is one of the "still
            // looks stale after dark-mode toggle" artifacts.
            Object.keys(chart.scales || {}).forEach((scaleId) => {
                if (!options.scales) options.scales = {};
                if (!options.scales[scaleId]) options.scales[scaleId] = {};
                const scale = options.scales[scaleId];
                if (!scale.grid) scale.grid = {};
                put(scale.grid, 'color', `scales.${scaleId}.grid.color`, colors.border);
                if (!scale.ticks) scale.ticks = {};
                put(scale.ticks, 'color', `scales.${scaleId}.ticks.color`, colors.textMuted);
                if (!scale.border) scale.border = {};
                put(scale.border, 'color', `scales.${scaleId}.border.color`, colors.border);

                // Radial charts (radar, polarArea) also expose angleLines and
                // pointLabels. Theme those too so the web lines don't stay
                // frozen on the initial-render color.
                if (scale.angleLines !== undefined || scale.pointLabels !== undefined
                    || chart.scales[scaleId]?.type === 'radialLinear') {
                    if (!scale.angleLines) scale.angleLines = {};
                    put(scale.angleLines, 'color', `scales.${scaleId}.angleLines.color`, colors.border);
                    if (!scale.pointLabels) scale.pointLabels = {};
                    put(scale.pointLabels, 'color', `scales.${scaleId}.pointLabels.color`, colors.textMuted);
                }
            });

            // Plugins: legend + tooltip
            if (!options.plugins) options.plugins = {};

            if (!options.plugins.legend) options.plugins.legend = {};
            if (!options.plugins.legend.labels) options.plugins.legend.labels = {};
            put(options.plugins.legend.labels, 'color', 'plugins.legend.labels.color', colors.textPrimary);

            // Tooltip theming — Chart.js defaults use a hard-coded dark bubble
            // (rgba(0,0,0,0.8) background, white text) which looks fine in
            // light mode but reads as a weirdly out-of-place dark blob on a
            // dark background. Mirror the background against the current
            // theme so the bubble remains a subtle elevated surface in both
            // modes.
            if (!options.plugins.tooltip) options.plugins.tooltip = {};
            const tooltip = options.plugins.tooltip;
            put(tooltip, 'backgroundColor', 'plugins.tooltip.backgroundColor', isDark
                ? 'rgba(244, 244, 245, 0.95)' // near-white bubble in dark mode
                : 'rgba(24, 24, 27, 0.9)');    // near-black bubble in light mode
            put(tooltip, 'titleColor', 'plugins.tooltip.titleColor', isDark ? '#18181b' : '#f4f4f5');
            put(tooltip, 'bodyColor', 'plugins.tooltip.bodyColor', isDark ? '#27272a' : '#e4e4e7');
            put(tooltip, 'borderColor', 'plugins.tooltip.borderColor', colors.border);
            put(tooltip, 'borderWidth', 'plugins.tooltip.borderWidth', 1);
            put(tooltip, 'titleFont', 'plugins.tooltip.titleFont.family', {
                ...(tooltip.titleFont || {}),
                family: fontFamily,
            });
            put(tooltip, 'bodyFont', 'plugins.tooltip.bodyFont.family', {
                ...(tooltip.bodyFont || {}),
                family: fontFamily,
            });
        },

        /**
         * Apply WireKit theme via Chart.js global defaults.
         *
         * Using Chart.defaults instead of mutating individual config objects
         * ensures Chart.js's internal Proxy-based option resolution stays
         * intact. Direct config mutation can replace Proxy objects with
         * plain objects, causing "setContext is not a function" errors
         * when Chart.js tries to resolve scriptable options.
         *
         * User-provided options in the config always take priority over
         * these defaults (Chart.js merges user → defaults automatically).
         *
         * Note: This only affects charts constructed after the call —
         * existing chart instances use cached options and must be
         * re-themed via _applyThemeToChartOptions() instead.
         *
         * Page-wide, and still right with charts in different theme scopes: each construction
         * writes its own chart's colors here immediately before `new Chart`, and the observer
         * below records that Chart.js keeps what it resolved at construction, so the defaults a
         * later chart writes do not repaint an earlier one.
         */
        _applyGlobalDefaults(colors, fontFamily) {
            const isDark = themeModeOf(this.$refs?.canvas ?? null) === 'dark';

            // Global text color and font
            Chart.defaults.color = colors.textMuted;
            Chart.defaults.font.family = fontFamily;

            // Scale (axes) theming — grid, ticks, and axis-line border
            Chart.defaults.scale.grid.color = colors.border;
            Chart.defaults.scale.ticks.color = colors.textMuted;
            if (Chart.defaults.scale.border) {
                Chart.defaults.scale.border.color = colors.border;
            }

            // Legend theming
            Chart.defaults.plugins.legend.labels.color = colors.textPrimary;

            // Tooltip theming — mirror the bubble surface against the active
            // theme so the popover reads as an elevated surface in both
            // light and dark mode instead of always being a dark blob.
            Chart.defaults.plugins.tooltip.backgroundColor = isDark
                ? 'rgba(244, 244, 245, 0.95)'
                : 'rgba(24, 24, 27, 0.9)';
            Chart.defaults.plugins.tooltip.titleColor = isDark ? '#18181b' : '#f4f4f5';
            Chart.defaults.plugins.tooltip.bodyColor = isDark ? '#27272a' : '#e4e4e7';
            Chart.defaults.plugins.tooltip.borderColor = colors.border;
            Chart.defaults.plugins.tooltip.borderWidth = 1;
            Chart.defaults.plugins.tooltip.titleFont = { family: fontFamily };
            Chart.defaults.plugins.tooltip.bodyFont = { family: fontFamily };
        },
    };
}
