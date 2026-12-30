/**
 * Shared theme-color helpers for chart adapters.
 *
 * Both wirekitChartJs and wirekitApexChart need to read the same WireKit
 * `--color-wk-*` CSS variables and resolve them to a paint-friendly format
 * (rgb()/rgba() — Tailwind v4's OKLCH source values are not reliably parsed
 * by Canvas 2D; SVG handles them natively but we use the same probe trick
 * for consistency across adapters).
 *
 * Three exported helpers:
 *
 * - `resolveThemeColors(style)` — read CSS vars + return `{accent, danger,
 *   success, warning, info, textPrimary, textMuted, border}` as rgb-string
 *   values, with mode-aware fallbacks if a variable is undeclared.
 *
 * - `palette(colors)` — 8-slot dataset palette (accent, danger, success,
 *   warning, info, plus three accents whose shade follows the mode). Identical across adapters
 *   so dataset 0 paints the same visual color whether Chart.js or
 *   ApexCharts is active.
 *
 * - `withOpacity(color, opacity)` — produce an rgba() variant from hex,
 *   rgb(), or rgba() inputs. Used by wirekitChartJs for dataset
 *   backgroundColor (line/area fills, bar fills); ApexCharts uses its
 *   own opacity helper internally so the function is exported for parity
 *   but not always called from the apex factory.
 */

/**
 * The theme a chart is drawn in: the nearest ancestor that sets one, `.dark` or `.light`, and the
 * document only when no ancestor does.
 *
 * Both classes scope the tokens of everything under them, so a light panel can sit on a dark page.
 * Reading the mode from `<html>` and `<body>` alone would give a chart in such a panel the page's
 * mode, its fallbacks and its tooltip. `closest()` includes the element itself and reaches
 * `<body>` and `<html>`, so a page that sets its theme there is still answered from there.
 *
 * @param {Element|null} element - the chart's own element, or null for the document's theme
 * @returns {'dark'|'light'}
 */
export function themeModeOf(element) {
    const scope = element && typeof element.closest === 'function' ? element.closest('.dark, .light') : null;
    if (scope) {
        return scope.classList.contains('dark') ? 'dark' : 'light';
    }

    return document.documentElement.classList.contains('dark') || document.body?.classList.contains('dark') === true
        ? 'dark'
        : 'light';
}

/**
 * Resolve WireKit theme colors from the current CSS-variable cascade.
 *
 * Implementation note — OKLCH probe trick: setting a CSS variable as
 * `color: var(--name)` on a hidden DOM element forces the browser to
 * resolve it through the cascade and emit the rgb()/rgba() representation
 * via getComputedStyle().color. Sidesteps Canvas 2D's spotty OKLCH parsing
 * (Chart.js silently falls back to black on OKLCH inputs in some browsers
 * we still support per the Tailwind v4 baseline).
 *
 * @param {CSSStyleDeclaration} style - getComputedStyle() result of any
 *   element inside the cascade we want to read (typically the chart's
 *   canvas or mount div). Must be in the live DOM so .dark on <html> /
 *   <body> propagates correctly.
 * @param {Element|null} [element] - the chart's own element. Its nearest `.dark` or `.light`
 *   decides the mode, and the probe that resolves each token hangs beside it, inside its cascade.
 * @param {{categorical?: boolean}} [options] - `categorical` also reads the chart palette's
 *   tokens (`chart`, `chartEdge`, `chartLabel`), for a chart drawn in that palette.
 * @returns {{
 *   accent: string,
 *   danger: string,
 *   success: string,
 *   warning: string,
 *   info: string,
 *   violet: string,
 *   pink: string,
 *   orange: string,
 *   textPrimary: string,
 *   textMuted: string,
 *   border: string,
 *   chart?: string[],
 *   chartEdge?: string[],
 *   chartLabel?: string
 * }} rgb()/rgba() string values for each token.
 */
export function resolveThemeColors(style, element = null, options = {}) {
    const isDark = themeModeOf(element) === 'dark';

    // Probe element: a hidden div beside the chart, or under <body> without one,
    // so var() resolves through the correct cascade. Appending to <html> would fail when
    // .dark is on <body> only (probe would be a sibling outside the cascade).
    //
    // A missing <body> costs the probe, not the page. Every call site here runs
    // inside the Alpine lifecycle, so a null body is not reachable today — but an
    // uncaught throw ends the evaluation of the entire bundle, and a page whose
    // script died renders completely while nothing on it is bound. That is a
    // disproportionate price for reading a color, and it is invisible: no error a
    // reader sees, no failing control, just a page that does nothing.
    // Beside the chart when there is one: a probe under <body> resolves every token in the page's
    // cascade, which is not the chart's inside a `.light` or `.dark` panel.
    const host = element?.parentElement ?? document.body ?? null;
    const probe = host ? document.createElement('div') : null;

    if (probe) {
        probe.style.display = 'none';
        host.appendChild(probe);
    }

    // Canvas 2D parser + paint-and-read pixel trick — forces every color
    // input into a definitive `rgb()` / `rgba()` representation regardless
    // of the source format (`oklch()`, `color(srgb ...)`, `hsl()`, `#rrggbb`,
    // bare color names, etc.). Just setting `ctx.fillStyle = colorStr` and
    // reading it back is not enough on Chrome 111+ baselines: when the input
    // is `oklch(...)`, the browser preserves the OKLCH literal in fillStyle,
    // and downstream code (isGrayscale, withOpacity, ApexCharts series.color)
    // either fails to parse it (silent black fallback) or paints it directly
    // — producing a chart-bars-render-pure-black bug.
    //
    // Painting a 1×1 pixel and reading the ImageData back gives us the
    // browser's actual sRGB-rendered pixel value, which is always rgb()/
    // rgba() regardless of source color space.
    const probeCanvas = document.createElement('canvas');
    probeCanvas.width = 1;
    probeCanvas.height = 1;
    const canvasCtx = probeCanvas.getContext('2d', { willReadFrequently: true });
    const normalizeToRgb = (colorStr) => {
        try {
            // Clear to fully transparent (so reading alpha is meaningful when
            // the source color itself carries an alpha channel).
            canvasCtx.clearRect(0, 0, 1, 1);
            canvasCtx.fillStyle = colorStr;
            canvasCtx.fillRect(0, 0, 1, 1);
            const data = canvasCtx.getImageData(0, 0, 1, 1).data;
            const [r, g, b, a] = data;
            // Alpha channel is 0..255 in ImageData; rgba() expects 0..1.
            return a === 255
                ? `rgb(${r}, ${g}, ${b})`
                : `rgba(${r}, ${g}, ${b}, ${(a / 255).toFixed(3)})`;
        } catch {
            // Invalid color → preserve original so the rest of the pipeline
            // still has something to work with.
            return colorStr;
        }
    };

    const resolve = (varName, fallbackLight, fallbackDark) => {
        const raw = style.getPropertyValue(varName).trim();
        // Without a probe there is no cascade to read the variable through, so the
        // mode-aware fallback answers — the same answer an undeclared variable gets.
        if (!raw || !probe) {
            return isDark ? fallbackDark : fallbackLight;
        }
        probe.style.color = `var(${varName})`;
        const rgb = getComputedStyle(probe).color;
        probe.style.color = '';
        return normalizeToRgb(rgb);
    };

    // Test whether a resolved color string is effectively grayscale —
    // R, G, B channels within an 8-unit window of each other (0..255 scale).
    // Reads from the Canvas-normalized output so we only have to handle
    // rgb()/rgba()/#rrggbb — not oklch()/color()/etc.
    const isGrayscale = (colorStr) => {
        const m = colorStr.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
        if (m) {
            const r = +m[1];
            const g = +m[2];
            const b = +m[3];
            return Math.max(r, g, b) - Math.min(r, g, b) <= 8;
        }
        const hex = colorStr.match(/^#([\da-f]{2})([\da-f]{2})([\da-f]{2})$/i);
        if (hex) {
            const r = parseInt(hex[1], 16);
            const g = parseInt(hex[2], 16);
            const b = parseInt(hex[3], 16);
            return Math.max(r, g, b) - Math.min(r, g, b) <= 8;
        }

        return false;
    };

    // The surface every series is read against: the one the chart stands on. The chart paints no
    // background of its own, and every surface WireKit paints declares `--color-wk-surface` for
    // what it holds, a card, a footer or a muted band; on the page it is the page's background.
    const background = resolve('--color-wk-surface', '#ffffff', '#0a0a0a');

    // WCAG relative luminance of an rgb()/rgba() or #rrggbb string, or null for anything else. An
    // unparseable color is left alone below rather than second-guessed.
    const luminance = (colorStr) => {
        let channels = null;
        const rgb = colorStr.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
        const hex = colorStr.match(/^#([\da-f]{2})([\da-f]{2})([\da-f]{2})$/i);

        if (rgb) {
            channels = [rgb[1], rgb[2], rgb[3]].map(Number);
        } else if (hex) {
            channels = [hex[1], hex[2], hex[3]].map((part) => parseInt(part, 16));
        }

        if (!channels) {
            return null;
        }

        const [r, g, b] = channels.map((value) => {
            const c = value / 255;
            return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
        });

        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };

    const contrastWithBackground = (colorStr) => {
        const color = luminance(colorStr);
        const surface = luminance(background);

        if (color === null || surface === null) {
            return Infinity;
        }

        return (Math.max(color, surface) + 0.05) / (Math.min(color, surface) + 0.05);
    };

    // Chart-DATA colors (fills, strokes, dataset colors). These must be visible against the chart
    // background: WCAG 1.4.11 asks 3:1 of graphics a reader needs to understand the content, and a
    // series is exactly that. Two cases hand a series to the chart's own shade of the hue:
    //
    //   * A gray token. The WireKit Default theme's accent is `oklch(20.5% 0 0)`, near-black for UI
    //     chrome, which would render a chart polygon as a black blob. Themes that do want neutral
    //     charts can use a chroma > 0 oklch (e.g. `oklch(50% 0.01 250)`) or a hex/rgb declaration.
    //   * A token under 3:1 against the background. The default warning token is shared with every
    //     warning surface in the library and falls under 3:1 on white; the substitute keeps the
    //     series legible without changing the token for everything else that reads it.
    //
    // The substitutes are 600 shades in light mode and 200 shades in dark mode, and each clears 3:1
    // against the default background of its mode.
    const resolveChartColor = (varName, fallbackLight, fallbackDark) => {
        const resolved = resolve(varName, fallbackLight, fallbackDark);
        if (isGrayscale(resolved) || contrastWithBackground(resolved) < 3) {
            return isDark ? fallbackDark : fallbackLight;
        }
        return resolved;
    };

    const colors = {
        // Chart-data substitutes: Tailwind 600 shades in light mode, 200 shades in dark mode. A 600
        // shade is the lightest step of each hue that clears 3:1 on white; the dark 200 shades clear
        // it many times over.
        //
        // Sky-blue replaces flat blue for a friendlier accent default;
        // rose replaces red for a less-alarming negative signal that still
        // reads as semantic. The light/dark pair is deliberate — a chart
        // toggling between modes must visibly recolor to signal the theme
        // change, otherwise dark-mode regression tests fail and developers
        // perceive the chart as not theme-aware.
        accent:      resolveChartColor('--color-wk-accent', '#0284c7', '#bae6fd'),
        danger:      resolveChartColor('--color-wk-danger', '#e11d48', '#fecdd3'),
        success:     resolveChartColor('--color-wk-success', '#16a34a', '#bbf7d0'),
        warning:     resolveChartColor('--color-wk-warning', '#d97706', '#fde68a'),
        info:        resolveChartColor('--color-wk-info', '#0891b2', '#a5f3fc'),
        // The three accents after the five intents carry no meaning and no token of their own, so
        // their shade follows the mode, on the same rule as the substitutes above.
        violet:      isDark ? '#c4b5fd' : '#7c3aed',
        pink:        isDark ? '#f9a8d4' : '#db2777',
        orange:      isDark ? '#fdba74' : '#ea580c',
        // UI-chrome tokens (text, muted, border) stay strictly themed — a
        // neutral theme should keep neutral text and borders; only chart-
        // data fills get the legibility fallback above.
        textPrimary: resolve('--color-wk-text', '#18181b', '#f4f4f5'),
        textMuted:   resolve('--color-wk-text-muted', '#71717a', '#a1a1aa'),
        border:      resolve('--color-wk-border', '#e4e4e7', '#52525b'),
    };

    // The categorical palette, read only for a chart drawn in it. A fill and an edge per series:
    // the edge carries the data and holds 3:1 on the page, the pastel fill need not. Taken as the
    // tokens give them, with no substitute: they are chart colors by declaration. The fallbacks are
    // the shipped values, for a page without the stylesheet.
    if (options.categorical) {
        colors.chart = [
            resolve('--color-wk-chart-1', '#80b7eb', '#679dd0'),
            resolve('--color-wk-chart-2', '#f0e399', '#d5c980'),
            resolve('--color-wk-chart-3', '#adeeff', '#93d3e4'),
            resolve('--color-wk-chart-4', '#e79a8f', '#cc8177'),
            resolve('--color-wk-chart-5', '#d3c178', '#b9a85f'),
            resolve('--color-wk-chart-6', '#80d5b5', '#66bb9c'),
            resolve('--color-wk-chart-7', '#c4ceff', '#abb4e4'),
            resolve('--color-wk-chart-8', '#d59bcc', '#bb82b2'),
        ];
        colors.chartEdge = [
            resolve('--color-wk-chart-1-edge', '#4694da', '#80b7eb'),
            resolve('--color-wk-chart-2-edge', '#9e8f2f', '#f0e399'),
            resolve('--color-wk-chart-3-edge', '#29798b', '#adeeff'),
            resolve('--color-wk-chart-4-edge', '#c45c51', '#e79a8f'),
            resolve('--color-wk-chart-5-edge', '#86720e', '#d3c178'),
            resolve('--color-wk-chart-6-edge', '#1b9673', '#80d5b5'),
            resolve('--color-wk-chart-7-edge', '#6974c9', '#c4ceff'),
            resolve('--color-wk-chart-8-edge', '#bd75b3', '#d59bcc'),
        ];
        colors.chartLabel = resolve('--color-wk-chart-label', '#171717', '#171717');
    }

    probe?.remove();
    return colors;
}

/**
 * 8-slot dataset palette. Identical across Chart.js + ApexCharts adapters
 * so a chart's dataset[0] paints in the same brand color regardless of
 * which library renders it.
 *
 * @param {ReturnType<resolveThemeColors>} colors
 * @returns {string[]}
 */
export function palette(colors) {
    return [
        colors.accent,
        colors.danger,
        colors.success,
        colors.warning,
        colors.info,
        // Slots 6-8 are non-semantic accents (no "this means good/bad" meaning): violet, pink,
        // orange. Together with the five semantic slots they cover up to 8 series without
        // repeating colors. Their shade follows the mode (see `resolveThemeColors`); the 300 shades
        // remain the answer for a caller that hands in a colors object of its own.
        colors.violet ?? '#c4b5fd',
        colors.pink ?? '#f9a8d4',
        colors.orange ?? '#fdba74',
    ];
}

/**
 * The fill and the edge of each series in the palette a chart asks for.
 *
 * `semantic` is the palette above with the same color as both, which is how the adapters have always
 * drawn a series. `categorical` is the chart tokens, a pastel fill and the edge that carries the
 * data, and needs `resolveThemeColors(…, { categorical: true })`; without them it falls back to
 * `semantic`.
 *
 * @param {ReturnType<resolveThemeColors>} colors
 * @param {string} [scheme] - `semantic` or `categorical`
 * @returns {{fill: string, edge: string}[]}
 */
export function seriesColors(colors, scheme = 'semantic') {
    if (scheme === 'categorical' && Array.isArray(colors.chart) && Array.isArray(colors.chartEdge)) {
        return colors.chart.map((fill, i) => ({ fill, edge: colors.chartEdge[i] ?? fill }));
    }

    return palette(colors).map((color) => ({ fill: color, edge: color }));
}

/**
 * The palette a chart's configuration names. The server writes `wkPalette` only for a chart drawn
 * in the categorical palette, so a configuration without the key is `semantic`, the palette every
 * chart was drawn in before there was a choice.
 *
 * @param {object|null|undefined} config
 * @returns {'semantic'|'categorical'}
 */
export function paletteSchemeOf(config) {
    return config?.wkPalette === 'categorical' ? 'categorical' : 'semantic';
}

/**
 * Produce an rgba() variant from hex (#rrggbb), rgb(r, g, b), or rgba()
 * input. hsl() / oklch() / etc. fall through unchanged.
 *
 * @param {string} color
 * @param {number} opacity 0..1
 * @returns {string}
 */
export function withOpacity(color, opacity) {
    if (color.startsWith('#')) {
        const r = parseInt(color.slice(1, 3), 16);
        const g = parseInt(color.slice(3, 5), 16);
        const b = parseInt(color.slice(5, 7), 16);
        return `rgba(${r}, ${g}, ${b}, ${opacity})`;
    }
    if (color.startsWith('rgb(')) {
        return color.replace('rgb(', 'rgba(').replace(')', `, ${opacity})`);
    }
    if (color.startsWith('rgba(')) {
        return color.replace(/,\s*[\d.]+\)$/, `, ${opacity})`);
    }
    return color;
}

/**
 * Walk a config object and resolve every `var(--token-name)` string into
 * its rgb()/rgba() literal — using the same canvas-paint-and-read probe
 * resolveThemeColors() uses for its outer palette. Returns a new object
 * tree; the input is not mutated.
 *
 * Why this exists: ApexCharts (and Chart.js) consume color strings via
 * SVG `fill="…"` attributes / Canvas `fillStyle`. Neither path accepts
 * `var(--name)` — SVG attribute values aren't parsed for CSS vars, and
 * Canvas ignores them silently. The adapter resolves the outer palette
 * via `resolveThemeColors()`, and this walk resolves the per-dataset,
 * per-range and per-annotation colors: without it,
 * `color: 'var(--color-wk-success)'` in a series object would reach
 * ApexCharts as the literal string, and the chart would fall back to its
 * default blue first-series color. The same holds for heatmap
 * `colorScale.ranges[].color`, annotation `fillColor`, candlestick stroke
 * colors and timeline `fillColor`.
 *
 * With the walk, a developer can write `'color' => 'var(--color-wk-success)'`
 * in any nested option, and the color resolves and follows `.dark`, because
 * `resolveThemeColors()`'s probe re-runs on every paint cycle.
 *
 * @param {*} node — anything; primitives + arrays + objects walk fine.
 * @param {CSSStyleDeclaration} style — getComputedStyle of an element inside the live cascade
 *   (typically the chart mount element). Read first: it is the cheapest source for a token's
 *   value.
 * @param {Map<string, string>} [cache] — one resolution per variable per walk. A themed config
 *   repeats the same handful of tokens across series, annotations, gradient stops and the
 *   heatmap scale, and nothing between two occurrences in one walk can change the answer.
 * @param {{ctx?: CanvasRenderingContext2D}} [scratch] — one 1x1 canvas for the whole walk. It
 *   is cheap to draw on and not cheap to create.
 * @returns {*} — the input shape with every `var(--…)` substring resolved.
 */
export function resolveCssVarsDeep(node, style, cache = new Map(), scratch = {}) {
    if (typeof node === 'string') {
        if (!node.includes('var(--')) return node;
        // Reuse the same canvas + probe trick the outer palette uses so
        // the resolved value is always a paint-ready rgb()/rgba() string.
        // Inlined here (rather than exported from resolveThemeColors's
        // closure) so we can resolve multiple var()s in one string —
        // e.g. ApexCharts gradient stops carrying two var() colors.
        return node.replace(/var\((--[a-zA-Z0-9-]+)\)/g, (_match, varName) => {
            // Resolved once per variable per walk. A themed ApexCharts config repeats the
            // same handful of tokens across series, annotations, gradient stops and the
            // heatmap color scale, and resolving every occurrence would build a DOM probe, force
            // a layout read through getComputedStyle, and allocate a fresh Canvas 2D context.
            // The answer is identical every time — nothing between two occurrences in one
            // walk can change it.
            if (cache.has(varName)) return cache.get(varName);

            // The caller's own computed style is the cheapest source and was already being
            // passed in: `style` is getComputedStyle() of an element inside the live cascade,
            // which is exactly what a var() has to resolve against. It was accepted and never
            // read, so every lookup went the long way round instead.
            let computed = style ? style.getPropertyValue(varName).trim() : '';

            if (!computed) {
                // Same reasoning as the probe in `resolveThemeColors()` above: no <body>
                // means no cascade to read through, and the honest answer is to hand the
                // caller its own `var(…)` back rather than to take the page down over it.
                // `scratch.host` is the chart's own neighborhood when the caller passes one, so a
                // nested var() resolves in the chart's cascade rather than the page's.
                const host = scratch.host ?? document.body;
                if (!host) return _match;

                const probe = document.createElement('div');
                probe.style.display = 'none';
                host.appendChild(probe);
                probe.style.color = `var(${varName})`;
                computed = getComputedStyle(probe).color;
                probe.remove();
            }

            if (!computed) return _match;

            // Canvas-paint-and-read to force a definitive rgb()/rgba() value (oklch literals
            // would survive the var() resolution but break Canvas 2D / older ApexCharts
            // release paths). One canvas for the whole walk, kept on the scratch object —
            // a 1x1 context is cheap to draw on and not cheap to create.
            scratch.ctx ??= (() => {
                const canvas = document.createElement('canvas');
                canvas.width = 1;
                canvas.height = 1;

                return canvas.getContext('2d', { willReadFrequently: true });
            })();

            const ctx = scratch.ctx;

            // Declared without an initializer: both branches below assign it, so seeding it
            // with `computed` is a write nothing reads.
            let resolved;

            try {
                ctx.clearRect(0, 0, 1, 1);
                ctx.fillStyle = computed;
                ctx.fillRect(0, 0, 1, 1);
                const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;
                resolved = a === 255
                    ? `rgb(${r}, ${g}, ${b})`
                    : `rgba(${r}, ${g}, ${b}, ${(a / 255).toFixed(3)})`;
            } catch {
                resolved = computed;
            }

            cache.set(varName, resolved);

            return resolved;
        });
    }
    if (Array.isArray(node)) {
        return node.map((item) => resolveCssVarsDeep(item, style, cache, scratch));
    }
    if (node && typeof node === 'object') {
        const out = {};
        for (const key of Object.keys(node)) {
            out[key] = resolveCssVarsDeep(node[key], style, cache, scratch);
        }
        return out;
    }
    return node;
}
