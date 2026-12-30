import { resolveThemeColors, palette, seriesColors, paletteSchemeOf, resolveCssVarsDeep, themeModeOf } from '../utils/chart-theme-colors.js';
import { prefersReducedMotion, watchReducedMotion } from '../utils/motion.js';
import { awaitPeer } from '../utils/await-peer.js';
import { chartServerDataNow, followChartServerData } from '../utils/chart-server-data.js';
import { queueChartBuild } from '../utils/chart-build-queue.js';
import { formatDecimal } from '../utils/locale-number.js';
import { keepRaw } from '../utils/keep-raw.js';
import { followPointLink, pointLink, takePointLinks } from '../utils/chart-point-links.js';
import { takeTooltipExtras, tooltipExtraRows } from '../utils/chart-tooltip-extras.js';
import { drawnText, watchLabelTips } from '../utils/chart-label-tips.js';
import { streamTrimCount } from '../utils/stream-trim.js';
import { graphemesOf } from '../utils/graphemes.js';

/**
 * The y-axis label formatters the kit sets itself, on an axis that has none of its own. They are the
 * axis' default, so the tooltip leaves its values to its own formatting rather than to one of them.
 */
const kitAxisFormatters = new WeakSet();

/**
 * The tooltip title formatters the kit sets itself, the escaped series name and a colon, where the
 * page sets none. The tooltip writes that default itself, as text.
 */
const kitTitleFormatters = new WeakSet();

/**
 * The names of the rows the tooltip adds for a candlestick, a boxplot and a bubble, which no series
 * carries. The chart view hands them over in the application's language as `tooltip.wkRowNames`;
 * these are the English ones for a chart built without it. Q1 and Q3 are the quartile symbols every
 * shipped language writes the same way, so they are not looked up.
 */
const ROW_NAMES = Object.freeze({
    open: 'Open price',
    high: 'High',
    low: 'Low',
    close: 'Close price',
    max: 'Max',
    q3: 'Q3',
    median: 'Median',
    q1: 'Q1',
    min: 'Min',
    size: 'Size',
});

/**
 * The chart's own value format, from the wk* keys the PHP adapter threads onto `tooltip` when the
 * developer sets `valueDecimals`, `valuePrefix` or `valueSuffix` on <x-wirekit-chart>: the decimals
 * in the application's locale (`tooltip.wkLocale`), then the prefix and the suffix. Only genuine
 * finite numbers are formatted. Composite values (a range "a – b", OHLC tuples already joined to
 * strings) and non-numeric labels pass through untouched, and with none of the three set a number
 * is written as it comes. `sets` says whether the chart sets any of them.
 *
 * The tooltip and a treemap's cell labels both write values through this, so a value reads the same
 * in both places. A series that names its own decimals (`seriesDecimals`) is written with them in
 * place of the chart's, inside the chart's prefix and suffix: counts beside a rate read `12` and
 * `4,53`, where one setting for the chart wrote `12,00`.
 *
 * @param {object} [tooltip] the chart's `tooltip` config
 * @param {number|null} [places] the decimals of one series, which take the chart's place
 * @returns {{format: (v: *) => *, sets: boolean}}
 */
export function chartValueFormat(tooltip, places = null) {
    const t = tooltip || {};
    // Clamped to toFixed()'s legal 0–100 range. The PHP adapter already clamps, but
    // Number.prototype.toFixed() throws a RangeError for any out-of-range argument, so no caller can
    // crash a render with a stray decimals value.
    const decimals = (typeof places === 'number' && Number.isFinite(places))
        ? Math.min(100, Math.max(0, Math.trunc(places)))
        : (typeof t.wkValueDecimals === 'number' && Number.isFinite(t.wkValueDecimals))
            ? Math.min(100, Math.max(0, Math.trunc(t.wkValueDecimals)))
            : null;
    const prefix = t.wkValuePrefix || '';
    const suffix = t.wkValueSuffix || '';
    const locale = t.wkLocale || undefined;
    const grouping = chartValueGrouping(t);

    return {
        sets: decimals !== null || prefix !== '' || suffix !== '',
        format: (v) => {
            if (typeof v === 'number' && Number.isFinite(v)) {
                // Without decimals of its own a value keeps the digits it has, written in the
                // locale and grouped, so a German page reads `278.984,46` rather than `278984.46`.
                const n = decimals !== null ? formatDecimal(v, locale, decimals, decimals, grouping) : formatDecimal(v, locale, 20, 0, grouping);

                return `${prefix}${n}${suffix}`;
            }

            return v;
        },
    };
}

/**
 * The decimals a series names for its own values, `decimals` on its dataset, clamped to the 0–100
 * that toFixed() takes, or null where it names none. The adapter hands it on with the series.
 *
 * @param {object} [series] one entry of the chart's `series`
 * @returns {number|null}
 */
export function seriesDecimals(series) {
    const d = series && typeof series === 'object' ? series.decimals : undefined;

    return (typeof d === 'number' && Number.isFinite(d)) ? Math.min(100, Math.max(0, Math.trunc(d))) : null;
}

/**
 * How the values a chart writes group their thousands: the locale's way unless the chart turns it
 * off (`tooltip.wkValueGrouping: false`), with the marks of the application's own number format
 * where it gave one (`tooltip.wkNumberSeparators`).
 *
 * @param {object} [tooltip] the chart's `tooltip` config
 * @returns {boolean|{group: string, decimal: string}}
 */
export function chartValueGrouping(tooltip) {
    const t = tooltip || {};

    if (t.wkValueGrouping === false) {
        return false;
    }

    const marks = t.wkNumberSeparators;

    return marks && typeof marks === 'object' && typeof marks.group === 'string' && typeof marks.decimal === 'string'
        ? { group: marks.group, decimal: marks.decimal }
        : true;
}

/**
 * The label formatter of a treemap whose cells show their value under their name, which
 * `dataLabels.wkShowValue` asks for. ApexCharts writes a cell's label from what
 * `dataLabels.formatter` returns, and a list of two is two lines. With
 * `plotOptions.treemap.dataLabels.format: 'truncate'` it writes the return as one string, so there
 * the name and the value share a line. The value is written as the tooltip writes it: in the
 * chart's own format, with the decimals its series names where it names them (`seriesDecimals`),
 * and a cell without a finite value keeps its name alone. The series are read where the tooltip
 * reads them, from the chart ApexCharts hands the formatter, else from those given here.
 *
 * @param {object} [tooltip] the chart's `tooltip` config, which carries the value format
 * @param {boolean} [oneLine] whether the treemap truncates its labels to one line
 * @param {?Array<object>} [series] the chart's series, for a formatter called without the chart
 * @returns {(text: string, op: {value?: *, seriesIndex?: number, w?: object}) => (string|string[])}
 */
export function treemapValueLabel(tooltip, oneLine = false, series = null) {
    const formats = new Map();
    const formatWith = (decimals) => {
        const key = decimals === null ? 'chart' : decimals;

        if (! formats.has(key)) {
            formats.set(key, chartValueFormat(tooltip, decimals).format);
        }

        return formats.get(key);
    };

    return (text, op) => {
        const value = op ? op.value : undefined;

        if (typeof value !== 'number' || ! Number.isFinite(value)) {
            return text;
        }

        const list = Array.isArray(op.w?.config?.series) ? op.w.config.series : series;
        const decimals = Array.isArray(list) && Number.isInteger(op.seriesIndex) ? seriesDecimals(list[op.seriesIndex]) : null;
        const written = String(formatWith(decimals)(value));

        return oneLine ? `${text} · ${written}` : [text, written];
    };
}

/**
 * Unified tooltip renderer for every ApexCharts type. Emits ApexCharts'
 * native CSS classes (`.apexcharts-tooltip-title`,
 * `.apexcharts-tooltip-series-group`, `.apexcharts-tooltip-marker`,
 * `.apexcharts-tooltip-text-y-label/value`) — ApexCharts' own stylesheet
 * then renders the gray header + white body + circle marker layout
 * automatically. We only control the shape of the data: header always
 * = x-axis category / x-value, body always = one row per stat (marker
 * + label + value). Per-chart-type renderers ship with inconsistent
 * roles (range-bar puts series-name as header; scatter puts x-value
 * as header; pie has no header). The unified renderer locks the
 * scatter-bubble layout — the one shape that reads correctly for
 * every type — onto every apex demo without touching ApexCharts'
 * visual styling.
 *
 * The PHP adapter ships a `WIREKIT_DEFAULT_TOOLTIP` sentinel under
 * `tooltip.custom`; the Alpine factory swaps it for this function each
 * time it themes the options for ApexCharts, when the chart is created and
 * on every theme change.
 *
 * `extras` are the further values the chart names for each point without a series of their own,
 * written on the server (utils/chart-tooltip-extras.js); each with a value at the point adds a row
 * under the series' values.
 */
function renderUnifiedTooltip({ series, seriesIndex, dataPointIndex, w, extras = null }) {
    const cfg = (w && w.config) || {};
    const g = (w && w.globals) || {};
    const apexType = cfg.chart && cfg.chart.type;
    // The application's locale, handed over by the PHP side as `tooltip.wkLocale`, so a date
    // reads in the language of the page around it rather than of the reader's browser. A tag the
    // runtime rejects falls back to the browser's own preference instead of breaking the hover.
    const appLocale = (cfg.tooltip && cfg.tooltip.wkLocale) || undefined;
    const rowNames = Object.assign({}, ROW_NAMES, (cfg.tooltip && cfg.tooltip.wkRowNames) || {});
    const dateOptions = { month: 'short', day: '2-digit', year: 'numeric' };
    // A date is written as the chart's date axis writes one: in `tooltip.x.format` when the options
    // give one, otherwise as a date in the application's locale, and in UTC unless
    // `xaxis.labels.datetimeUTC` is false, which is the zone the axis itself is labeled in.
    const xaxis = cfg.xaxis || {};
    const dateAxis = xaxis.type === 'datetime';
    const utc = !(xaxis.labels && xaxis.labels.datetimeUTC === false);
    const xFormat = (cfg.tooltip && cfg.tooltip.x && typeof cfg.tooltip.x.format === 'string') ? cfg.tooltip.x.format : null;
    const writeDate = (ms) => {
        // A number past the range a Date holds is no instant; it is written as the number it is.
        if (Number.isNaN(new Date(ms).getTime())) {
            return String(ms);
        }

        if (xFormat) {
            return formatApexDate(new Date(ms), xFormat, utc, appLocale);
        }

        // The Gregorian calendar, as the axis is labeled, whatever calendar the locale prefers.
        const options = { ...dateOptions, calendar: 'gregory', ...(utc ? { timeZone: 'UTC' } : {}) };
        try {
            return new Date(ms).toLocaleDateString(appLocale, options);
        } catch {
            return new Date(ms).toLocaleDateString(undefined, options);
        }
    };
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const tcfg = cfg.tooltip || {};
    // The chart's own value format, which a treemap's cell labels share (see `chartValueFormat`).
    const { format: fmtValue } = chartValueFormat(tcfg);
    // A series writes its values in that format, or with the decimals it names itself.
    const seriesFormats = new Map();
    const formatOf = (sIdx) => {
        if (! seriesFormats.has(sIdx)) {
            seriesFormats.set(sIdx, chartValueFormat(tcfg, seriesDecimals(cfg.series && cfg.series[sIdx])));
        }

        return seriesFormats.get(sIdx);
    };

    // A value of a series is written with the decimals of the series, or the chart's own
    // `valueDecimals`, `valuePrefix` or `valueSuffix`, where one is set. Otherwise a formatter of
    // the page writes it, as it does in ApexCharts' own tooltip: `tooltip.y.formatter` (the series'
    // entry where `tooltip.y` is a list), else the label formatter of the series' y-axis. The
    // chart's options are JSON, so such a formatter is one the page set for every chart. What it
    // returns is written as text.
    const yaxes = Array.isArray(cfg.yaxis) ? cfg.yaxis : [cfg.yaxis];
    const pageValueFormatter = (sIdx) => {
        const y = tcfg.y;
        const forTooltip = Array.isArray(y) ? y[sIdx] && y[sIdx].formatter : y && y.formatter;
        if (typeof forTooltip === 'function') {
            return forTooltip;
        }
        const axis = yaxes[sIdx] || yaxes[0];
        const forAxis = axis && axis.labels && axis.labels.formatter;

        return (typeof forAxis === 'function' && ! kitAxisFormatters.has(forAxis)) ? forAxis : null;
    };
    const writeValue = (v, sIdx) => {
        const { format, sets } = formatOf(sIdx);
        const formatter = (! sets && typeof v === 'number' && Number.isFinite(v)) ? pageValueFormatter(sIdx) : null;
        if (formatter) {
            const written = formatter(v, { series, seriesIndex: sIdx, dataPointIndex, w });

            return written === undefined || written === null ? v : written;
        }

        return format(v);
    };

    // Resolve x-label (header). Priority: hovered series' data-point `x`
    // (scatter / bubble / range-bar object form) → globals.labels (bar /
    // line / area / heatmap) → globals.categoryLabels → seriesX (numeric).
    const hoveredEntry = (cfg.series && cfg.series[seriesIndex]) || {};
    const hoveredPoint = hoveredEntry && hoveredEntry.data && hoveredEntry.data[dataPointIndex];
    let xLabel = '';
    if (hoveredPoint && typeof hoveredPoint === 'object' && !Array.isArray(hoveredPoint) && 'x' in hoveredPoint) {
        xLabel = hoveredPoint.x;
    } else if (
        g.labels && g.labels[dataPointIndex] !== undefined
        // …except when ApexCharts has rewritten the axis under us, which it does for a
        // line or area chart given `xaxis.categories`: it empties `categories`, sets
        // `type: 'numeric'` and `isXNumeric: true`, moves the strings to
        // `globals.categoryLabels`, and leaves `globals.labels` holding the numeric
        // positions. Reading `labels` first then puts the data-point index in the header
        // where the date belongs — `15` instead of `08/18/2026`.
        //
        // Decided on the value rather than on `isXNumeric` or the chart type, because the
        // rewrite is the thing that matters and nothing guarantees it stays tied to one
        // type: a number here with a string at the same index of `categoryLabels` means it
        // happened, whatever the chart is called. A chart whose labels really are numbers
        // has no string there and keeps taking this branch.
        && !(typeof g.labels[dataPointIndex] === 'number'
            && g.categoryLabels
            && typeof g.categoryLabels[dataPointIndex] === 'string')
    ) {
        xLabel = g.labels[dataPointIndex];
    } else if (g.categoryLabels && g.categoryLabels[dataPointIndex] !== undefined) {
        xLabel = g.categoryLabels[dataPointIndex];
    } else if (g.seriesX && g.seriesX[seriesIndex] && g.seriesX[seriesIndex][dataPointIndex] !== undefined) {
        xLabel = g.seriesX[seriesIndex][dataPointIndex];
    }

    // On a date axis the point's x is a date, which ApexCharts parsed into `seriesX` from a number
    // or from a string such as `2024-12-02`. Written as handed over, the title would be the raw
    // timestamp, or the string without its format. ApexCharts titles with a date when the x it
    // drew is numeric; a timeline's x is its category, which stays the title.
    if (dateAxis && g.isXNumeric) {
        const parsed = g.seriesX && g.seriesX[seriesIndex] ? g.seriesX[seriesIndex][dataPointIndex] : undefined;
        const instant = typeof parsed === 'number' ? parsed : xLabel;
        if (typeof instant === 'number' && Number.isFinite(instant)) {
            // ApexCharts reads `tooltip.x.format` only where neither the title nor the axis labels
            // have a formatter; where one is set, it decides the title, with the arguments
            // ApexCharts hands it. The component's options are JSON, so such a formatter comes from
            // the page's own options, and what it returns is written as text like every title.
            const ownTitle = typeof (cfg.tooltip && cfg.tooltip.x && cfg.tooltip.x.formatter) === 'function';
            const ownLabels = typeof (xaxis.labels && xaxis.labels.formatter) === 'function';
            const titled = (w.formatters && w.formatters.ttKeyFormatter) || g.ttKeyFormatter;
            if ((ownTitle || ownLabels) && typeof titled === 'function') {
                xLabel = (ownTitle
                    ? titled(instant, { series, seriesIndex, dataPointIndex, w })
                    : titled(instant, instant, {
                        i: undefined,
                        dateFormatter: (date, format) => formatApexDate(date, format, utc, appLocale),
                        w,
                    })) ?? instant;
            } else {
                xLabel = writeDate(instant);
            }
        }
    }

    // The two ends of a range, as ApexCharts parsed them from whichever form the point took
    // (`{ x, y: [a, b] }`, `[x, [a, b]]`), and the given pair where it has not parsed any.
    // ApexCharts writes them as dates on a timeline on a date axis and as values on every other
    // range chart, a range column or a range area, whose dates are on the other axis.
    const timeline = dateAxis && Boolean(g.isRangeBar);
    const writeRange = (sIdx, given) => {
        const start = g.seriesRangeStart && g.seriesRangeStart[sIdx] ? g.seriesRangeStart[sIdx][dataPointIndex] : undefined;
        const end = g.seriesRangeEnd && g.seriesRangeEnd[sIdx] ? g.seriesRangeEnd[sIdx][dataPointIndex] : undefined;
        const ends = (start !== undefined && end !== undefined) ? [start, end] : given;
        const writeEnd = (v) => ((timeline && typeof v === 'number' && Number.isFinite(v)) ? writeDate(v) : writeValue(v, sIdx));

        return `${writeEnd(ends[0])} – ${writeEnd(ends[1])}`;
    };

    // Per-series row builder — extracts the {label, value} pairs for one
    // series at the given data-point index. Used in both shared and
    // single-series modes. Each pair becomes one body row.
    const rowsForSeries = (sIdx) => {
        const entry = (cfg.series && cfg.series[sIdx]) || {};
        const sName = (typeof entry === 'object' && entry.name) || '';
        const rawPoint = entry && entry.data && entry.data[dataPointIndex];
        const rows = [];

        // A candlestick and a boxplot are read from what ApexCharts parsed, because the length of
        // a point does not say what it is: ApexCharts takes `{ x, y: [...] }`, `[x, [...]]` and a
        // flat list with the x in front, where a candle `[x, open, high, low, close]` is as long
        // as the five numbers of a boxplot.
        const kind = (typeof entry === 'object' && entry.type) || apexType;
        if (kind === 'candlestick' || kind === 'boxPlot') {
            const [o, h, m, l, c] = ['O', 'H', 'M', 'L', 'C'].map((part) => {
                const parsed = g[`seriesCandle${part}`];

                return parsed && parsed[sIdx] ? parsed[sIdx][dataPointIndex] : undefined;
            });
            if (o !== undefined && c !== undefined) {
                return kind === 'boxPlot'
                    ? [{ label: rowNames.max, value: c }, { label: rowNames.q3, value: l }, { label: rowNames.median, value: m }, { label: rowNames.q1, value: h }, { label: rowNames.min, value: o }]
                    : [{ label: rowNames.open, value: o }, { label: rowNames.high, value: h }, { label: rowNames.low, value: l }, { label: rowNames.close, value: c }];
            }
        }

        if (Array.isArray(rawPoint) && rawPoint.length === 5) {
            // Boxplot tuple [min, Q1, median, Q3, max]
            const [min, q1, med, q3, max] = rawPoint;
            rows.push({ label: rowNames.max, value: max });
            rows.push({ label: rowNames.q3, value: q3 });
            rows.push({ label: rowNames.median, value: med });
            rows.push({ label: rowNames.q1, value: q1 });
            rows.push({ label: rowNames.min, value: min });
        } else if (Array.isArray(rawPoint) && rawPoint.length === 4) {
            // Candlestick tuple [open, high, low, close]
            const [o, h, l, c] = rawPoint;
            rows.push({ label: rowNames.open, value: o });
            rows.push({ label: rowNames.high, value: h });
            rows.push({ label: rowNames.low, value: l });
            rows.push({ label: rowNames.close, value: c });
        } else if (rawPoint && typeof rawPoint === 'object' && !Array.isArray(rawPoint)) {
            // Object form — scatter/bubble {x,y,z?}, range-bar {x,y:[a,b]},
            // candlestick {x,y:[O,H,L,C]}, boxplot {x,y:[5-tuple]}.
            const y = rawPoint.y;
            if (Array.isArray(y) && y.length === 5) {
                const [min, q1, med, q3, max] = y;
                rows.push({ label: rowNames.max, value: max });
                rows.push({ label: rowNames.q3, value: q3 });
                rows.push({ label: rowNames.median, value: med });
                rows.push({ label: rowNames.q1, value: q1 });
                rows.push({ label: rowNames.min, value: min });
            } else if (Array.isArray(y) && y.length === 4) {
                const [o, h, l, c] = y;
                rows.push({ label: rowNames.open, value: o });
                rows.push({ label: rowNames.high, value: h });
                rows.push({ label: rowNames.low, value: l });
                rows.push({ label: rowNames.close, value: c });
            } else if (Array.isArray(y) && y.length === 2) {
                rows.push({ label: sName, value: writeRange(sIdx, y), named: true });
            } else if (y !== undefined) {
                rows.push({ label: sName, value: y, named: true });
            }
            if ('z' in rawPoint) {
                rows.push({ label: rowNames.size, value: rawPoint.z, size: true });
            }
        } else if (Array.isArray(rawPoint) && rawPoint.length === 2 && (apexType === 'rangeBar' || apexType === 'rangeArea')) {
            rows.push({ label: sName, value: writeRange(sIdx, Array.isArray(rawPoint[1]) ? rawPoint[1] : rawPoint), named: true });
        } else if (Array.isArray(series[sIdx])) {
            // Cartesian (bar / line / area / radar) — series[i] is number[]
            rows.push({ label: sName, value: series[sIdx][dataPointIndex], named: true });
        } else if (typeof series[sIdx] === 'number') {
            // Pie / donut / radialBar / polarArea — series itself is number[]
            rows.push({ label: '', value: series[sIdx] });
        } else if (rawPoint !== undefined) {
            rows.push({ label: sName, value: String(rawPoint), named: true });
        }
        return rows;
    };

    // SHARED-MODE detection — mixed charts and any other chart configured
    // with `tooltip.shared: true` should show every series' value at the
    // hovered x in a single tooltip panel, not just the series whose data
    // shape was directly under the cursor. Without this branch the user
    // sees only one of (Revenue / Growth) on
    // /components/charts-apex/mixed even though both have values at that
    // x. ApexCharts calls the custom callback once per render (not once
    // per series) with `seriesIndex` set to the closest series — so the
    // shared-mode rendering is our responsibility inside the custom
    // callback.
    const sharedMode = cfg.tooltip && cfg.tooltip.shared === true;
    // The index is shared, the x need not be: two series with dates of their own have different
    // points at the same index, and the values of one do not belong under the date of the other.
    // So a shared tooltip leaves out a series whose x at the index is another one than the hovered.
    // Where ApexCharts keeps no x for a series, on an axis of categories, the index is the category.
    const xAt = (sIdx) => (g.seriesX && g.seriesX[sIdx] ? g.seriesX[sIdx][dataPointIndex] : undefined);
    const hoveredX = xAt(seriesIndex);
    // `tooltip.enabledOnSeries` lists the series a tooltip shows at all, and `tooltip.inverseOrder`
    // lists them from the last, as in ApexCharts' own tooltip.
    const enabledOn = Array.isArray(tcfg.enabledOnSeries) ? tcfg.enabledOnSeries : null;
    const seriesIndices = ((sharedMode && Array.isArray(cfg.series) && cfg.series.length > 1)
        ? cfg.series.map((_, i) => i).filter((i) => hoveredX === undefined || xAt(i) === undefined || xAt(i) === hoveredX)
        : [seriesIndex]).filter((i) => ! enabledOn || enabledOn.includes(i));
    if (tcfg.inverseOrder === true) {
        seriesIndices.reverse();
    }

    // Accumulate rows from every contributing series. Each row carries its
    // own series color so multi-series tooltips render the correct marker
    // color per row. A series without a value at the index, a shorter one or one the reader
    // switched off in the legend, has no row, as in ApexCharts' own tooltip, and with
    // `tooltip.hideEmptySeries` neither has a value of zero.
    const bodyRows = [];
    seriesIndices.forEach((sIdx) => {
        const color = (g.colors && g.colors[sIdx]) || '#888';
        rowsForSeries(sIdx).forEach((r) => {
            if (r.value !== undefined && r.value !== null && ! (tcfg.hideEmptySeries === true && r.value === 0)) {
                bodyRows.push({ ...r, color, sIdx });
            }
        });
    });

    const headerHtml = (xLabel !== '' && xLabel !== undefined && xLabel !== null)
        ? `<div class="apexcharts-tooltip-title" style="font-family: inherit; font-size: 12px;">${esc(xLabel)}</div>`
        : '';

    // The name in front of a series' value goes through a `tooltip.y.title.formatter` of the page
    // (the series' entry where `tooltip.y` is a list), as in ApexCharts' own tooltip, which writes
    // what it returns in place of the name and the colon.
    const pageTitleFormatter = (sIdx) => {
        const y = tcfg.y;
        const forSeries = Array.isArray(y) ? y[sIdx] : y;
        const formatter = forSeries && forSeries.title && forSeries.title.formatter;

        return (typeof formatter === 'function' && ! kitTitleFormatters.has(formatter)) ? formatter : null;
    };

    const bodyHtml = bodyRows.map(({ label, value, color, sIdx, size, named }) => {
        const titled = named ? pageTitleFormatter(sIdx) : null;
        const name = titled ? (titled(label, { series, seriesIndex: sIdx, dataPointIndex, w }) ?? '') : (label ? `${label}: ` : '');
        const labelHtml = name ? `<span class="apexcharts-tooltip-text-y-label">${esc(name)}</span>` : '';
        return `<div class="apexcharts-tooltip-series-group apexcharts-active" style="order: 1; display: flex;">
            <span class="apexcharts-tooltip-marker" style="background: ${esc(color)};"></span>
            <div class="apexcharts-tooltip-text" style="font-family: inherit; font-size: 12px;">
                <div class="apexcharts-tooltip-y-group">
                    ${labelHtml}<span class="apexcharts-tooltip-text-y-value">${esc(size ? fmtValue(value) : writeValue(value, sIdx))}</span>
                </div>
            </div>
        </div>`;
    }).join('');

    // The point's further values, under the series' values. They belong to no series, so their
    // marker keeps its place without a color, and the text lines up with the rows above. A pie's
    // slices are its series, so the slice the tooltip shows is the point.
    const extraIndex = typeof series[seriesIndex] === 'number' ? seriesIndex : dataPointIndex;
    const extraHtml = tooltipExtraRows(extras, extraIndex).map(({ label, value }) => `<div class="apexcharts-tooltip-series-group apexcharts-active" style="order: 1; display: flex;">
            <span class="apexcharts-tooltip-marker" style="visibility: hidden;"></span>
            <div class="apexcharts-tooltip-text" style="font-family: inherit; font-size: 12px;">
                <div class="apexcharts-tooltip-y-group">
                    <span class="apexcharts-tooltip-text-y-label">${esc(`${label}: `)}</span><span class="apexcharts-tooltip-text-y-value">${esc(value)}</span>
                </div>
            </div>
        </div>`).join('');

    return `${headerHtml}${bodyHtml}${extraHtml}`;
}

// Named export of the otherwise-internal tooltip renderer, so its escaping
// contract — every dataset- and palette-derived value is HTML-escaped before it
// reaches innerHTML — can be asserted in isolation. The Alpine factory below is
// the public default export; esbuild tree-shakes this unused named export out of
// the browser bundles, so it adds no shipped weight.
export { renderUnifiedTooltip };

/**
 * A date written in an ApexCharts date format such as `MMM dd, yyyy HH:mm`, with the tokens
 * ApexCharts' own tooltip reads, and the month and weekday names in `locale`.
 *
 * The format is read in one pass, longest token first, so a name that holds a token letter is
 * never read again; a backslash keeps the character after it as written, as in ApexCharts.
 *
 * @param {Date} date
 * @param {string} format
 * @param {boolean} utc - Write the date in UTC rather than the reader's zone.
 * @param {string|undefined} locale - A BCP-47 tag; the runtime's own when it rejects the tag.
 * @returns {string}
 */
export function formatApexDate(date, format, utc, locale) {
    if (Number.isNaN(date.getTime())) {
        return String(date);
    }

    const timeZone = utc ? 'UTC' : undefined;
    // The names come from the Gregorian calendar the numbers are read in, also for a locale whose
    // own calendar is another one, as ApexCharts writes them.
    const name = (options) => {
        try {
            return new Intl.DateTimeFormat(locale, { ...options, timeZone, calendar: 'gregory' }).format(date);
        } catch {
            return new Intl.DateTimeFormat(undefined, { ...options, timeZone, calendar: 'gregory' }).format(date);
        }
    };
    const pad = (n) => String(n).padStart(2, '0');
    const year = String(utc ? date.getUTCFullYear() : date.getFullYear());
    const month = (utc ? date.getUTCMonth() : date.getMonth()) + 1;
    const day = utc ? date.getUTCDate() : date.getDate();
    const hours = utc ? date.getUTCHours() : date.getHours();
    const minutes = utc ? date.getUTCMinutes() : date.getMinutes();
    const seconds = utc ? date.getUTCSeconds() : date.getSeconds();
    const milliseconds = utc ? date.getUTCMilliseconds() : date.getMilliseconds();
    // The shorter fractions are rounded from the longer one, as ApexCharts does: `ff` is hundredths,
    // `f` tenths.
    const hundredths = Math.round(milliseconds / 10);
    const twelve = hours > 12 ? hours - 12 : (hours === 0 ? 12 : hours);
    const meridiem = hours < 12 ? 'AM' : 'PM';
    // `K` is the zone as an offset, `Z` in UTC and for a reader whose zone has none.
    const offset = -date.getTimezoneOffset();
    const zone = (utc || offset === 0)
        ? 'Z'
        : `${offset > 0 ? '+' : '-'}${pad(Math.floor(Math.abs(offset) / 60))}:${pad(Math.abs(offset) % 60)}`;
    const values = {
        yyyy: year, yy: year.slice(2, 4), y: year,
        MMMM: () => name({ month: 'long' }), MMM: () => name({ month: 'short' }), MM: pad(month), M: String(month),
        dddd: () => name({ weekday: 'long' }), ddd: () => name({ weekday: 'short' }), dd: pad(day), d: String(day),
        HH: pad(hours), H: String(hours), hh: pad(twelve), h: String(twelve),
        mm: pad(minutes), m: String(minutes), ss: pad(seconds), s: String(seconds),
        fff: String(milliseconds).padStart(3, '0'), ff: pad(hundredths), f: String(Math.round(hundredths / 10)),
        TT: meridiem, T: meridiem.charAt(0), tt: meridiem.toLowerCase(), t: meridiem.charAt(0).toLowerCase(),
        K: zone,
    };

    return format.replace(/\\(.)|y{4,}|yy|y|M{4,}|MMM|MM|M|d{4,}|ddd|dd|d|H{2,}|H|h{2,}|h|m{2,}|m|s{2,}|s|f{3,}|ff|f|T{2,}|T|t{2,}|t|K/g, (token, escaped) => {
        if (escaped !== undefined) {
            return escaped;
        }

        // A run longer than a token reads as the longest token it starts with: `yyyyy` as `yyyy`.
        const value = values[token] ?? values[token.slice(0, 4)] ?? values[token.slice(0, 3)] ?? values[token.slice(0, 2)];

        return typeof value === 'function' ? value() : value;
    });
}

/**
 * A value from the chart's data, as text inside markup.
 *
 * @param {*} value
 * @returns {string}
 */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

/**
 * A legend name as the markup the legend entry is written with.
 *
 * A name that markup shows as it is, with no `<` and no `&` in front of a letter, a digit or `#`, is
 * returned as it is: written with `innerHTML` it shows unchanged, and written as text as well. Any
 * other name is escaped. From 8.10.1 on, ApexCharts takes every occurrence of the name out of a
 * formatter's result and writes the result as text when no `<` and no `&` is left, so the escaped
 * form must not hold the name itself: escaped as `&amp;`, the name `Q&a` would sit inside `Q&amp;a`
 * and be shown as `Q&amp;a`. A name with an `&` in front of an `a` has its ampersands written as
 * `&#38;` instead, which no such name sits inside.
 *
 * A label of several lines is a list, and each line is written the same way.
 *
 * @param {*} name - A series name or a label, or the lines of a label of several lines.
 * @returns {string|string[]}
 */
export function legendNameAsHtml(name) {
    const lines = (Array.isArray(name) ? name : [name]).map((line) => String(line ?? ''));
    let written = lines;
    if (lines.some((line) => /<|&[#a-zA-Z0-9]/.test(line))) {
        const ampersand = lines.some((line) => line.includes('&a')) ? '&#38;' : '&amp;';
        written = lines.map((line) => line.replace(/[&<>"']/g, (c) => (c === '&' ? ampersand : escapeHtml(c))));
    }

    return Array.isArray(name) ? written : written[0];
}

/**
 * A data point whose goals carry their name, value and color as text, and any other point as it is.
 *
 * ApexCharts writes the goals of a bar into its tooltip as markup, the color inside a `style`
 * attribute, and it does so behind `tooltip.custom` as well. A valid color holds none of the
 * characters escaping changes, and neither does a number, so escaping leaves the drawing of a goal
 * as it is.
 *
 * @param {*} point
 * @returns {*}
 */
export function goalsAsText(point) {
    if (! point || typeof point !== 'object' || ! Array.isArray(point.goals)) {
        return point;
    }

    return Object.assign({}, point, {
        goals: point.goals.map((goal) => {
            if (! goal || typeof goal !== 'object') {
                return goal;
            }

            const own = Object.assign({}, goal);
            for (const key of ['name', 'value', 'strokeColor']) {
                if (typeof own[key] === 'string') {
                    own[key] = escapeHtml(own[key]);
                }
            }

            return own;
        }),
    });
}

/**
 * The series of a chart with the goals of every point as text (`goalsAsText()`).
 *
 * @param {*} series
 * @returns {*}
 */
export function seriesAsText(series) {
    if (! Array.isArray(series)) {
        return series;
    }

    return series.map((one) => (one && typeof one === 'object' && Array.isArray(one.data)
        ? Object.assign({}, one, { data: one.data.map(goalsAsText) })
        : one));
}

/**
 * A function the page set for every chart through ApexCharts' global options, `window.Apex`.
 *
 * ApexCharts lays a chart's own options over those globals, so a formatter or a handler set on the
 * chart here would hide one the page set there. Where the page set one, it stays in charge.
 *
 * @param {string[]} path - The keys down to the option, as in `['legend', 'formatter']`.
 * @returns {Function|undefined}
 */
function pageWideApexOption(path) {
    let node = typeof window === 'undefined' ? undefined : window.Apex;
    for (const key of path) {
        if (node === null || typeof node !== 'object') {
            return undefined;
        }
        node = node[key];
    }

    return typeof node === 'function' ? node : undefined;
}

/**
 * The title ApexCharts writes over a tooltip when no formatter is set, on an axis that holds no dates:
 * the label through the value axis of a horizontal bar chart, through the category axis otherwise.
 *
 * @param {*} value - The label of the hovered point.
 * @param {Object} [opts] - What ApexCharts hands a formatter, `w` among it.
 * @returns {*}
 */
function defaultApexTitle(value, opts) {
    const w = opts && opts.w;
    const formatters = w && w.formatters;
    if (!formatters) {
        return value;
    }

    const formatter = w.globals && w.globals.isBarHorizontal
        ? (Array.isArray(formatters.yLabelFormatters) ? formatters.yLabelFormatters[0] : undefined)
        : formatters.xLabelFormatter;
    if (typeof formatter !== 'function') {
        return value;
    }

    const shown = formatter(value, opts);

    return shown === undefined || shown === null ? value : shown;
}

/**
 * Give every legend entry under `root` the name it shows as its accessible name.
 *
 * ApexCharts builds the accessible name of a legend entry from the same string it writes into the
 * entry as markup, so with the name escaped for that markup the entry would be named `R&amp;D` where
 * it shows `R&D`. The chart component hides its mount from assistive technology, but the factory can be
 * mounted without that, and then the legend is what a screen reader reads. Once an entry is toggled,
 * ApexCharts builds the name from the text the entry shows; this does the same after every draw. Every
 * template ApexCharts has for the name begins with the name, followed by a comma in most languages and
 * by the comma of its script in Arabic, Persian, Chinese and Japanese, so the escaped text is looked
 * for at the start. An accessible name that does not begin with it came from a formatter of the
 * developer, or from a template that puts the name elsewhere, and is left as it is.
 *
 * @param {Element} [root] - The element the chart was drawn into.
 */
export function legendNamesAsText(root) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return;
    }

    for (const entry of root.querySelectorAll('.apexcharts-legend-series[aria-label]')) {
        const text = entry.querySelector('.apexcharts-legend-text');
        const label = entry.getAttribute('aria-label');
        if (!text || label === null) {
            continue;
        }

        const name = text.textContent;
        const written = legendNameAsHtml(name);
        if (written !== name && label.startsWith(written)) {
            entry.setAttribute('aria-label', name + label.slice(written.length));
        }
    }
}

/**
 * Switch off ApexCharts' keyboard navigation where the chart's SVG is hidden from assistive
 * technology.
 *
 * ApexCharts 7 navigates a chart's data points with the keyboard: it gives its SVG `tabindex="0"`
 * and a `focus` listener. The kit mounts the SVG inside `aria-hidden`, because the chart's meaning
 * is its parent's `role="img"` and name, and a tab stop in there takes the keyboard to something a
 * screen reader is told to skip. `_removeHiddenTabStop()` takes the `tabindex` away, which Chromium
 * does not count as enough: an SVG with a focus listener stays in its tab order. So the navigation
 * is not started at all, which also leaves its legend entries plain. A version without the option
 * ignores the key.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 * @param {boolean} hidden - Whether the chart's mount sits inside `aria-hidden`.
 * @returns {Object} The same options.
 */
export function withoutHiddenKeyboardNavigation(config, hidden) {
    if (!hidden) {
        return config;
    }

    config.chart = Object.assign({}, config.chart);
    config.chart.accessibility = Object.assign({}, config.chart.accessibility);
    config.chart.accessibility.keyboard = Object.assign({}, config.chart.accessibility.keyboard, { enabled: false });

    return config;
}

/**
 * Hand ApexCharts the labels and series names of the chart as text wherever it writes them as markup.
 *
 * ApexCharts draws its axes and data labels as SVG text, but it writes a series name or a label into
 * its legend and into its own tooltip with `innerHTML`: the legend entry, the tooltip's title and the
 * name in front of each value. It writes the tooltip's parts even while `tooltip.custom` draws the
 * tooltip the reader sees, into elements the custom markup has replaced, and an image in such a string
 * still loads. Unescaped, a label from the application's data — a product a user named
 * `<img src=x onerror=…>` — would run in the page when the chart is drawn or hovered.
 *
 * A formatter on each of the three places returns the text escaped, the legend's only where markup
 * would change it (`legendNameAsHtml()`), and otherwise the text ApexCharts' own default gives: a label
 * of several lines stays a list of lines, and the title of a horizontal bar goes through the value
 * axis as ApexCharts' own title does. On a date axis the title is left to
 * ApexCharts, which writes a date formatted with `tooltip.x.format` there rather than the label itself;
 * a formatter of ours would replace that date with the raw value. A timeline, a horizontal chart on a
 * date axis, titles its tooltip with the category instead and so keeps the formatter. A formatter
 * that the options or the page's global options already carry is left alone: it is the developer's,
 * and it owns what it returns.
 *
 * ApexCharts also gives a legend entry the escaped string as its accessible name, so after every draw
 * the name is taken from the text the entry shows (`legendNamesAsText()`), and a `mounted` or `updated`
 * handler the options or the page already carry still runs after it.
 *
 * The goals of a bar have no formatter to go through, so their name, value and color are handed
 * over as text in the series itself (`seriesAsText()`), here and wherever new data reaches the chart.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 */
export function textOnlyInApexMarkup(config) {
    config.series = seriesAsText(config.series);

    config.legend = Object.assign({}, config.legend);
    if (typeof config.legend.formatter !== 'function' && !pageWideApexOption(['legend', 'formatter'])) {
        // ApexCharts joins the lines of a list with a space, in the entry and in its name.
        config.legend.formatter = (name) => legendNameAsHtml(name);
    }

    config.tooltip = Object.assign({}, config.tooltip);
    config.tooltip.x = Object.assign({}, config.tooltip.x);
    // A horizontal chart on a date axis, a timeline, titles its tooltip with the category from the
    // data rather than with a date, so it needs the escaping formatter like any other category.
    const horizontal = Boolean(config.plotOptions && config.plotOptions.bar && config.plotOptions.bar.horizontal);
    const datesInTitle = Boolean(config.xaxis && config.xaxis.type === 'datetime') && !horizontal;
    if (!datesInTitle && typeof config.tooltip.x.formatter !== 'function' && !pageWideApexOption(['tooltip', 'x', 'formatter'])) {
        config.tooltip.x.formatter = (value, opts) => escapeHtml(defaultApexTitle(value, opts));
    }

    // `tooltip.y` may be one object for every series or one per series.
    const pageWideTitle = pageWideApexOption(['tooltip', 'y', 'title', 'formatter']);
    const titled = (y) => {
        const own = Object.assign({}, y);
        own.title = Object.assign({}, own.title);
        if (typeof own.title.formatter !== 'function' && !pageWideTitle) {
            // ApexCharts' own default, with the name escaped.
            own.title.formatter = (name) => (name ? `${escapeHtml(name)}: ` : '');
            kitTitleFormatters.add(own.title.formatter);
        }

        return own;
    };
    config.tooltip.y = Array.isArray(config.tooltip.y) ? config.tooltip.y.map(titled) : titled(config.tooltip.y);

    config.chart = Object.assign({}, config.chart);
    config.chart.events = Object.assign({}, config.chart.events);
    for (const name of ['mounted', 'updated']) {
        const given = typeof config.chart.events[name] === 'function'
            ? config.chart.events[name]
            : pageWideApexOption(['chart', 'events', name]);
        config.chart.events[name] = (chart, options) => {
            legendNamesAsText(chart && chart.el);
            if (given) {
                given(chart, options);
            }
        };
    }
}

/**
 * The box of an axis label as the chart draws it, or null for a label that draws nothing: a name
 * left out stands empty and takes no room, whatever box the engine reports for its element.
 *
 * @param {Element} label - an `.apexcharts-xaxis-label`
 * @returns {DOMRect|null}
 */
function drawnLabelBox(label) {
    if (drawnText(label) === '') {
        return null;
    }

    const box = label.getBoundingClientRect();

    return box.width > 0 ? box : null;
}

/**
 * Keeps a radar's category labels inside its drawing.
 *
 * ApexCharts sizes a radar from its box and takes only part of the widest category label off the
 * radius, while the label at a side corner is written outward from that corner. In a narrow box,
 * the column of a phone, that label runs past the drawing and the drawing cuts it. After each draw
 * the labels are measured against the drawing, and where one runs past it the radius shrinks by
 * what is missing, through the radius ApexCharts takes as an option (`plotOptions.radar.size`). The
 * radius is read off the outermost ring of the grid, which every version this adapter supports
 * draws the same way. A radius the options or the page's global options already set is the
 * developer's, and the chart keeps it.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 */
export function radarLabelsInside(config) {
    if (!config.chart || config.chart.type !== 'radar') {
        return;
    }
    const own = config.plotOptions && config.plotOptions.radar ? config.plotOptions.radar.size : undefined;
    const pageWide = typeof window !== 'undefined' && window.Apex && window.Apex.plotOptions && window.Apex.plotOptions.radar
        ? window.Apex.plotOptions.radar.size
        : undefined;
    if (own !== undefined || pageWide !== undefined) {
        return;
    }

    const fit = (chart) => {
        const svg = chart && chart.el ? chart.el.querySelector('svg.apexcharts-svg') : null;
        if (!svg || typeof chart.updateOptions !== 'function') {
            return;
        }
        const box = svg.getBoundingClientRect();
        if (box.width === 0) {
            return;
        }
        let past = 0;
        for (const label of svg.querySelectorAll('.apexcharts-xaxis-label')) {
            const r = drawnLabelBox(label);
            if (r) {
                past = Math.max(past, box.left - r.left, r.right - box.right);
            }
        }
        if (past <= 1) {
            return;
        }
        let radius = 0;
        for (const ring of svg.querySelectorAll('.apexcharts-radar-series polygon')) {
            for (const point of (ring.getAttribute('points') || '').trim().split(/\s+/)) {
                const [x, y] = point.split(',').map(Number);
                if (Number.isFinite(x) && Number.isFinite(y)) {
                    radius = Math.max(radius, Math.hypot(x, y));
                }
            }
        }
        // A corner label moves by the change of radius times the cosine of its angle, and the side
        // corners of the common shapes stand within 32 degrees of the horizontal.
        const size = Math.floor(radius - past / 0.85 - 2);
        if (radius === 0 || size < 16) {
            return;
        }
        chart.updateOptions({ plotOptions: { radar: { size } } }, false, false);
    };

    config.chart = Object.assign({}, config.chart);
    config.chart.events = Object.assign({}, config.chart.events);
    for (const name of ['mounted', 'updated']) {
        const given = config.chart.events[name];
        config.chart.events[name] = (chart, options) => {
            if (typeof given === 'function') {
                given(chart, options);
            }
            fit(chart);
        };
    }
}

/**
 * Keeps the first and the last name of an x-axis inside its drawing.
 *
 * On a line or an area the last category stands under the last point, at the right edge of the
 * plot, with its label centered there. ApexCharts makes room for half of that label on the right,
 * but not on an axis with `labels.trim`, which `_keepCategoryNames()` sets so that a short axis
 * drops no name: there the drawing cut the label's right half off. The last value of a bar that
 * lies stands under the right edge the same way, so on a chart that lies that edge makes room for
 * its last value as well. On the left ApexCharts makes no
 * room for the first label at all. It stands under the first point, and a label turned on a narrow
 * drawing ends there and runs down to the left, past the y-axis where its ticks are short, so the
 * drawing cut off its first characters. After each draw the labels are measured against the
 * drawing, and where one runs past an edge the grid's padding on that side grows by what is
 * missing, which moves the plot's edge and the label in by as much. A padding the options or the
 * page's global options already set on a side is the developer's, and the chart keeps it. A date
 * axis leaves out a first or last name it has no room for, and a radar's corner names are kept in
 * by `radarLabelsInside()`, so neither is measured here.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 */
export function xaxisLabelsInside(config) {
    const axis = config.xaxis || {};
    if ((config.chart && config.chart.type === 'radar') || axis.type === 'datetime') {
        return;
    }
    const developerSet = (side) => {
        const own = config.grid && config.grid.padding ? config.grid.padding[side] : undefined;
        const pageWide = typeof window !== 'undefined' && window.Apex && window.Apex.grid && window.Apex.grid.padding
            ? window.Apex.grid.padding[side]
            : undefined;

        return own !== undefined || pageWide !== undefined;
    };
    // The right edge where `trim` took ApexCharts' own room away from the last label, and on a
    // chart that lies, whose last value stands centered under the right edge of the drawing.
    const lying = Boolean(config.plotOptions && config.plotOptions.bar && config.plotOptions.bar.horizontal);
    const sides = ['left', 'right'].filter((side) => !developerSet(side)
        && (side === 'left' || lying || (axis.labels && axis.labels.trim === true)));
    if (sides.length === 0) {
        return;
    }

    // Each widening moves the label in by as much as it was out, so one pass settles it. The count
    // stops a drawing that answers each wider padding with a label still past the edge, and it
    // starts again at the first drawing that fits, so a later, longer name still gets room.
    let passes = 0;
    const fit = (chart) => {
        const svg = chart && chart.el ? chart.el.querySelector('svg.apexcharts-svg') : null;
        if (!svg || typeof chart.updateOptions !== 'function') {
            return;
        }
        const box = svg.getBoundingClientRect();
        if (box.width === 0) {
            return;
        }
        const past = { left: 0, right: 0 };
        for (const label of svg.querySelectorAll('.apexcharts-xaxis-label')) {
            const r = drawnLabelBox(label);
            if (r) {
                past.left = Math.max(past.left, box.left - r.left);
                past.right = Math.max(past.right, r.right - box.right);
            }
        }
        const padding = chart.w && chart.w.config && chart.w.config.grid && chart.w.config.grid.padding
            ? chart.w.config.grid.padding
            : {};
        const wider = {};
        for (const side of sides) {
            if (past[side] > 1) {
                wider[side] = (Number(padding[side]) || 0) + Math.ceil(past[side]) + 2;
            }
        }
        // Every drawing is read before the count stops one, so a drawing that fits starts it again.
        if (Object.keys(wider).length === 0) {
            passes = 0;
            return;
        }
        if (passes >= 3) {
            return;
        }
        passes += 1;
        // ApexCharts 5 keeps its layout module across updates, and the module lays the chart out
        // from the padding object it read when the chart was created, while `updateOptions()`
        // merges the options into a new one: the wider padding never reached the layout there, and
        // the label stayed past the edge. Written into the module's own object as well, it does.
        // Where the module reads the padding from the options on every draw, as in ApexCharts 8,
        // the same value replaces it.
        const layout = chart.dimensions && chart.dimensions.gridPad;
        if (layout && typeof layout === 'object') {
            Object.assign(layout, wider);
        }
        chart.updateOptions({ grid: { padding: wider } }, false, false);
    };

    config.chart = Object.assign({}, config.chart);
    config.chart.events = Object.assign({}, config.chart.events);
    for (const name of ['mounted', 'updated']) {
        const given = config.chart.events[name];
        config.chart.events[name] = (chart, options) => {
            if (typeof given === 'function') {
                given(chart, options);
            }
            fit(chart);
        };
    }
}

/**
 * The kit's formatter for the ticks of a value axis, in the application's locale and grouped as the
 * chart's values are, so an axis reads `10.514` beside a tooltip that does.
 *
 * A tick the decimals of its series write without rounding takes them, so a rate reads `4,50` on its
 * axis as in its tooltip. One they would round, a half step on a scale of counts, is written as a
 * whole number where it is one and with up to two decimals otherwise, so no two ticks read alike. A
 * blank tick stays blank: a heatmap's rows sit on a scale of the series names with one blank entry
 * above the top row, and `Number()` reads a blank string as 0. The formatter is the axis' default,
 * so the tooltip writes its values with its own formatting rather than with it.
 *
 * @param {string|undefined} locale - the application's locale
 * @param {boolean} grouping - whether the chart groups its values
 * @param {number|null} places - the decimals every series of the axis names, or null
 * @returns {(value: *) => string}
 */
function valueTickFormatter(locale, grouping, places) {
    const format = (value) => {
        if (value === null || value === undefined) return '';
        if (typeof value === 'string' && value.trim() === '') return '';
        const n = Number(value);
        if (! Number.isFinite(n)) return String(value);
        if (places !== null && Math.abs(Number(n.toFixed(places)) - n) < 1e-9) {
            return formatDecimal(n, locale, places, places, grouping);
        }
        if (Number.isInteger(n)) return formatDecimal(n, locale, 0, 0, grouping);
        const rounded = Math.round(n * 100) / 100;
        return formatDecimal(rounded, locale, 2, 0, grouping);
    };
    kitAxisFormatters.add(format);

    return format;
}

/**
 * Writes the values on the x-axis of a chart that lies as a value axis writes them.
 *
 * A bar or a range bar with `plotOptions.bar.horizontal` names its bars on the y-axis and writes its
 * values on the x-axis, and ApexCharts writes that axis with `xaxis.labels.formatter`, which the kit
 * left unset: the values read `10000` beside an upright column whose axis reads `10.000`. Here that
 * axis takes the formatter of a value axis (`valueTickFormatter()`), with the decimals its series
 * name. ApexCharts' own tooltip titles a bar with the same formatter, and the title is the bar's
 * name, so a name, which ApexCharts hands over as text, stays as it is. A formatter the options or
 * the page's global options set is the developer's and stays. An axis of dates, a timeline's, keeps
 * no formatter: it carries a date at every tick, which ApexCharts writes in the axis' format, and a
 * formatter of values would write the timestamp it hands over as a number.
 *
 * @param {Object} axis - the themed `xaxis`
 * @param {Object} rawConfig - the options as the chart received them
 * @returns {Object}
 */
export function valuesOfALyingChart(axis, rawConfig) {
    const lying = Boolean(rawConfig.plotOptions && rawConfig.plotOptions.bar && rawConfig.plotOptions.bar.horizontal);
    const labels = (axis && axis.labels) || {};
    const dates = (axis && axis.type === 'datetime') || Boolean(rawConfig.xaxis && rawConfig.xaxis.type === 'datetime');
    if (!lying || dates || typeof labels.formatter === 'function' || pageWideApexOption(['xaxis', 'labels', 'formatter'])) {
        return axis;
    }
    const series = Array.isArray(rawConfig.series) ? rawConfig.series : [];
    const places = series.map(seriesDecimals);
    const shared = places.length > 0 && places.every((p) => p !== null && p === places[0]) ? places[0] : null;
    const ticks = valueTickFormatter(rawConfig?.tooltip?.wkLocale, chartValueGrouping(rawConfig?.tooltip), shared);
    const formatter = (value) => (typeof value === 'string' ? value : ticks(value));
    kitAxisFormatters.add(formatter);

    return Object.assign({}, axis, { labels: Object.assign({}, labels, { formatter }) });
}

/**
 * Whether the developer's options set `xaxis.labels.trim`, which then decides the names alone.
 *
 * @param {Object} rawConfig - The ApexCharts options as the chart received them.
 * @returns {boolean}
 */
function ownAxisTrim(rawConfig) {
    const labels = rawConfig && rawConfig.xaxis && rawConfig.xaxis.labels;

    return Boolean(labels && labels.trim !== undefined);
}

/**
 * Whether the developer's options set `xaxis.tickAmount` or `xaxis.labels.hideOverlappingLabels`,
 * which then decide which names of the axis stand.
 *
 * @param {Object} rawConfig - The ApexCharts options as the chart received them.
 * @returns {boolean}
 */
function ownAxisThinning(rawConfig) {
    const axis = (rawConfig && rawConfig.xaxis) || {};

    return axis.tickAmount !== undefined || Boolean(axis.labels && axis.labels.hideOverlappingLabels !== undefined);
}

/** The end of a name with no room for all of it, the character the label tips read as a cut. */
const NAME_CUT = '…';

/** The least space between two upright names, and between a turned name and the end of its area. */
const NAME_GAP = 4;

/** The thickness of a line of an axis name, in its font size. */
const NAME_LINE = 1.2;

/**
 * The text each name of an axis shows in the room it has, where two different names never show
 * the same text.
 *
 * A name that fits shows whole. One that does not keeps its start and ends in an ellipsis. Where
 * two such names would read alike, each shows the part where it parts from the other instead,
 * after as much of its start as still fits and an ellipsis.
 *
 * A name is cut and compared in graphemes, what a reader sees as one character, so a cut never
 * parts an emoji, a flag or a letter from its accent.
 *
 * The names are measured together. Each call of `measure` asks for at most one text per name, and
 * the search for every name advances in the same rounds, so a drawing that measures each text where
 * it stands writes all the texts of a round before it reads a width, and lays the page out once a
 * round rather than once a text. A name whose room has no limit is not measured.
 *
 * @param {string[]} names - the full names, in the order of the axis
 * @param {(texts: Array<string|null>) => Array<number|null>} measure - the width each text takes in
 *     the place of the name at its index, where a null asks for no width
 * @param {number[]} rooms - the width each name has, in the same order
 * @returns {string[]}
 */
export function namesInTheirRoom(names, measure, rooms) {
    // Whether each text fits the room of its name. A null is not measured and does not fit.
    const fit = (texts) => {
        const widths = texts.some((text) => text !== null) ? measure(texts) : [];

        return texts.map((text, i) => text !== null && widths[i] <= rooms[i]);
    };
    // The longest start of each search's `text` that fits with the ellipsis and its `after` behind
    // it, or null where nothing is searched. A longer start is never narrower, so halving finds it,
    // and every search halves in the same rounds.
    const starts = (searches) => {
        const pieces = searches.map((search) => (search === null ? null : graphemesOf(search.text)));
        const cut = (i, length) => pieces[i].slice(0, length).join('').trimEnd() + NAME_CUT + searches[i].after;
        const bounds = pieces.map((piece) => (piece === null ? null : { fit: 0, over: piece.length + 1 }));
        for (;;) {
            const middles = bounds.map((bound) => (bound !== null && bound.over - bound.fit > 1
                ? Math.floor((bound.fit + bound.over) / 2)
                : null));
            if (middles.every((middle) => middle === null)) {
                break;
            }
            const fits = fit(middles.map((middle, i) => (middle === null ? null : cut(i, middle))));
            middles.forEach((middle, i) => {
                if (middle === null) {
                    return;
                }
                if (fits[i]) {
                    bounds[i].fit = middle;
                } else {
                    bounds[i].over = middle;
                }
            });
        }

        return searches.map((search, i) => (search === null ? null : cut(i, bounds[i].fit)));
    };

    const whole = fit(names.map((name, i) => (rooms[i] === Infinity ? null : name)))
        .map((fits, i) => fits || rooms[i] === Infinity);
    const cuts = starts(names.map((name, i) => (whole[i] ? null : { text: name, after: '' })));
    const shown = names.map((name, i) => (whole[i] ? name : cuts[i]));
    const alike = new Map();
    shown.forEach((text, i) => alike.set(text, (alike.get(text) || []).concat(i)));
    // For each name that would read alike with another: its start up to where it parts from the
    // last of the others, and the rest from there.
    const kept = names.map(() => null);
    const rests = names.map(() => null);
    for (const group of alike.values()) {
        if (new Set(group.map((i) => names[i])).size < 2) {
            continue;
        }
        for (const i of group) {
            const name = graphemesOf(names[i]);
            let parts = 0;
            for (const j of group) {
                if (names[j] !== names[i]) {
                    const other = graphemesOf(names[j]);
                    let same = 0;
                    while (same < name.length && name[same] === other[same]) {
                        same += 1;
                    }
                    parts = Math.max(parts, same);
                }
            }
            kept[i] = name.slice(0, parts).join('');
            rests[i] = name.slice(parts).join('');
        }
    }
    const restFits = fit(rests.map((rest) => (rest === null ? null : NAME_CUT + rest)));
    const parted = starts(rests.map((rest, i) => {
        if (rest === null) {
            return null;
        }

        return restFits[i] ? { text: kept[i], after: rest } : { text: NAME_CUT + rest, after: '' };
    }));
    parted.forEach((text, i) => {
        if (text !== null) {
            shown[i] = text;
        }
    });

    return shown;
}

/**
 * Brings the CSS transitions running in a drawing to their end, so that a measurement reads where
 * its parts stand at rest.
 *
 * A page that turns every change into a short transition, as a common reduced-motion reset does
 * with `transition-duration: 0.01ms` on every element, also transitions the `transform` ApexCharts
 * writes on a turned name in Chromium, which maps that attribute to the CSS property. Until the
 * transition ends, the name's box stands where it stood before the turn, and a name measured then
 * looks as if it had room it does not have. Only CSS transitions end here: an animation of the
 * page's own runs on.
 *
 * @param {Element|null} svg - The drawing, the chart's `svg.apexcharts-svg`.
 */
export function drawingAtRest(svg) {
    if (!svg || typeof svg.getAnimations !== 'function' || typeof CSSTransition === 'undefined') {
        return;
    }
    for (const animation of svg.getAnimations({ subtree: true })) {
        if (animation instanceof CSSTransition) {
            animation.finish();
        }
    }
}

/**
 * Gives each name of a category x-axis the room it has, after each draw.
 *
 * ApexCharts cuts the names of an axis with `labels.trim` to the width of one column less than
 * there are, so on a phone four short names lost their ends though each had room under its
 * column, and two that start alike read the same. A name it turns runs from its tick down to the
 * left, and a long one runs past the bottom of its area, where its start was cut away: only its
 * end could be read, and `xaxisLabelsInside()` widened the drawing's left edge for a start nobody
 * saw. Here an upright name of a trimmed axis gets the width of its column, a turned name the
 * length that stays above the bottom of its area, and a name with no room for all of it keeps its
 * start and ends in "…", through `namesInTheirRoom()`. The label keeps its full name for the tips
 * of `chart-label-tips.js`. An upright name of an axis without `trim` keeps the length ApexCharts
 * drew, and so do a name of more than one line, a date or number axis, the names of a chart that
 * lies, which stand on the y-axis, and an axis whose `trim` the options or the page's global
 * options set.
 *
 * Turned names stand apart across their direction by the distance of their ticks times the slope,
 * and each is a line of text thick. ApexCharts thins turned names by the width of a name along the
 * axis, which lets short ones through: on a phone 24 hours of two digits stood 8.4px apart across a
 * text of 12px, one on another. So before the names get their room, a turned name closer to the
 * last one kept than a line of its text is hidden, as ApexCharts hides one, which thins the axis to
 * every second or third name from the first. An upright name of an axis without `trim` is hidden
 * the same way where its drawn box reaches into the last one kept, unless `rotate: 0` keeps
 * ApexCharts' own pass: ApexCharts decides by its measure of the text, which a font that arrives
 * later makes too short, so a chart drawn while the page's fonts load is drawn once more when they
 * are in. A `tickAmount` or a
 * `hideOverlappingLabels` the options or the page's global options set leaves the names as
 * ApexCharts thins them.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 * @param {boolean} [ownTrim] - whether the developer's options set `xaxis.labels.trim`
 * @param {boolean} [ownThinning] - whether they set `xaxis.tickAmount` or `labels.hideOverlappingLabels`
 */
export function categoryNamesInTheirRoom(config, ownTrim = false, ownThinning = false) {
    const axis = config.xaxis || {};
    const pageAxis = typeof window !== 'undefined' && window.Apex && window.Apex.xaxis ? window.Apex.xaxis : {};
    const pageLabels = pageAxis.labels || {};
    const lying = Boolean(config.plotOptions && config.plotOptions.bar && config.plotOptions.bar.horizontal);
    if (ownTrim || pageLabels.trim !== undefined || lying || (config.chart && config.chart.type === 'radar')
        || axis.type === 'datetime' || axis.type === 'numeric' || (axis.labels && axis.labels.show === false)) {
        return;
    }
    const trimmed = Boolean(axis.labels && axis.labels.trim === true);
    const thinning = !ownThinning && pageLabels.hideOverlappingLabels === undefined && pageAxis.tickAmount === undefined;
    // Where the adapter thins turned names itself, ApexCharts draws every one of them. Its own pass
    // empties a turned name that stands nearer to the last one drawn than that one's whole width
    // over |rotate| / 12, before any name is cut to its room, which would leave names out at
    // irregular places where each cut name has room. With `rotate: 0` the names stand upright
    // however long they are, and that pass is what keeps them apart.
    const rotate = axis.labels && axis.labels.rotate !== undefined ? axis.labels.rotate : pageLabels.rotate;
    const passOff = thinning && Number(rotate === undefined ? -45 : rotate) !== 0;
    if (passOff) {
        config.xaxis = Object.assign({}, axis, { labels: Object.assign({}, axis.labels, { hideOverlappingLabels: false }) });
    }
    const named = (node, name) => String((node && node.nodeName) || '').toLowerCase() === name;
    const slopeOf = (label) => {
        const turn = /rotate\((-?[\d.]+)/.exec(label.getAttribute('transform') || '');

        return turn ? Math.abs(Math.sin((Number(turn[1]) * Math.PI) / 180)) : 0;
    };
    const lineOf = (label) => [...label.childNodes].find((node) => named(node, 'tspan'));

    const fit = (chart) => {
        const svg = chart && chart.el ? chart.el.querySelector('svg.apexcharts-svg') : null;
        if (!svg) {
            return;
        }
        drawingAtRest(svg);
        const labels = [...svg.querySelectorAll('.apexcharts-xaxis-label')]
            .filter((label) => !(label.classList && label.classList.contains('apexcharts-xaxis-group-label')));
        // The columns of a category axis are as wide as its ticks are apart, hidden names included.
        const ticks = labels.map((label) => Number(label.getAttribute('x')))
            .filter((x) => Number.isFinite(x))
            .sort((a, b) => a - b);
        let column = Infinity;
        for (let i = 1; i < ticks.length; i += 1) {
            if (ticks[i] - ticks[i - 1] > 0.5) {
                column = Math.min(column, ticks[i] - ticks[i - 1]);
            }
        }
        if (column === Infinity) {
            const layout = (chart.w && (chart.w.layout || chart.w.globals)) || {};
            column = Number(layout.gridWidth) || Infinity;
        }
        // A turned name ends above the bottom of the drawing, or above a legend under it.
        const box = svg.getBoundingClientRect();
        let floor = box.bottom;
        const legend = chart.el.querySelector('.apexcharts-legend');
        if (legend) {
            const under = legend.getBoundingClientRect();
            if (under.height > 0 && under.top > box.top + box.height / 2) {
                floor = Math.min(floor, under.top);
            }
        }
        floor -= NAME_GAP;

        if (thinning) {
            const turned = labels
                .filter((label) => slopeOf(label) > 0.1 && lineOf(label) && String(lineOf(label).textContent || '').trim() !== '')
                .sort((a, b) => Number(a.getAttribute('x')) - Number(b.getAttribute('x')));
            if (turned.length > 1) {
                const size = parseFloat(turned[0].getAttribute('font-size')) || 12;
                // The distance between two ticks at which their turned names clear each other by a
                // line of text.
                const apart = (size * NAME_LINE) / slopeOf(turned[0]);
                let kept = Number(turned[0].getAttribute('x'));
                for (const label of turned.slice(1)) {
                    const x = Number(label.getAttribute('x'));
                    if (x - kept < apart) {
                        lineOf(label).textContent = '';
                    } else {
                        kept = x;
                    }
                }
            }

            // ApexCharts leaves names upright where its measure of the widest one fits each
            // column, and with its own pass off nothing keeps them apart by what is drawn: a font
            // that arrives after the measure draws the names wider than it, and they would run into
            // each other. An upright name whose box reaches into the last one kept, less the gap,
            // is hidden, from the first, as a turned one is. The names of a trimmed axis get their
            // column as their room below and stay, and `rotate: 0` keeps ApexCharts' pass.
            if (passOff && !trimmed) {
                const upright = labels
                    .filter((label) => slopeOf(label) <= 0.1 && lineOf(label) && String(lineOf(label).textContent || '').trim() !== '')
                    .sort((a, b) => Number(a.getAttribute('x')) - Number(b.getAttribute('x')));
                // Every box is read before any name is emptied, so the page is laid out once.
                const boxes = upright.map((label) => label.getBoundingClientRect());
                let edge = upright.length > 0 ? boxes[0].right : 0;
                upright.forEach((label, i) => {
                    if (i === 0) {
                        return;
                    }
                    if (boxes[i].left < edge + NAME_GAP) {
                        lineOf(label).textContent = '';
                    } else {
                        edge = boxes[i].right;
                    }
                });
            }
        }

        const items = [];
        for (const label of labels) {
            const lines = [...label.childNodes].filter((node) => named(node, 'tspan'));
            const line = lines[0];
            if (lines.length !== 1 || typeof line.getComputedTextLength !== 'function') {
                continue;
            }
            const title = [...label.childNodes].find((node) => named(node, 'title'));
            const drawn = String(line.textContent || '').trim();
            const full = String((label.dataset && label.dataset.wkFullLabel) || (title && title.textContent) || drawn).trim();
            // A name the overlap pass hid draws nothing and keeps nothing.
            if (drawn === '' || full === '') {
                continue;
            }
            items.push({ label, line, title, drawn, full, slope: slopeOf(label), room: Infinity });
        }
        if (items.length === 0) {
            return;
        }
        // Every text is written before any box or width is read, here and in each round of
        // namesInTheirRoom(): a read after a write lays the page out again, and a read after a read
        // does not, so the page is laid out once for all the names rather than once a name.
        for (const item of items) {
            if (item.slope > 0.1) {
                item.line.textContent = item.full;
            }
        }
        for (const item of items) {
            if (item.slope > 0.1) {
                // Each pixel the name is shorter lifts its start by the slope, as its end stays at
                // the tick.
                const over = item.label.getBoundingClientRect().bottom - floor;
                if (over > 0) {
                    item.room = item.line.getComputedTextLength() - over / item.slope;
                }
            } else if (trimmed) {
                item.room = column - NAME_GAP;
            }
        }
        // Each text is measured in the line of its own name, which has the font of every name on
        // the axis.
        const shown = namesInTheirRoom(items.map((item) => item.full), (texts) => {
            texts.forEach((text, i) => {
                if (text !== null) {
                    items[i].line.textContent = text;
                }
            });

            return texts.map((text, i) => (text === null ? null : items[i].line.getComputedTextLength()));
        }, items.map((item) => item.room));
        items.forEach((item, i) => {
            item.line.textContent = shown[i];
            if (shown[i] !== item.full) {
                if (item.label.dataset) {
                    item.label.dataset.wkFullLabel = item.full;
                }
            } else if (item.drawn !== item.full && item.title) {
                // ApexCharts' title exists for a name it cut, and this one stands whole again.
                item.title.remove();
            }
        });
    };

    // ApexCharts measures the names in the font there is when it draws, and decides by that measure
    // whether to turn them. A font that arrives later draws them wider than that measure, so a chart
    // first drawn while the page's fonts load is drawn once more when they are in, where the measure
    // holds. A chart that is destroyed, has left the page or has lost its drawing by then is not
    // drawn.
    const drawnAgainOnceTheFontsAreIn = (chart) => {
        const fonts = typeof document !== 'undefined' ? document.fonts : null;
        if (!fonts || fonts.status === 'loaded' || !fonts.ready || typeof chart.updateOptions !== 'function') {
            return;
        }
        fonts.ready.then(() => {
            const destroyed = Boolean(chart.w && chart.w.globals && chart.w.globals.isDestroyed);
            if (!destroyed && chart.el && chart.el.isConnected && chart.el.querySelector('svg.apexcharts-svg')) {
                // Without an animation, this chart alone (each chart of a synchronized group draws
                // itself again), and with the configuration it restores on a reset left as it is,
                // since the empty options change nothing in it.
                chart.updateOptions({}, false, false, false, false);
            }
        });
    };

    config.chart = Object.assign({}, config.chart);
    config.chart.events = Object.assign({}, config.chart.events);
    for (const name of ['mounted', 'updated']) {
        const given = config.chart.events[name];
        config.chart.events[name] = (chart, options) => {
            if (typeof given === 'function') {
                given(chart, options);
            }
            fit(chart);
            if (name === 'mounted') {
                drawnAgainOnceTheFontsAreIn(chart);
            }
        };
    }
}

/** The radius of the marker of a point that no line joins. */
const LONE_POINT_RADIUS = 4;

/**
 * Shows the points of a line or an area series that has no two values side by side as markers.
 *
 * ApexCharts draws a line between two neighboring values and no mark on a point of its own
 * (`markers.size` is 0), so a store's first day, one value in each of two series, drew an empty
 * chart over a table that held both. A series that draws no line at all gets markers, without a
 * ring, and every other series keeps none. A `markers.size` the options or the page's global
 * options set is the developer's and stays.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 */
export function pointsWithoutALineShown(config) {
    const type = config.chart && config.chart.type;
    if (type !== 'line' && type !== 'area') {
        return;
    }
    const own = config.markers && config.markers.size !== undefined;
    const pageWide = typeof window !== 'undefined' && window.Apex && window.Apex.markers
        && window.Apex.markers.size !== undefined;
    if (own || pageWide) {
        return;
    }
    const valueOf = (point) => {
        const y = point !== null && typeof point === 'object' ? (Array.isArray(point) ? point[1] : point.y) : point;

        return y === null || y === undefined || y === '' ? NaN : Number(y);
    };
    const lineless = (Array.isArray(config.series) ? config.series : []).map((series) => {
        if (!series || (series.type !== undefined && series.type !== 'line' && series.type !== 'area')) {
            return false;
        }
        const values = Array.isArray(series.data) ? series.data.map(valueOf) : [];
        if (!values.some((value) => Number.isFinite(value))) {
            return false;
        }
        for (let i = 1; i < values.length; i += 1) {
            if (Number.isFinite(values[i - 1]) && Number.isFinite(values[i])) {
                return false;
            }
        }

        return true;
    });
    if (!lineless.includes(true)) {
        return;
    }
    config.markers = Object.assign({}, config.markers, {
        size: lineless.map((alone) => (alone ? LONE_POINT_RADIUS : 0)),
        strokeWidth: config.markers && config.markers.strokeWidth !== undefined ? config.markers.strokeWidth : 0,
    });
}

/**
 * The values along the x-axis of a chart that lies stand apart.
 *
 * A bar or a range bar with `plotOptions.bar.horizontal` writes its values on the x-axis, and
 * ApexCharts gives that axis as many ticks on a phone as on a desk. Beside the names of the bars a
 * phone leaves little of its width to the axis, and the values stand on each other there. After
 * each draw no two values stand closer than a gap: where they would, the axis takes as many ticks
 * as fit the widest label along its length, which ApexCharts rounds to its steps. Ticks or a step
 * the options or the page's global options set are the developer's, and so is an axis of dates,
 * which ApexCharts thins itself.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 */
export function valueAxisLabelsApart(config) {
    const lying = Boolean(config.plotOptions && config.plotOptions.bar && config.plotOptions.bar.horizontal);
    const axis = config.xaxis || {};
    if (!lying || axis.type === 'datetime') {
        return;
    }
    const pageWide = typeof window !== 'undefined' && window.Apex ? window.Apex.xaxis : undefined;
    const sources = [axis, pageWide].filter((source) => source !== null && typeof source === 'object');
    if (sources.some((source) => ['tickAmount', 'stepSize'].some((name) => source[name] !== undefined && source[name] !== null))) {
        return;
    }

    // The room each label keeps to the next one, in px.
    const gap = 8;
    // Each pass takes fewer ticks, so a few settle it. The count stops a drawing that answers each
    // with labels still too close, and it starts again at the first drawing whose labels stand apart.
    let passes = 0;
    const apart = (chart) => {
        const svg = chart && chart.el ? chart.el.querySelector('svg.apexcharts-svg') : null;
        if (!svg || typeof chart.updateOptions !== 'function') {
            return;
        }
        const boxes = [...svg.querySelectorAll('.apexcharts-xaxis-label')]
            .map(drawnLabelBox)
            .filter((r) => r !== null)
            .sort((a, b) => a.left - b.left);
        const close = boxes.some((r, i) => i > 0 && r.left - boxes[i - 1].right < gap);
        // Every drawing is read before the count stops one, so a drawing whose values stand apart
        // starts it again, and a later update that crowds the axis is thinned as well.
        if (boxes.length < 3 || !close) {
            passes = 0;
            return;
        }
        if (passes >= 3) {
            return;
        }
        const length = boxes[boxes.length - 1].right - boxes[0].left;
        const widest = Math.max(...boxes.map((r) => r.width));
        // As many labels as the widest one fits along the axis with a gap after each, and one step
        // fewer than the axis has now, so every pass thins it.
        const fit = Math.floor((length + gap) / (widest + gap));
        const ticks = Math.max(1, Math.min(fit - 1, boxes.length - 2));
        passes += 1;
        chart.updateOptions({ xaxis: { tickAmount: ticks } }, false, false);
    };

    config.chart = Object.assign({}, config.chart);
    config.chart.events = Object.assign({}, config.chart.events);
    for (const name of ['mounted', 'updated']) {
        const given = config.chart.events[name];
        config.chart.events[name] = (chart, options) => {
            if (typeof given === 'function') {
                given(chart, options);
            }
            apart(chart);
        };
    }
}

/** The chart types whose value axis ApexCharts divides into steps of its own choosing. */
const APEX_STEPPED_VALUE_TYPES = ['line', 'area', 'bar', 'scatter'];

/**
 * Steps the value axis in whole numbers where every value of the chart is a whole number.
 *
 * ApexCharts divides a value axis into round steps of any size, so a chart of counts between 0 and
 * 2, or of nothing but zeros, reads 0, 0.5, 1, 1.5, 2. With `forceNiceScale` it keeps to one step
 * per unit where every value of the chart is a whole number and the axis would take more steps than
 * it has units, in every supported version; a decimal anywhere leaves the scale as ApexCharts
 * divides it, so the option holds through every update of the data. It is set on the value axis of
 * a line, an area, a bar and a scatter chart with one value axis, the x-axis of bars that lie, where
 * the developer chose no steps of their own: no `forceNiceScale`, `tickAmount` or `stepSize`, no
 * logarithmic scale, and no `min` or `max` other than a whole number, in the options or for every
 * chart in `window.Apex`.
 *
 * A stacked chart of whole numbers also takes the top of its value axis from its data, where the
 * developer set no `max` (`stackedWholeNumberTop()`): ApexCharts 8 lifts every positive stacked
 * total by a millionth before it scales the axis, so the span is no whole number and the steps of
 * one unit no longer hold. A chart that streams its points keeps ApexCharts' top, which a new point
 * may pass.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 * @param {{ stackedTop?: boolean }} [options] - `stackedTop: false` leaves the top to ApexCharts.
 * @returns {number|null|undefined} For a stacked chart whose top it may set, the top it set, or null
 *   where ApexCharts keeps its own; undefined for any other chart.
 */
export function wholeNumberSteps(config, options = {}) {
    const type = config.chart && config.chart.type;
    if (!APEX_STEPPED_VALUE_TYPES.includes(type)) {
        return;
    }
    const lying = type === 'bar' && config.plotOptions && config.plotOptions.bar && config.plotOptions.bar.horizontal === true;
    const key = lying ? 'xaxis' : 'yaxis';
    const given = config[key];
    if (Array.isArray(given) && given.length !== 1) {
        return;
    }
    const axis = Array.isArray(given) ? given[0] : given;
    // The axis the page sets for every chart counts as the developer's as well; one set as a list of
    // axes cannot be read against this one, so the chart keeps ApexCharts' steps.
    const pageWide = typeof window !== 'undefined' && window.Apex ? window.Apex[key] : undefined;
    if (Array.isArray(pageWide)) {
        return;
    }
    const sources = [axis, pageWide].filter((source) => source !== null && typeof source === 'object');
    const named = (name) => sources.some((source) => source[name] !== undefined && source[name] !== null);
    if (named('forceNiceScale') || named('tickAmount') || named('stepSize')
        || sources.some((source) => source.logarithmic === true
            || ['min', 'max'].some((name) => source[name] !== undefined && source[name] !== null && !Number.isInteger(source[name])))) {
        return;
    }

    const stepped = Object.assign({}, axis, { forceNiceScale: true });
    const stacked = Boolean(config.chart && config.chart.stacked === true);
    const top = !stacked || options.stackedTop === false || named('max') ? undefined : stackedWholeNumberTop(config);
    if (typeof top === 'number') {
        stepped.max = top;
    }
    config[key] = Array.isArray(given) ? [stepped] : stepped;

    return top;
}

/**
 * The top of the value axis of a stacked chart whose values are all whole numbers, where the
 * largest stacked total is a whole number from 1 to 10, or null.
 *
 * ApexCharts 8 adds a millionth to every positive stacked total before it scales the value axis, so
 * a total of 1 reaches the scale as 1.000001: the axis then ends at 1.2 in steps of 0.2, since the
 * rule that keeps whole numbers to one step per unit asks for a span of whole units. With the total
 * as the axis' own top the span is whole again. Above ten the steps ApexCharts chooses are whole
 * units already, so the axis keeps its top. The totals are summed per category, or per x on an axis
 * of numbers, within each `group` of series. A value that is not a whole number, a series of its
 * own type beside others and an unstacked chart leave the axis to ApexCharts.
 *
 * @param {Object} config - The ApexCharts options.
 * @returns {number|null}
 */
export function stackedWholeNumberTop(config) {
    if (!config || !config.chart || config.chart.stacked !== true || !Array.isArray(config.series)) {
        return null;
    }

    const totals = new Map();
    for (const series of config.series) {
        if (!series || typeof series !== 'object' || !Array.isArray(series.data) || series.type !== undefined) {
            return null;
        }

        const group = series.group === undefined || series.group === null ? '' : String(series.group);
        for (let j = 0; j < series.data.length; j += 1) {
            const point = series.data[j];
            let x = j;
            let y = point;
            if (Array.isArray(point)) {
                [x, y] = point;
            } else if (point !== null && typeof point === 'object') {
                x = point.x;
                y = point.y;
            }
            if (y === null || y === undefined) {
                continue;
            }
            if (typeof y !== 'number' || !Number.isInteger(y)) {
                return null;
            }
            const key = `${group}|${typeof x === 'number' ? `n${x}` : `j${j}`}`;
            totals.set(key, (totals.get(key) || 0) + Math.max(0, y));
        }
    }

    let top = 0;
    for (const total of totals.values()) {
        top = Math.max(top, total);
    }

    return top >= 1 && top <= 10 ? top : null;
}

/**
 * The decimal places a number is written with, up to two, or `null` for one that needs more.
 *
 * @param {number} value
 * @returns {number|null}
 */
function xDecimalPlaces(value) {
    for (let places = 0; places <= 2; places += 1) {
        const scaled = value * 10 ** places;
        if (Math.abs(Math.round(scaled) - scaled) < 1e-9) {
            return places;
        }
    }

    return null;
}

/**
 * Steps the x-axis of a scatter or a bubble chart on the grid its points stand on: whole numbers,
 * tenths or hundredths.
 *
 * ApexCharts divides a numeric x-axis evenly by its number of ticks, without round steps: under 30
 * points one tick fewer than the points, else one per 150 px of the drawing, so ten ratings from 1 to
 * 5 stand at 1, 1.44, 1.89 and on, and it writes the labels without decimals, so positions between
 * whole numbers read 0, 1, 2, 2. Where every x of the chart has at most two decimals, the axis takes
 * the most ticks that divide its span into steps of that grid, no more than the span has steps, one
 * fewer than the points or one per 150 px of `width`, and writes its labels with the decimals the
 * ticks need; an axis of points between whole numbers is named numeric and spans the points, since
 * ApexCharts writes an unnamed one without decimals. A span of whole numbers that no such number
 * above one divides keeps ApexCharts' ticks.
 * A span of tenths or hundredths that none divides keeps ApexCharts' number of ticks, never more than
 * the grid has steps, and writes the labels with the decimals of the points, so no two read alike.
 * Ticks, a step, a `min`, a `max` or decimals the options or `window.Apex` set are the developer's,
 * and so is an axis of dates or categories.
 *
 * @param {Object} config - The ApexCharts options, completed in place.
 * @param {number} width - The width of the drawing, in px.
 */
export function wholeNumberXSteps(config, width) {
    const type = config.chart && config.chart.type;
    const axis = config.xaxis || {};
    if ((type !== 'scatter' && type !== 'bubble') || axis.type === 'datetime' || axis.type === 'category' || !(width > 0)) {
        return;
    }
    const pageWide = typeof window !== 'undefined' && window.Apex ? window.Apex.xaxis : undefined;
    const sources = [axis, pageWide].filter((source) => source !== null && typeof source === 'object');
    if (sources.some((source) => ['tickAmount', 'stepSize', 'min', 'max', 'decimalsInFloat']
        .some((name) => source[name] !== undefined && source[name] !== null))) {
        return;
    }

    let low = Infinity;
    let high = -Infinity;
    let points = 0;
    let places = 0;
    for (const series of Array.isArray(config.series) ? config.series : []) {
        const data = series && Array.isArray(series.data) ? series.data : [];
        points = Math.max(points, data.length);
        for (const point of data) {
            if (point === null || point === undefined) {
                continue;
            }
            const x = Array.isArray(point) ? point[0] : (typeof point === 'object' ? point.x : undefined);
            const own = typeof x === 'number' && Number.isFinite(x) ? xDecimalPlaces(x) : null;
            if (own === null) {
                return;
            }
            places = Math.max(places, own);
            low = Math.min(low, x);
            high = Math.max(high, x);
        }
    }
    // The span in steps of the grid, so the division below is one of whole numbers.
    const scale = 10 ** places;
    const span = Math.round(high * scale) - Math.round(low * scale);
    if (!(span >= 1)) {
        return;
    }
    const most = Math.max(1, Math.min(points < 30 ? points - 1 : Infinity, Math.round(width / 150)));
    let ticks = Math.min(span, most);
    while (ticks > 1 && span % ticks !== 0) {
        ticks -= 1;
    }
    // Points between whole numbers: ApexCharts reads an axis whose type nobody named as numeric and
    // writes its labels with `toFixed(0)`, `decimalsInFloat` or not, and it may start the axis at a
    // round number below the first point, so ten weights from 0.5 to 3 read 0, 1, 1, 2, 2, 3. The
    // axis is named numeric and spans the points, so its ticks stand on their grid.
    const between = places > 0 ? { type: axis.type ?? 'numeric', min: low, max: high } : {};
    if (ticks === 1 && span > 1) {
        if (places === 0) {
            return;
        }
        const apexTicks = points < 30 ? points - 1 : Math.round(width / 150);
        config.xaxis = Object.assign({}, axis, between, { tickAmount: Math.max(1, Math.min(apexTicks, span)), decimalsInFloat: places });

        return;
    }

    // The labels take the decimals their values need: those of the first tick and of the step.
    const decimals = Math.max(xDecimalPlaces(low) ?? places, xDecimalPlaces(span / ticks / scale) ?? places);
    config.xaxis = Object.assign({}, axis, between, { tickAmount: ticks, decimalsInFloat: decimals });
}

/**
 * Lets the tooltip of an ApexCharts chart read the chart's current options.
 *
 * ApexCharts builds its tooltip once per chart and keeps it through every update, while
 * `updateOptions()` merges the options into a new object. Up to ApexCharts 6 the tooltip holds the
 * object it was built with as `tConfig`, so a theme swap reached the options and not the tooltip:
 * it went on drawing the theme of the first render, a light tooltip on a dark chart. From
 * ApexCharts 7 on, `tConfig` is a getter on the tooltip's prototype that reads the current options,
 * and the instance is left as it is.
 *
 * @param {object} chart an ApexCharts instance, after its constructor has run
 */
export function tooltipFollowsTheOptions(chart) {
    const tooltip = chart && chart.w && chart.w.globals ? chart.w.globals.tooltip : null;
    if (! tooltip || typeof tooltip !== 'object') {
        return;
    }
    const held = Object.getOwnPropertyDescriptor(tooltip, 'tConfig');
    if (! held || ! ('value' in held) || ! held.configurable) {
        return;
    }
    let fallback = held.value;
    Object.defineProperty(tooltip, 'tConfig', {
        configurable: true,
        enumerable: held.enumerable,
        get() {
            return (chart.w && chart.w.config && chart.w.config.tooltip) || fallback;
        },
        // The tooltip writes the field in its constructor only, which has run by now; a later
        // write replaces what is read while the chart has no options.
        set(value) {
            fallback = value;
        },
    });
}

/**
 * The chart types that draw a series as a line, as points or as an arc. In the categorical palette
 * they take a series' edge, the color that stands at 3:1 on the page, as the line itself is the data.
 */
const APEX_EDGE_TYPES = ['line', 'area', 'rangeArea', 'scatter', 'bubble', 'radar', 'radialBar'];

/**
 * The chart types that fill a shape per series or per slice. In the categorical palette they take
 * the pastel fill, outlined in the series' edge, and a label on the shape takes the label color.
 */
const APEX_OUTLINED_TYPES = ['bar', 'rangeBar', 'pie', 'donut', 'polarArea'];

/**
 * The chart types whose labels sit on a filled shape or cell rather than on the page.
 */
const APEX_LABEL_ON_FILL_TYPES = [...APEX_OUTLINED_TYPES, 'treemap', 'heatmap'];

/**
 * The animations of a chart that is themed again, or told the reader's motion preference again.
 *
 * Less motion turns the animations off; it never turns on what the chart's own options turned off.
 * Both paths wrote `enabled: !reduced`, so a heatmap drawn with `chart.animations.enabled: false`
 * animated on its first theme swap and again when the reader allowed motion. A theme swap moves
 * its colors over 250 ms where the chart animates updates at all.
 *
 * @param {object|undefined} own the `chart.animations` of the chart's own options
 * @param {boolean} reduced whether the reader asked for less motion
 * @returns {{enabled: boolean, dynamicAnimation: {enabled: boolean, speed: number}}}
 */
export function themeSwapAnimations(own, reduced) {
    const mine = own !== null && typeof own === 'object' ? own : {};
    const enabled = !reduced && mine.enabled !== false;
    const updates = enabled && mine.dynamicAnimation?.enabled !== false;

    return Object.assign({}, mine, {
        enabled,
        dynamicAnimation: Object.assign({}, mine.dynamicAnimation, { enabled: updates, speed: updates ? 250 : 0 }),
    });
}

/**
 * WireKit ApexCharts Alpine Component.
 *
 * Initializes an ApexCharts instance with automatic WireKit theming via CSS
 * variables. A MutationObserver on <html> + <body> watches for .dark class
 * toggles and re-applies theme colors via chart.updateOptions(). The print events
 * and the print media type re-apply them at once, so the chart goes onto paper in
 * the colors the page prints in.
 *
 * License notice — ApexCharts is non-MIT. Developers below the $2M USD
 * annual-revenue threshold use the Community License (free); developers
 * above must purchase a Commercial License from ApexCharts. WireKit ships
 * only this Alpine glue (MIT); the JS library (apexcharts npm package) is
 * the developer's install + license responsibility.
 *
 * @param {Object} config - ApexCharts options object (chart, series, xaxis,
 *   etc.) emitted by ApexChartsAdapter.normalizeData() + defaultOptions().
 *   Passed via Alpine x-data. Alpine hands a factory its argument as given and
 *   makes only the returned object reactive, so this is the plain object;
 *   `Alpine.raw()` before ApexCharts keeps it plain for a caller who passes a
 *   reactive one.
 *
 * Lifecycle:
 * - init(): queues the chart's build, which runs in a task of its own once the start is done
 *   (utils/chart-build-queue.js)
 * - destroy(): cleans up chart, observer, the print listeners, and Livewire event listener
 *
 * Cleanup is automatic on Livewire SPA navigation (livewire:navigating)
 * and Alpine component teardown (destroy() lifecycle hook).
 */
export default function wirekitApexChart(config) {
    return {
        // Handles set while the component runs, declared so that they are its own: Alpine stores a
        // property no scope declares on the outermost scope around the component.
        // The chart's build, queued until its turn (utils/chart-build-queue.js), and the payload
        // the component rendered beside the chart when it started, which the chart is built from.
        _cancelBuild: null,
        _dataAtStart: null,
        _cellShapeTooltipCleanup: null,
        _hoverPaused: null,
        _hoverEnterHandler: null,
        _hoverLeaveHandler: null,
        _wireStreamFlushScheduled: null,
        _mount: null,
        _wireStreamQueue: null,
        _wireStreamFlush: null,
        _wireStreamHandler: null,
        _wireStreamMode: null,
        _wireStreamCap: null,
        _detachRaf: null,

        chart: null,
        _navCleanup: null,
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
        _darkModeObserver: null,
        _darkModeDebounce: null,
        // The print events and the print media type, heard to draw the chart for paper.
        _onPrintTurn: null,
        _printMedia: null,

        // The palette the chart is currently painted with. See the dark-mode observer:
        // it fires on class mutations that have nothing to do with the theme, and this
        // is what tells those apart from a real one.
        _themeSignature: null,
        // The config a theme swap re-themes from, holding the data the chart shows now: a
        // Livewire update and a streamed point write theirs into it (see init()).
        _rawConfig: null,
        // The top of the value axis a stacked chart of whole numbers takes from its data, null where
        // ApexCharts keeps its own, and undefined for any other chart (`wholeNumberSteps()`).
        _stackedTop: undefined,
        // The bounded retry for the first render, and the standing watch that
        // keeps the tab stops stripped through every later rebuild. Declared
        // here with the other handles so destroy() has a complete list to work
        // from — a handle that only ever appears inside a method is one nobody
        // reading the teardown knows to look for.
        _hiddenTabStopRaf: null,
        _hiddenTabStopObserver: null,
        // The frame the cell-shape tooltip anchor waits on before the tooltip
        // element exists. It is held here for the same reason as the two above:
        // the wait is a chain of up to 31 frames, and a chain nobody can cancel
        // outlives the component it belongs to.
        _tooltipAnchorRaf: null,
        // The unsubscribe for the live reduced-motion watch. Declared here with the
        // other handles for the reason the comment above gives: a handle that only ever
        // appears inside a method is one nobody reading the teardown knows to look for.
        _motionCleanup: null,
        // Stops the wait for a library that was not on the page at init() — utils/await-peer.js.
        _stopAwaitingLibrary: null,
        // Stops the tip of a shortened axis label — utils/chart-label-tips.js.
        _stopLabelTips: null,
        _manualColorIndices: new Set(),

        init() {
            // ApexCharts peer-dependency guard. WireKit ships only the
            // adapter glue (`dist/wirekit-apex.js`, its size listed in
            // `dist/README.md`) — the developer installs `apexcharts` via npm and exposes it on
            // `window.ApexCharts` per the chart-component docs.
            //
            // When the global is missing we render a visible in-DOM
            // fallback panel inside the chart container (instead of
            // returning silently with only a console.error, which paints
            // a blank white box that's indistinguishable from a styling
            // bug). The on-screen panel surfaces the install command, the
            // license reminder, and a link to apexcharts.com/license so
            // the developer can act without opening DevTools first.
            // Asked until it can be answered — utils/await-peer.js. The library may land after
            // Alpine has mounted this chart (a lazily imported apexcharts), so the panel and the
            // console hint wait for the load plus a grace period instead of speaking at once.
            this._dataAtStart = chartServerDataNow(this.$el);
            this._stopAwaitingLibrary = awaitPeer({
                isReady: () => typeof ApexCharts !== 'undefined',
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

        _warnMissingLibrary() {
            // Deduplicate the console.error so N apex charts on the same
            // page emit one warning instead of N. The in-DOM fallback
            // panel still renders per-chart (each chart needs its own
            // visible advisory).
            if (typeof window !== 'undefined' && !window.__wirekit_apexcharts_missing_warned__) {
                window.__wirekit_apexcharts_missing_warned__ = true;
                console.error(
                    'WireKit: ApexCharts is not loaded. Install it via npm:\n' +
                    '  npm install apexcharts\n' +
                    'And import it in your app.js:\n' +
                    '  import ApexCharts from "apexcharts";\n' +
                    '  window.ApexCharts = ApexCharts;\n' +
                    '\nLicense reminder: ApexCharts is non-MIT.\n' +
                    'See https://apexcharts.com/license/ for terms.'
                );
            }
        },

        _renderMissingLibraryPanel() {
            this.$nextTick(() => {
                const mount = this.$refs.mount;
                if (!mount) {
                    return;
                }

                // Inline styles only — no Tailwind utilities, no CSS-
                // variable lookups (the developer might have a misconfig
                // there too; the fallback must paint reliably no matter
                // what state the surrounding theme is in). Reads as a
                // muted-yellow advisory panel on light backgrounds and
                // adapts to dark mode via CSS color-scheme inheritance.
                // The panel goes into the mount, and the mount carries `aria-hidden`
                // (see _removeHiddenTabStop). A `role="alert"` inside an aria-hidden subtree
                // is never announced — the browser does not walk into it — so the one
                // message that exists to reach a reader when the chart cannot render would
                // reach nobody. The attribute is lifted for as long as the fallback is
                // the only thing in there; the guard puts it back when a chart renders.
                mount.removeAttribute('aria-hidden');

                // Same host-width branch as the Chart.js panel, and for the same
                // reason: `sparkline` is in this adapter's supportedTypes(), so an
                // inline sparkline on the ApexCharts engine puts this panel in a 4rem
                // box, where the full panel would become a column of a few characters
                // per line inside a sentence.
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
                const availablePx = roomFor(mount);
                const compact = availablePx > 0 && availablePx < 240;
                mount.setAttribute('data-wk-chart-missing', compact ? 'compact' : 'full');

                mount.innerHTML = compact ? `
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
                        <span aria-hidden="true">! ApexCharts missing</span>
                        <span style="position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;">ApexCharts is not loaded. Install the apexcharts npm package and expose it on window.ApexCharts; the browser console carries the commands.</span>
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
                            ApexCharts is not loaded.
                        </div>
                        <p style="margin: 0 0 0.5rem 0;">
                            WireKit's ApexCharts adapter glue is loaded, but the
                            <code style="font-family: ui-monospace, monospace; font-size: 0.85em; padding: 0.05rem 0.25rem; background: color-mix(in oklab, var(--color-wk-warning-text, #78350f) 12%, transparent); border-radius: 0.2rem;">apexcharts</code>
                            npm package is missing or not exposed on
                            <code style="font-family: ui-monospace, monospace; font-size: 0.85em; padding: 0.05rem 0.25rem; background: color-mix(in oklab, var(--color-wk-warning-text, #78350f) 12%, transparent); border-radius: 0.2rem;">window.ApexCharts</code>.
                        </p>
                        <p style="margin: 0 0 0.5rem 0;">
                            Install it and expose it globally:
                        </p>
                        <pre tabindex="0" style="margin: 0 0 0.5rem 0; padding: 0.625rem 0.75rem; outline-offset: 2px; background: color-mix(in oklab, var(--color-wk-warning-text, #78350f) 12%, transparent); border-radius: 0.25rem; font-family: ui-monospace, monospace; font-size: 0.75rem; line-height: 1.5; overflow-x: auto;">npm install apexcharts

// resources/js/app.js
import ApexCharts from 'apexcharts';
window.ApexCharts = ApexCharts;</pre>
                        <p style="margin: 0; font-size: 0.75rem; opacity: 0.9;">
                            <strong>License reminder:</strong> ApexCharts is non-MIT.
                            See <a href="https://apexcharts.com/license/"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   style="color: var(--color-wk-warning-text, #78350f); text-decoration: underline;">apexcharts.com/license</a>
                            for terms (Community free under $2M USD revenue, Commercial above).
                        </p>
                    </div>
                `;
            });
        },

        /**
         * The library arrived after the panel. The boot clears the mount before it renders, so
         * only the marker has to go — and the marker is the one thing that says the mount is
         * showing a panel rather than a chart.
         */
        _clearMissingLibraryPanel() {
            const mount = this.$refs.mount;
            if (!mount || typeof mount.removeAttribute !== 'function') return;

            mount.removeAttribute('data-wk-chart-missing');
        },

        /** Build the chart — at once when the library is on the page, or the moment it lands. */
        _boot() {
            this._cancelBuild?.();
            this._cancelBuild = queueChartBuild(() => {
                this._cancelBuild = null;
                const mount = this.$refs.mount;
                if (!mount) return;

                // ApexCharts builds its own structures from the options, and a
                // reactive Proxy fed to it is tracked twice. `config` is the
                // factory's argument, which Alpine passes through unwrapped, so
                // for the server-rendered payload Alpine.raw() returns it as it
                // is; the call covers a caller who passes a reactive object.
                const rawConfig = this._flattenApexConfig(Alpine.raw(config));

                // Where the data points lead: out of the options before ApexCharts reads them, as it
                // does not ignore a key it does not know.
                this._links = takePointLinks(rawConfig);
                this._tooltipExtras = takeTooltipExtras(rawConfig);

                // The palette is the component's, read above, and not an option ApexCharts knows.
                delete rawConfig.wkPalette;

                // A theme swap re-themes from this config, so it has to hold the data the chart
                // shows: a Livewire update and a streamed point write theirs into it too. New
                // arrays are assigned rather than shared ones changed, because the copy above is
                // shallow and its arrays belong to the factory's argument.
                this._rawConfig = rawConfig;

                // Read CSS variables off the mount element — resolves correctly
                // regardless of whether .dark is on <html>, <body>, or an ancestor.
                const style = getComputedStyle(mount);
                const colors = this._resolveThemeColors(style);
                const fontFamily = style.getPropertyValue('--font-wk-sans').trim()
                    || 'ui-sans-serif, system-ui, sans-serif';

                // The theme the chart is built with, in the form the observer compares, so the
                // first class change on html or body that leaves the palette as it is themes
                // nothing. Unset, it let that first change through on every chart of the page.
                this._themeSignature = fontFamily + '|' + JSON.stringify(colors);

                // Track datasets that carry user-supplied colors before we apply
                // theme defaults — those are excluded from dark-mode re-theming
                // so the developer's explicit color choices stay frozen across
                // the toggle.
                (rawConfig.series || []).forEach((series, i) => {
                    if (series && series.color) this._manualColorIndices.add(i);
                });

                const themed = this._themeApexConfig(rawConfig, colors, fontFamily);

                textOnlyInApexMarkup(themed);
                radarLabelsInside(themed);
                pointsWithoutALineShown(themed);
                // Ahead of the edges, so the edges make room for the names as they are drawn.
                categoryNamesInTheirRoom(themed, ownAxisTrim(rawConfig), ownAxisThinning(rawConfig));
                xaxisLabelsInside(themed);
                valueAxisLabelsApart(themed);
                // A chart that streams its points keeps ApexCharts' top, which a new point may pass.
                this._stackedTop = wholeNumberSteps(themed, { stackedTop: !this.$el?.dataset?.wireStreamEvent });
                wholeNumberXSteps(themed, mount.getBoundingClientRect().width);
                withoutHiddenKeyboardNavigation(themed, mount.closest('[aria-hidden="true"]') !== null);
                this._linkApexPoints(themed, mount);

                // ApexCharts' own per-type tooltips do not handle tuple-shaped
                // y-values well — a range bar would show a raw timestamp, a
                // boxplot one value for its five — and no PHP path can carry a
                // JS formatter through the developer's `:options`. No per-type
                // formatter is needed for that here: every ApexCharts type goes
                // through the unified `renderUnifiedTooltip` swap above, one
                // tooltip layout matched to the scatter-bubble shape described
                // at the top of this file.
                const apexType = themed.chart?.type;

                // Honor reduced-motion at chart-construction time: disable
                // animations entirely when the OS preference is set, so the
                // first paint is instant.
                if (this._reducedMotion()) {
                    if (!themed.chart) themed.chart = {};
                    themed.chart.animations = { enabled: false };
                }

                // Mixed-chart line-marker suppression. ApexCharts has a
                // documented limitation — `tooltip.shared: true, intersect:
                // false` (which mixed bar+line charts need so hovering
                // anywhere shows all series' values) is mutually exclusive
                // with per-series active-marker tracking on the line series.
                // ApexCharts still renders a static active-marker dot on
                // every line vertex on hover — the dot stays at the
                // highest-Y vertex regardless of where the cursor is, which
                // reads as a "ghost data point stuck in mid-air". A marker of
                // our own, repositioned on mouse move, would anchor to its own
                // nearest x-index rather than the bar tooltip's and draw a
                // second, disconnected dot. So the active-marker dot is
                // suppressed on every line-like series in a mixed chart. The
                // shared tooltip already shows the line's y-value for the
                // hovered x, so the marker is redundant; removing it removes
                // the ghost and matches the bar-only mental model ("hover
                // anywhere on the chart → tooltip shows all values at that x").
                const hasBar = (themed.series || []).some(
                    (s) => s && (s.type === 'bar' || s.type === 'column')
                );
                const hasLineLike = (themed.series || []).some(
                    (s) => s && (s.type === 'line' || s.type === 'area' || s.type === undefined)
                );
                const isMixed = apexType === 'line' && hasBar && hasLineLike;
                if (isMixed) {
                    themed.markers = themed.markers || {};
                    // size: 0 — line draws as a pure smooth curve with no
                    // dot at each data point (visually cleaner for the
                    // overlay-on-bars composition).
                    if (themed.markers.size === undefined) themed.markers.size = 0;
                    // hover.size: 0 — kills the active-marker dot that
                    // ApexCharts otherwise renders on the line when the
                    // shared tooltip fires (the ghost-dot symptom). A fixed
                    // active size is every marker's size while it is active,
                    // so where a line of lone points has its markers
                    // (`pointsWithoutALineShown()`) only the offset of 0
                    // stays: an active marker keeps its own size then, none
                    // on every other line and the lone point's on its own.
                    themed.markers.hover = themed.markers.hover || {};
                    const lonePoints = Array.isArray(themed.markers.size) && themed.markers.size.some((size) => size > 0);
                    if (themed.markers.hover.size === undefined && !lonePoints) themed.markers.hover.size = 0;
                    if (themed.markers.hover.sizeOffset === undefined) themed.markers.hover.sizeOffset = 0;
                }

                // Hover state for cells with color-scale shading (heatmap +
                // treemap). ApexCharts defaults `states.hover.filter.type =
                // 'lighten'` with a strong value, which drives already-pale
                // color-scaled cells (low-value heatmap cells, small treemap
                // cells) toward near-white on hover, making the hovered cell
                // effectively invisible. Force a subtle `darken` instead so
                // light cells get a touch darker (visible affordance) and
                // dark cells stay hoverable.
                //
                // Tooltip positioning for all five cell-shape types (radar,
                // heatmap, treemap, range-bar, range-area) is handled by the
                // native-DOM rAF pin loop further down — after this.chart.render().
                if (apexType === 'heatmap' || apexType === 'treemap') {
                    themed.states = themed.states || {};
                    themed.states.hover = themed.states.hover || {};
                    themed.states.hover.filter = themed.states.hover.filter || {
                        type: 'darken',
                        value: 0.12,
                    };
                }

                // Clear any pre-existing rendered SVG inside the mount
                // before constructing a fresh ApexCharts instance. On
                // the first mount the mount is empty (Blade rendered
                // nothing inside `<div x-ref="mount">`), so this is a
                // no-op. On replay (a host application that saves the
                // mount's innerHTML, clears it, re-injects, then calls
                // Alpine.initTree) the saved markup contains the
                // previously-rendered chart SVG. Without this clear,
                // ApexCharts detects existing canvas children and skips
                // the entrance animation — visible to the user as "the
                // replay button does nothing". Forcing an empty mount
                // guarantees a clean slate so `render()` always plays
                // the entrance animation.
                mount.innerHTML = '';
                // Resolve every `var(--token)` reference in the config
                // tree — per-dataset `color`, heatmap colorScale ranges,
                // annotation fillColor / borderColor, candlestick stroke
                // colors, timeline fillColor — ApexCharts hands these
                // straight to SVG `fill="…"`, which does not parse CSS
                // vars. Without this walk, every such reference silently
                // falls back to ApexCharts' default first-series blue.
                const resolvedThemed = resolveCssVarsDeep(themed, style, new Map(), { host: this.$refs?.mount?.parentElement ?? null });
                // Kept out of Alpine's reactivity, so every call reaches ApexCharts itself.
                this.chart = keepRaw(new ApexCharts(mount, resolvedThemed));
                // Before the first draw, so every later theme swap reaches the tooltip as well.
                tooltipFollowsTheOptions(this.chart);
                this.chart.render();
                this._removeHiddenTabStop(mount);

                // A shortened axis label shows its full text in the kit's tip, where the view drew
                // one (`label-tips`, on by default). Stopped first, for a chart that is built again.
                this._stopLabelTips?.();
                this._stopLabelTips = watchLabelTips(mount, this.$refs.labelTip ?? null);

                // A Livewire update renders new labels and series beside the chart, outside its
                // `wire:ignore`; follow them and update the chart in place.
                this._stopFollowingServerData = followChartServerData(this.$el, (payload) => this._applyServerData(payload), this._dataAtStart);

                // Radar tooltip — bypass ApexCharts' event system.
                // `themed.chart.events.dataPointMouseEnter` never fires for a
                // radar: ApexCharts' radar implementation uses cursor-proximity
                // over the polygon fill to determine the "active vertex"
                // without firing a standard data-point event we can hook.
                // Native DOM events on the rendered SVG are reliable. Strategy:
                //   1. Track which marker `<path>` is currently under the
                //      cursor via `pointermove` on the chart's baseEl.
                //   2. Observe the tooltip element's inline style for changes
                //      (ApexCharts repositions it on every cursor move); each
                //      time it changes, overwrite with our marker-anchored
                //      position. A reentry guard prevents infinite loops.
                //   3. Use the marker `<path>`'s getBoundingClientRect() —
                //      the browser composes all parent SVG transforms
                //      (`translate(2, 30)` + `translate(centerX, centerY)` +
                //      `cx/cy` offsets) automatically.
                // Native-DOM tooltip anchor for cell-shape charts.
                //
                // Why this exists: for radar / heatmap / treemap / range-bar
                // / range-area, ApexCharts' internal tooltip positioning is
                // unreliable — radar uses proximity-based vertex detection
                // and skips dataPointMouseEnter; treemap stamps a top-of-
                // canvas fallback on first hover that persists; range-bar
                // misses bars near the chart edge. The user-visible result
                // is tooltips floating away from the hovered cell/marker.
                //
                // Why an rAF pin loop (and not a MutationObserver):
                //   - ApexCharts continuously rewrites `style.left/top`
                //     during cursor movement, sometimes via `cssText`
                //     replacement which strips `!important`.
                //   - A MutationObserver that fires on each write and
                //     overrides creates a visible 2-state wobble: our
                //     position → ApexCharts' position → our position → …
                //   - An rAF loop running at ~60 fps writes our position
                //     every frame, racing ApexCharts' once-per-mousemove
                //     writes, so the tooltip stays visually pinned with
                //     no oscillation.
                //
                // The loop is bounded: it runs only while the cursor is
                // inside the chart (pointerenter / pointerleave gates it)
                // and only while the tooltip carries `apexcharts-active`,
                // so it's cheap when no one is hovering.
                if (['heatmap', 'treemap', 'radar', 'rangeBar', 'rangeArea'].includes(apexType)) {
                    const cellChart = this.chart;
                    // ApexCharts' classes are `apexcharts-{type}-area` with
                    // hyphens (rangebar / rangearea), not camelCase (the
                    // chart-type config key is camelCase: rangeBar, rangeArea —
                    // a different convention).
                    //
                    // The element pointer tracking records per type: the
                    // data point under the cursor. For the cell-shape types
                    // it is the cell, and their tooltip is `intersect: true`,
                    // so it is only active over one. For radar it is the
                    // marker, which resolveActiveElement() prefers over the
                    // title lookup. Without radar in this map that preferred
                    // route would never run and the title would carry every
                    // hover: on two axes named alike it would pin the tooltip
                    // to the last one.
                    const pointerSelectorByType = {
                        heatmap: '.apexcharts-heatmap-rect',
                        treemap: '.apexcharts-treemap-rect',
                        radar: '.apexcharts-marker',
                        rangeBar: '.apexcharts-rangebar-area',
                        rangeArea: '.apexcharts-rangearea-area',
                    };

                    const waitForTooltip = (attempts) => {
                        // The chart is nulled by destroy(), and this chain is a
                        // queued frame the teardown cannot reach into. Without
                        // this line the wait would keep running on a torn-down
                        // component and — if ApexCharts' DOM were still around —
                        // attach six listeners and assign
                        // `_cellShapeTooltipCleanup` after destroy() had already
                        // looked at it, so nobody would ever call the cleanup.
                        if (!this.chart) {
                            this._tooltipAnchorRaf = null;
                            return;
                        }

                        const baseEl = cellChart?.w?.globals?.dom?.baseEl;
                        const tooltipEl = cellChart?.w?.globals?.dom?.elTooltip
                            || baseEl?.querySelector('.apexcharts-tooltip');
                        if (!baseEl || !tooltipEl) {
                            this._tooltipAnchorRaf = attempts > 0
                                ? requestAnimationFrame(() => waitForTooltip(attempts - 1))
                                : null;
                            return;
                        }
                        this._tooltipAnchorRaf = null;
                        setupNativeAnchor(baseEl);
                    };

                    const setupNativeAnchor = (baseEl) => {
                        const pointerSelector = pointerSelectorByType[apexType];
                        let pointerTarget = null;
                        let lastPointer = null;
                        let pinLoopActive = false;
                        let pinRaf = 0;

                        // ApexCharts draws the chart again on a theme change,
                        // on new data and once the page's fonts are in. Each
                        // drawing empties the host and puts a new tooltip and
                        // new cells into it. The host stays, and with it the
                        // listeners below, so the tooltip is looked up in the
                        // host on every frame, never kept from a drawing.
                        const tooltipOf = () => cellChart?.w?.globals?.dom?.elTooltip
                            || baseEl.querySelector('.apexcharts-tooltip');

                        // A tooltip that is open while the chart draws again
                        // is opened again by ApexCharts at the pointer, with
                        // no event the listeners below would see. The cell
                        // recorded before that drawing has left the page by
                        // then, and the cell the new drawing put under the
                        // pointer takes its place.
                        const cellUnderThePointer = () => {
                            if (!lastPointer || !pointerSelector || typeof document.elementsFromPoint !== 'function') {
                                return null;
                            }
                            for (const element of document.elementsFromPoint(lastPointer.x, lastPointer.y)) {
                                const cell = element.closest?.(pointerSelector);
                                if (cell && baseEl.contains(cell)) {
                                    return cell;
                                }
                            }
                            return null;
                        };

                        // Per-type "which data element is hovered?" resolver.
                        //
                        // For radar: prefer the marker the cursor is over
                        // (pointerTarget, recorded by onActivity whenever
                        // the pointer crosses a marker and kept until it
                        // leaves the chart). The title lookup is the
                        // fallback for a tooltip no pointer opened, and it
                        // cannot tell two axes named alike apart. Keeping
                        // the last marker is safe: off the markers
                        // ApexCharts hides a radar tooltip, so a kept
                        // marker is never paired with another vertex's
                        // tooltip.
                        const resolveRadarMarkerByTitle = (tooltipEl) => {
                            const title = tooltipEl.querySelector('.apexcharts-tooltip-title')?.textContent?.trim();
                            if (!title) return null;
                            const labels = baseEl.querySelectorAll('.apexcharts-xaxis-label');
                            let idx = -1;
                            labels.forEach((label, i) => {
                                if (label.textContent.trim() === title) idx = i;
                            });
                            if (idx < 0) return null;
                            return baseEl.querySelector(`.apexcharts-marker[j="${idx}"]`);
                        };
                        const resolveActiveElement = (tooltipEl) => {
                            if (apexType === 'radar') {
                                // 1) Pointer target if it's a marker and still
                                //    in the DOM.
                                if (pointerTarget && pointerTarget.isConnected
                                    && pointerTarget.classList?.contains('apexcharts-marker')) {
                                    return pointerTarget;
                                }
                                // 2) Title-based lookup fallback.
                                return resolveRadarMarkerByTitle(tooltipEl);
                            }
                            // Cell-shape types — last cell the cursor passed
                            // over. `intersect: true` means the tooltip can
                            // only be active while the cursor is over a cell.
                            // A cell a new drawing replaced is looked up again
                            // under the pointer.
                            if (pointerTarget && !pointerTarget.isConnected) {
                                pointerTarget = cellUnderThePointer();
                            }
                            return pointerTarget;
                        };

                        // The actual per-frame pin. Computes the desired
                        // position once and writes it inline. We do not
                        // use applyPositionFor's double-rAF retry here —
                        // by the time the loop starts, the tooltip has
                        // real dimensions, and any 0×0 frame just gets
                        // re-tried on the next rAF tick.
                        const pinFrame = () => {
                            pinRaf = 0;
                            if (!pinLoopActive) return;
                            // Defensive: if the chart has been destroyed
                            // (livewire navigate, replay re-mount), the host
                            // may already be detached from the document.
                            // Reading classList / getBoundingClientRect on a
                            // detached element is safe but pointless — bail
                            // without queuing another frame so the loop
                            // terminates cleanly.
                            if (!baseEl || !baseEl.isConnected) {
                                stopPin();
                                return;
                            }
                            // The tooltip of the drawing on screen. A drawing
                            // in progress has none for a moment, and that
                            // frame writes nothing.
                            const tooltipEl = tooltipOf();
                            // No-op when the tooltip is hidden — ApexCharts
                            // controls show/hide via the
                            // `apexcharts-active` class.
                            if (tooltipEl && tooltipEl.classList.contains('apexcharts-active')) {
                                const target = resolveActiveElement(tooltipEl);
                                if (target && typeof target.getBoundingClientRect === 'function') {
                                    const cellRect = target.getBoundingClientRect();
                                    const baseRect = baseEl.getBoundingClientRect();
                                    const tipRect = tooltipEl.getBoundingClientRect();
                                    if (tipRect.width > 0 && tipRect.height > 0) {
                                        const cellCenterX = cellRect.left + cellRect.width / 2;
                                        const cellCenterY = cellRect.top + cellRect.height / 2;
                                        let left;
                                        let top;
                                        if (apexType === 'radar') {
                                            // Bottom-left anchor at marker center —
                                            // panel extends up-and-right of the vertex
                                            // so the marker stays visible.
                                            left = cellCenterX - baseRect.left;
                                            top = cellCenterY - baseRect.top - tipRect.height;
                                        } else if (apexType === 'rangeBar' || apexType === 'rangeArea') {
                                            // Half-overlap anchor — tooltip's bottom
                                            // edge sits at the bar's center Y, so the
                                            // top half of the bar gets covered and
                                            // the bottom half stays visible (the user
                                            // can still see where the cursor is).
                                            // Horizontal center-on-bar with edge-clamp.
                                            //
                                            // If the tooltip would clip the chart top
                                            // (bar near the top edge), flip to below:
                                            // tooltip's top edge at the bar's center Y.
                                            // The bar's bottom half gets covered; top
                                            // half stays visible.
                                            left = cellCenterX - tipRect.width / 2 - baseRect.left;
                                            const aboveTop = cellCenterY - baseRect.top - tipRect.height;
                                            if (aboveTop >= 4) {
                                                top = aboveTop;
                                            } else {
                                                top = cellCenterY - baseRect.top;
                                            }
                                        } else {
                                            // Center anchor on cell center —
                                            // cells are large enough that the panel
                                            // doesn't hide the data.
                                            left = cellCenterX - tipRect.width / 2 - baseRect.left;
                                            top = cellCenterY - tipRect.height / 2 - baseRect.top;
                                        }
                                        // Edge-clamp: keep the panel inside the
                                        // chart, with a 4 px gutter. Math.max
                                        // ensures the clamp doesn't produce a
                                        // negative max when the tooltip is wider
                                        // than the chart.
                                        const gutter = 4;
                                        const maxLeft = baseRect.width - tipRect.width - gutter;
                                        const maxTop = baseRect.height - tipRect.height - gutter;
                                        left = Math.max(gutter, Math.min(left, Math.max(gutter, maxLeft)));
                                        top = Math.max(gutter, Math.min(top, Math.max(gutter, maxTop)));
                                        // Write with !important. ApexCharts' own
                                        // CSS has `transition: .15s ease all`
                                        // on `.apexcharts-tooltip` which causes
                                        // every position change to animate over
                                        // 150 ms — combined with our 60 fps
                                        // rAF writes, the tooltip lives in a
                                        // permanent mid-transition state and
                                        // visibly chases the cursor with a
                                        // smear. Kill the transition so each
                                        // frame's write paints immediately.
                                        tooltipEl.style.setProperty('transition', 'none', 'important');
                                        tooltipEl.style.setProperty('transform', 'none', 'important');
                                        tooltipEl.style.setProperty('left', `${left}px`, 'important');
                                        tooltipEl.style.setProperty('top', `${top}px`, 'important');
                                    }
                                }
                            }
                            pinRaf = requestAnimationFrame(pinFrame);
                        };

                        const startPin = () => {
                            if (pinLoopActive) return;
                            pinLoopActive = true;
                            pinRaf = requestAnimationFrame(pinFrame);
                        };
                        const stopPin = () => {
                            pinLoopActive = false;
                            if (pinRaf) {
                                cancelAnimationFrame(pinRaf);
                                pinRaf = 0;
                            }
                            pointerTarget = null;
                            lastPointer = null;
                        };

                        // Activity handlers — any pointer/mouse motion
                        // inside the chart kicks the pin loop on
                        // (idempotent) and refreshes pointerTarget and the
                        // point the pointer stands on. pointerleave kills it.
                        // Pointer and mouse events alike, since an event may
                        // come as only one of the two.
                        const onActivity = (evt) => {
                            if (pointerSelector) {
                                const el = evt.target?.closest?.(pointerSelector);
                                if (el) pointerTarget = el;
                            }
                            if (Number.isFinite(evt.clientX) && Number.isFinite(evt.clientY)) {
                                lastPointer = { x: evt.clientX, y: evt.clientY };
                            }
                            startPin();
                        };

                        const handlePointerLeave = () => stopPin();

                        // Passive — these only schedule a rAF pin loop, never
                        // call preventDefault, so they must not block scroll.
                        baseEl.addEventListener('pointermove', onActivity, { passive: true });
                        baseEl.addEventListener('mousemove', onActivity, { passive: true });
                        baseEl.addEventListener('pointerenter', onActivity, { passive: true });
                        baseEl.addEventListener('mouseover', onActivity, { passive: true });
                        baseEl.addEventListener('pointerleave', handlePointerLeave, { passive: true });
                        baseEl.addEventListener('mouseleave', handlePointerLeave, { passive: true });

                        this._cellShapeTooltipCleanup = () => {
                            stopPin();
                            baseEl.removeEventListener('pointermove', onActivity);
                            baseEl.removeEventListener('mousemove', onActivity);
                            baseEl.removeEventListener('pointerenter', onActivity);
                            baseEl.removeEventListener('mouseover', onActivity);
                            baseEl.removeEventListener('pointerleave', handlePointerLeave);
                            baseEl.removeEventListener('mouseleave', handlePointerLeave);
                        };
                    };
                    this._tooltipAnchorRaf = requestAnimationFrame(() => waitForTooltip(30));
                }

                // Pause-on-hover for streaming charts. When the cursor enters
                // the chart area, set `_hoverPaused = true` — the wire-stream
                // handler queues incoming points but skips the appendData
                // flush. When the cursor leaves, fire a flush that processes
                // every queued point in one call so the chart "catches up"
                // to the live state in a single quick animation. Net effect:
                // hover = tooltip stays readable on a stable chart; mouseout
                // = chart resyncs to current.
                // No in-component `wirekit:replay` listener. Destroying and
                // re-mounting the ApexCharts instance in place would read
                // `Alpine.raw(config)` after ApexCharts has mutated the config
                // object during the first render — series values, axis ranges
                // and theme arrays overwritten with internal state — so the
                // second mount would render against corrupted numbers (bars at
                // half height, legend colors scrambled, axis labels wrong). The
                // docs.wirekit.app replay button reloads the preview iframe,
                // the same effect as a fresh page load and the same behavior as
                // every other replayable component, so the event is left to
                // that reload. `<x-wirekit-chart data-replayable="true">` still
                // opts into the button surface.

                this._hoverPaused = false;
                if (this._wireStreamHandler) {
                    this._hoverEnterHandler = () => { this._hoverPaused = true; };
                    this._hoverLeaveHandler = () => {
                        this._hoverPaused = false;
                        if (this._wireStreamQueue && this._wireStreamQueue.length > 0
                            && !this._wireStreamFlushScheduled
                            && typeof this._wireStreamFlush === 'function') {
                            this._wireStreamFlushScheduled = true;
                            queueMicrotask(this._wireStreamFlush);
                        }
                    };
                    // Store mount ref + bound handlers on `this` so destroy()
                    // can remove them. A `mount` local to the wireStream
                    // branch would be out of destroy()'s reach, and the
                    // hover-pause listeners would stay attached to the DOM
                    // node after Alpine tore the component down — a leak
                    // across every Livewire morph that recreates the chart.
                    this._mount = mount;
                    mount.addEventListener('mouseenter', this._hoverEnterHandler);
                    mount.addEventListener('mouseleave', this._hoverLeaveHandler);
                }

                // Detach-guard — docs.wirekit.app replay button reassigns the
                // preview frame's innerHTML, which severs our mount node
                // without firing Alpine's destroy() hook. ApexCharts'
                // internal ResizeObserver and animation loop then run on a
                // detached SVG, sometimes throwing on the next dark-mode
                // re-theme or wire-stream append. Poll cheaply via RAF and
                // tear down on first detached frame so the orphaned chart
                // can't cascade-crash a follow-up preview re-render.
                this._setupDetachGuard(mount);

                // The focus stops ApexCharts creates are removed at the source
                // (see _removeHiddenTabStop), not blurred away on `focusin`: a
                // tab stop that immediately blurs is still a tab stop. The
                // keyboard user still lands there, axe still reports
                // aria-hidden-focus because it reads the markup and cannot see
                // a listener, and the ring still flashes on the chart's first
                // element.


                this._setupDarkModeObserver(rawConfig);
            });

            // Cleanup on Livewire navigation (SPA mode).
            // Reduced motion is a live preference. Read once at construction, it would
            // leave a reader who turns motion down while the page is open with every
            // animation — and the OS preference is not even the common case: this
            // library's own site-level toggle writes `data-reduce-motion` onto <html>,
            // which a chart already on screen would have no way to notice.
            this._motionCleanup = watchReducedMotion((reduced) => {
                if (! this.chart) {
                    return;
                }

                // `false, false` — no redraw-with-animation, no series reset. Animating
                // the switch to no-animation is the one transition nobody asked for, and
                // resetting the series would replay the entrance this is turning off.
                try {
                    this.chart.updateOptions(
                        { chart: { animations: { enabled: themeSwapAnimations(this._rawConfig?.chart?.animations, reduced).enabled } } },
                        false,
                        false
                    );
                } catch { /* defensive: the chart may be mid-teardown */ }
            });

            // Not for a chart inside `@persist`: Livewire carries that element to the next page as
            // it is, and a chart destroyed here would stand there empty.
            this._navCleanup = () => {
                if (! this.$el?.closest?.('[x-persist]')) {
                    this.destroy();
                }
            };
            document.addEventListener('livewire:navigating', this._navCleanup, { once: true });

            // Wire-streaming setup — read data-wire-stream-*
            // attributes off the root + register a window listener that
            // appends incoming points via ApexCharts' chart.appendData().
            this._setupWireStream();
        },

        /**
         * Take the labels and series of a Livewire update into the chart that is already drawn.
         *
         * One `updateOptions` call carrying the series and the labels together, so the chart
         * redraws once rather than once for the categories and again for the values. The theme
         * lives in the options the first render set (palette, axis colors, fonts), and a merge
         * keeps them. The chart type is not taken from the payload: switching it in place is not
         * something ApexCharts does cleanly, and a type change re-renders the component anyway.
         *
         * @param {{series?: Array, labels?: Array, xaxis?: {categories?: Array}}} payload
         */
        _applyServerData(payload) {
            if (! this.chart || ! payload || ! Array.isArray(payload.series)) {
                return;
            }

            // New points bring their own addresses, and an update without any takes the old ones away,
            // with the pointer a point that had one may still be showing. The tooltip's further values
            // come and go the same way.
            this._links = takePointLinks(payload);
            this._tooltipExtras = takeTooltipExtras(payload);
            this._markPointLinks(this.$refs?.mount);

            if (! this._links && this.$refs?.mount) {
                this.$refs.mount.style.cursor = '';
            }

            // New data reaches ApexCharts' markup as the first data did (`textOnlyInApexMarkup()`).
            const next = { series: seriesAsText(payload.series) };

            // The data a later theme swap re-themes from: as handed over, since the swap escapes it.
            if (this._rawConfig) {
                this._rawConfig.series = payload.series;
            }

            if (Array.isArray(payload.labels)) {
                next.labels = payload.labels;
                if (this._rawConfig) {
                    this._rawConfig.labels = payload.labels;
                }
            }

            if (Array.isArray(payload.xaxis?.categories)) {
                next.xaxis = { categories: payload.xaxis.categories };
                if (this._rawConfig) {
                    this._rawConfig.xaxis = Object.assign({}, this._rawConfig.xaxis, { categories: payload.xaxis.categories });
                }
            }

            // A stacked chart of whole numbers takes the top of its value axis from its data
            // (`stackedWholeNumberTop()`). Where new data move that top, the chart takes all its
            // options again, as a theme swap hands them over: an axis handed to ApexCharts in part
            // would lose the kit's own settings of it.
            if (this._stackedTop !== undefined && this._rawConfig && stackedWholeNumberTop(this._rawConfig) !== this._stackedTop) {
                this._themeSignature = null;
                this._retheme(this._rawConfig, this._reducedMotion());

                return;
            }

            try {
                this.chart.updateOptions(next, false, ! this._reducedMotion());
            } catch { /* defensive: the chart may be mid-teardown */ }
        },

        /**
         * Wire-streaming for ApexCharts. Mirrors the Chart.js
         * factory's setup but uses ApexCharts' imperative APIs:
         *   - chart.appendData([{ data: [point] }, ...]) for cartesian charts
         *   - chart.appendSeries(...) when starting a fresh series
         *
         * 'strict' mode bounds each series of a chart with a window by
         * `wireStreamCap` (`_cutStream()`); 'stream' mode keeps every point.
         */
        _setupWireStream() {
            const root = this.$el;
            const eventName = root?.dataset?.wireStreamEvent;
            if (!eventName) return;

            // `strict` bounds each series of a chart with a window (`xaxis.range`) by `wireStreamCap`:
            // it grows to half again the cap and is cut back before the next points go in
            // (`_cutStream()`). `stream`, and a chart that draws every point, keep every point.
            this._wireStreamMode = root.dataset.wireStreamMode || 'strict';
            this._wireStreamCap = parseInt(root.dataset.wireStreamCap, 10) || 100;

            // Per-microtask batching queue. Streaming code often dispatches
            // one event per series per tick (3 events for a 3-series chart
            // at 750 ms cadence). Unbatched, each event would trigger its
            // own update and ApexCharts would run 3 partial-overlap
            // animations in rapid succession: each update cancels the one in
            // progress, so the last series would appear to "rebuild from
            // scratch" on every tick while the others stream smoothly.
            // Microtask-batching coalesces all dispatches within the same
            // event-loop tick into a single update.
            this._wireStreamQueue = [];
            this._wireStreamFlushScheduled = false;

            this._wireStreamFlush = () => {
                this._wireStreamFlushScheduled = false;
                if (!this.chart) return;
                // Pause-on-hover gate. When the cursor is over the chart,
                // we keep queueing incoming points without flushing — the
                // tooltip stays stable on whatever the user is hovering.
                // On mouseleave, the hover-leave handler triggers a fresh
                // flush that drains the whole queue at once (visible as a
                // quick catch-up animation).
                if (this._hoverPaused) return;
                const queue = this._wireStreamQueue;
                this._wireStreamQueue = [];
                if (queue.length === 0) return;

                // `chart.appendData()` is the only correct primitive for
                // streaming line / area / bar / column charts. It animates
                // the new point sliding in from the right edge — points
                // already on the chart keep their existing Y-values and
                // just shift left.
                //
                // `chart.updateSeries(trimmed, true)` per tick would not:
                // ApexCharts interprets it as "interpolate every existing
                // position's Y-value to the new series' Y-value at that
                // position", so each X-position would morph into the value
                // shifted from its right neighbor and every line in the
                // chart would reverse direction on every data tick.
                //
                // Batching multi-series dispatches: every queued point
                // for each series goes into a single appendData call so
                // all series advance in lockstep, with no partial-overlap
                // animation cancellation between the series' separate
                // dispatches per tick.
                //
                // Strict-mode cap: on a chart with a window the series is cut back to its cap before
                // the points go in, once it would pass half again the cap (`_cutStream()`). The cut is
                // one update without animation that drops points outside the drawn window, and the new
                // points still slide in through `appendData()`.
                const maxIdx = queue.reduce((m, q) => Math.max(m, q.seriesIndex), 0);
                const payload = [];
                const given = [];
                for (let i = 0; i <= maxIdx; i++) {
                    given.push(queue.filter((q) => q.seriesIndex === i).map((q) => q.point));
                    payload.push({ data: given[i].map(goalsAsText) });
                }
                if (this._wireStreamMode === 'strict') {
                    this._cutStream(given);
                }
                this.chart.appendData(payload);

                // The points belong to the data a theme swap re-themes from as well.
                if (this._rawConfig && Array.isArray(this._rawConfig.series)) {
                    this._rawConfig.series = this._rawConfig.series.map((series, i) => (
                        given[i] && given[i].length && series && Array.isArray(series.data)
                            ? Object.assign({}, series, { data: series.data.concat(given[i]) })
                            : series
                    ));
                }
            };

            this._wireStreamHandler = (event) => {
                if (!this.chart) return;
                const detail = event.detail || {};
                const seriesIndex = detail.datasetIndex ?? 0;
                // Queued as handed over: the flush escapes it for ApexCharts and keeps it as it is for
                // the data a theme swap re-themes from, which escapes it there.
                const point = detail.point;
                if (point === undefined) return;

                this._wireStreamQueue.push({ seriesIndex, point });
                if (this._wireStreamFlushScheduled) return;
                this._wireStreamFlushScheduled = true;
                queueMicrotask(this._wireStreamFlush);
            };

            window.addEventListener(eventName, this._wireStreamHandler);
        },

        /**
         * Cut a strict stream back to its cap before the points of a tick go in.
         *
         * `streamTrimCount()` decides how many points go from the start of every series: none
         * until a series would pass half again the cap, none on a chart without a window of
         * `xaxis.range`, which draws every point it holds, and never one the window draws or the
         * one the line enters it from. The cut is one update without animation, so no position
         * moves toward its neighbor; a category axis loses as many names from its start, and the
         * data a theme change redraws from is cut the same way.
         *
         * @param {Array<Array<*>>} given - the points each series is about to receive
         */
        _cutStream(given) {
            const w = this.chart?.w;
            const series = w?.config?.series;
            if (! Array.isArray(series)) return;

            const range = Number(w.config.xaxis?.range);
            const cut = streamTrimCount(
                series.map((s) => s?.data),
                given,
                this._wireStreamCap,
                Number.isFinite(range) && range > 0 ? range : undefined,
            );
            if (cut <= 0) return;

            const slice = (list) => (Array.isArray(list) ? list.slice(cut) : list);
            const next = series.map((s) => (s && typeof s === 'object' ? Object.assign({}, s, { data: slice(s.data) }) : s));
            const categories = w.config.xaxis?.categories;
            const named = Array.isArray(categories) && categories.length > 0;

            try {
                if (named) {
                    this.chart.updateOptions({ series: next, xaxis: { categories: categories.slice(Math.min(cut, categories.length)) } }, false, false);
                } else {
                    this.chart.updateSeries(next, false);
                }
            } catch {
                return;
            }

            if (this._rawConfig && Array.isArray(this._rawConfig.series)) {
                this._rawConfig.series = this._rawConfig.series.map((s) => (
                    s && Array.isArray(s.data) ? Object.assign({}, s, { data: s.data.slice(cut) }) : s
                ));

                if (named && Array.isArray(this._rawConfig.xaxis?.categories)) {
                    this._rawConfig.xaxis = Object.assign({}, this._rawConfig.xaxis, {
                        categories: this._rawConfig.xaxis.categories.slice(Math.min(cut, this._rawConfig.xaxis.categories.length)),
                    });
                }
            }
        },

        /**
         * Watch <html> + <body> for .dark class changes, re-theme via
         * chart.updateOptions(). Debounced at 50 ms to coalesce rapid toggles
         * (e.g. system-preference changes that fire multiple mutations).
         *
         * Dark-mode preset transitions: the update uses dynamicAnimation so
         * color interpolation runs over ~250 ms instead of snapping. Collapsed
         * to instant when prefers-reduced-motion is set.
         */
        _setupDarkModeObserver(rawConfig) {
            this._darkModeObserver = new MutationObserver((mutations) => {
                const hasClassChange = mutations.some(
                    (m) => m.attributeName === 'class'
                );
                if (!hasClassChange || !this.chart) return;

                clearTimeout(this._darkModeDebounce);
                this._darkModeDebounce = setTimeout(() => this._retheme(rawConfig, false), 50);
            });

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
            // turn, without a transition, and its own again after printing. `print-in-light`
            // starts with the bundle, before any chart, so its listeners have run by then.
            if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
                this._onPrintTurn = () => this._retheme(rawConfig, true);
                window.addEventListener('beforeprint', this._onPrintTurn);
                window.addEventListener('afterprint', this._onPrintTurn);
                this._printMedia = typeof window.matchMedia === 'function' ? window.matchMedia('print') : null;
                this._printMedia?.addEventListener?.('change', this._onPrintTurn);
            }
        },

        /**
         * Draw the chart in the colors its place on the page resolves to now, when they differ from
         * the ones it drew last: after a change of the mode or of the preset, and in the turn the
         * page goes onto paper and comes back. `instant` leaves the transition out of this update,
         * since paper takes the chart as it stands at that moment, and leaves the animations of
         * the chart's later updates as its options set them.
         *
         * @param {Object} rawConfig - the configuration the chart was built from
         * @param {boolean} instant - draw without the transition between the two palettes
         */
        _retheme(rawConfig, instant) {
            if (!this.chart || !this.$refs.mount) return;

            const style = getComputedStyle(this.$refs.mount);
            const colors = this._resolveThemeColors(style);
            const fontFamily = style.getPropertyValue('--font-wk-sans').trim()
                || 'ui-sans-serif, system-ui, sans-serif';

            /*
             * Same gate as chart.js, for the same reason: the observer only asks
             * whether the mutated attribute was `class`, and html/body carry many
             * classes that say nothing about the theme. Without the gate every one
             * of them would re-theme the config, re-resolve every var() reference
             * in it and update the chart.
             *
             * Compared on the resolved palette rather than on a `.dark` class,
             * so a preset switch that changes colors without touching that class
             * still goes through.
             */
            const signature = fontFamily + '|' + JSON.stringify(colors);
            if (signature === this._themeSignature) {
                return;
            }
            this._themeSignature = signature;

            const themed = this._themeApexConfig(rawConfig, colors, fontFamily);

            // The theme swap hands ApexCharts the options again; the labels stay text,
            // and the keyboard navigation stays off where the chart is hidden.
            textOnlyInApexMarkup(themed);
            radarLabelsInside(themed);
            pointsWithoutALineShown(themed);
            categoryNamesInTheirRoom(themed, ownAxisTrim(rawConfig), ownAxisThinning(rawConfig));
            xaxisLabelsInside(themed);
            valueAxisLabelsApart(themed);
            this._stackedTop = wholeNumberSteps(themed, { stackedTop: !this.$el?.dataset?.wireStreamEvent });
            wholeNumberXSteps(themed, (this.$refs.mount || this.$el).getBoundingClientRect().width);
            withoutHiddenKeyboardNavigation(themed, (this.$refs.mount || this.$el).closest('[aria-hidden="true"]') !== null);

            // Smooth transition, collapsed to instant under prefers-reduced-motion and
            // never turned on where the chart's own options turned it off. These are the
            // animations the chart keeps for its later updates as well, so a print does not
            // decide them.
            const animations = themeSwapAnimations(rawConfig?.chart?.animations, this._reducedMotion());
            if (!themed.chart) themed.chart = {};
            themed.chart.animations = animations;

            // Re-resolve var() references on the dark-mode swap so
            // per-dataset / colorScale / annotation colors pick up
            // the new .dark cascade values. Same reasoning as the
            // initial-mount resolveCssVarsDeep() above.
            const resolvedThemed = resolveCssVarsDeep(themed, style, new Map(), { host: this.$refs?.mount?.parentElement ?? null });
            // `instant` draws this one update without the transition, which ApexCharts leaves out
            // for an update it is told not to animate, whatever the animations the chart keeps.
            this.chart.updateOptions(resolvedThemed, false, !instant && animations.dynamicAnimation.enabled);

            // A theme swap can rebuild the SVG root, which arrives
            // carrying ApexCharts' tabindex again. Re-apply.
            this._removeHiddenTabStop(this.$refs.mount || this.$el);
        },

        /**
         * Take the rendered SVG out of the tab order when — and only when —
         * it sits inside an aria-hidden subtree.
         *
         * ApexCharts stamps `tabindex="0"` on its own `<svg class="apexcharts-svg">`
         * root. The chart component mounts that SVG inside a container marked
         * `aria-hidden="true"`, because the semantics live on the parent
         * (`role="img"` + `aria-label`). The two together are a real defect,
         * not a lint opinion: a keyboard user tabs into a subtree assistive
         * tech has been told to ignore, so focus lands somewhere that
         * announces nothing (axe `aria-hidden-focus`, severity serious).
         *
         * The condition is the point. We do not strip unconditionally — if a
         * chart is ever mounted without aria-hidden, the SVG being focusable
         * is correct and this must leave it alone. Stripping regardless would
         * trade one accessibility bug for another.
         *
         * Nothing operable is lost: the toolbar and zoom are off by default,
         * so the focus stop led to no keyboard-reachable action.
         *
         * Bounded rAF retry because `render()` resolves asynchronously — the
         * SVG may not exist on the frame we are called.
         */
        _removeHiddenTabStop(container) {
            if (! container) {
                return;
            }

            let framesLeft = 10;

            const attempt = () => {
                this._hiddenTabStopRaf = null;

                const svg = container.querySelector('.apexcharts-svg');

                if (svg) {
                    // Every tab stop in the subtree, not just the SVG root.
                    // ApexCharts also gives each legend entry `tabindex="0"`,
                    // the same defect one level down, which would leave the
                    // legends reachable on pie, donut, radialBar and mixed
                    // charts.
                    //
                    // Two kinds of focusable, and they need opposite treatment.
                    //
                    // A uniform `tabindex="-1"` would not do: axe reports
                    // `nested-interactive` for a negative tabindex inside an
                    // interactive control, because assistive tech can still
                    // reach it, and silencing the tab stop that way would trade
                    // one serious finding for another.
                    //
                    // An element focusable because of the attribute loses it
                    // entirely — that is what ApexCharts stamps on its SVG and
                    // on each legend entry. An element focusable by nature — a
                    // link, a button — keeps existing and only leaves the tab
                    // order, so `-1` is the only option there.
                    const FOCUSABLE = 'a[href],button,input,select,textarea,[tabindex],iframe,object,embed,area[href],summary';
                    const NATIVE = 'a[href],button,input,select,textarea,iframe,object,embed,area[href],summary';

                    for (const el of container.querySelectorAll(FOCUSABLE)) {
                        // `closest()` walks ancestors, so this holds whether the
                        // flag sits on the mount or higher up the chart root.
                        if (! el.closest('[aria-hidden="true"]')) {
                            continue;
                        }

                        if (el.matches(NATIVE)) {
                            el.setAttribute('tabindex', '-1');

                            continue;
                        }

                        el.removeAttribute('tabindex');
                    }

                    // Keep watching, because a render is not the only moment
                    // ApexCharts stamps these.
                    //
                    // Calling this at chosen moments — after render, after a
                    // theme swap — is a list somebody has to remember to extend,
                    // and a page streaming live data rebuilds its SVG on every
                    // tick: a strip that ran once would be undone by the next
                    // update. Invisible on every static page, because there is
                    // no second render there to undo it.
                    //
                    // An observer is a property rather than a list: whatever
                    // rebuilds the subtree, and whenever, the stamp does not
                    // survive it. No disconnect inside the callback — the sweep
                    // makes at most one more batch of records, the next pass
                    // finds nothing to change, and it settles. Disconnecting
                    // and re-observing would be the post-destroy race this
                    // codebase already guards against.
                    if (! this._hiddenTabStopObserver) {
                        this._hiddenTabStopObserver = new MutationObserver(() => {
                            if (! container.isConnected) {
                                return;
                            }

                            attempt();
                        });

                        this._hiddenTabStopObserver.observe(container, {
                            subtree: true,
                            childList: true,
                            attributes: true,
                            attributeFilter: ['tabindex', 'aria-hidden'],
                        });
                    }

                    return;
                }

                if (framesLeft-- > 0) {
                    this._hiddenTabStopRaf = requestAnimationFrame(attempt);
                }
            };

            attempt();
        },

        /**
         * Idempotent destroy. Safe to call multiple times — Alpine's
         * teardown can fire alongside livewire:navigating; the chart instance
         * is nulled after the first destroy so the second call is a no-op.
         */
        destroy() {
            // A library that lands after this chart is gone must not build it, nor a turn that
            // comes after it.
            this._stopAwaitingLibrary?.();
            this._stopAwaitingLibrary = null;
            this._cancelBuild?.();
            this._cancelBuild = null;

            this._stopLabelTips?.();
            this._stopLabelTips = null;

            this._stopFollowingServerData?.();
            this._stopFollowingServerData = null;

            if (this._hiddenTabStopRaf) {
                cancelAnimationFrame(this._hiddenTabStopRaf);
                this._hiddenTabStopRaf = null;
            }
            // An observer that outlives its component keeps the whole scope
            // alive and writes into it on every mutation of a subtree nobody
            // owns any more.
            if (this._hiddenTabStopObserver) {
                this._hiddenTabStopObserver.disconnect();
                this._hiddenTabStopObserver = null;
            }
            if (this._tooltipAnchorRaf) {
                cancelAnimationFrame(this._tooltipAnchorRaf);
                this._tooltipAnchorRaf = null;
            }
            clearTimeout(this._darkModeDebounce);
            if (this._detachRaf) {
                cancelAnimationFrame(this._detachRaf);
                this._detachRaf = null;
            }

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
            if (this._mount && this._hoverEnterHandler) {
                this._mount.removeEventListener('mouseenter', this._hoverEnterHandler);
                this._mount.removeEventListener('mouseleave', this._hoverLeaveHandler);
                this._hoverEnterHandler = null;
                this._hoverLeaveHandler = null;
                this._mount = null;
            }
            if (this._cellShapeTooltipCleanup) {
                this._cellShapeTooltipCleanup();
                this._cellShapeTooltipCleanup = null;
            }
            if (this.chart) {
                this.chart.destroy();
                this.chart = null;
            }
        },

        /**
         * Theme-color readers — thin wrappers around the shared util in
         * resources/js/utils/chart-theme-colors.js. Identical helpers used
         * by wirekitChartJs so dataset palettes, fallbacks, and probe
         * behavior stay in lockstep across both adapters.
         */
        _resolveThemeColors(style) { return resolveThemeColors(style, this.$refs?.mount ?? null, { categorical: this._scheme === 'categorical' }); },
        _palette(colors)           { return palette(colors); },
        _seriesColors(colors)      { return seriesColors(colors, this._scheme); },

        _setupDetachGuard(mount) {
            const check = () => {
                if (!this.chart) return;
                if (!mount.isConnected) {
                    this.destroy();
                    return;
                }
                this._detachRaf = requestAnimationFrame(check);
            };
            this._detachRaf = requestAnimationFrame(check);
        },

        /**
         * Follow a click on a data point to its address, and show a pointer over a point that has one.
         *
         * ApexCharts 5, 6, 7 and 8 hand their `click` and `mouseMove` events the same point, in
         * `seriesIndex` and `dataPointIndex`: the one the element under the pointer names, where it
         * carries its indices (a treemap cell its `i` and `j`, a bar or a slice its `j`), and
         * otherwise the one the tooltip has taken up, such as the point a shared tooltip of a line is
         * showing. Read off the element, an index is an attribute and arrives as a string; taken from
         * the tooltip, it arrives as a number; where there is neither, it is null. A pie, a donut, a
         * radial bar and a polar area report series 0 and their slice as the point, so their
         * addresses come from the grid's one row. The series the shape under the pointer names comes
         * first: over a column on a category axis ApexCharts names the series its shared tooltip
         * took up, which in a chart that mixes lines and columns is the first one, or none. Without
         * a series anywhere, the point takes the one dataset with an address there; a point that
         * several datasets give an address stays where it is. Where ApexCharts names no point,
         * nothing is followed.
         * The handlers do nothing until a point has an address, so a Livewire update that brings the
         * first one needs no rebuild, and a handler the page set for every chart through
         * `window.Apex` still runs.
         *
         * @param {Object} options - The ApexCharts options, completed in place.
         * @param {HTMLElement} mount - The element the chart is drawn into, which shows the pointer
         *     and carries `data-wk-point-links` while the chart has addresses.
         */
        _linkApexPoints(options, mount) {
            // An index as ApexCharts hands it, a number or a string of digits, or null for anything else.
            const indexOf = (value) => {
                const index = typeof value === 'string' && /^\d+$/.test(value) ? Number(value) : value;

                return Number.isInteger(index) && index >= 0 ? index : null;
            };
            // The series of the shape under the pointer, read off the shape. A bar names its series
            // as `index` and its point as `j` but carries no `i`, so the events take the series
            // from the shared tooltip, and over a bar on a category axis that is not the bar's: the
            // first series of a chart that mixes lines and columns, or none at all. A marker, a
            // treemap cell and a heatmap cell name their series as `index` too, and the group
            // around a shape names it as `data:realIndex`.
            const seriesOfShape = (event) => {
                const shape = event?.target;

                if (! shape || typeof shape.getAttribute !== 'function') {
                    return null;
                }

                const own = indexOf(shape.getAttribute('index'));

                return own ?? indexOf(shape.closest?.('.apexcharts-series')?.getAttribute('data:realIndex'));
            };

            // The one dataset with an address at this point, or null when none or several have one.
            const onlyLinkedAt = (point) => {
                const linked = (this._links ?? []).flatMap((row, dataset) => (pointLink(this._links, dataset, point) ? [dataset] : []));

                return linked.length === 1 ? linked[0] : null;
            };

            const linkOf = (context, event = null) => {
                const series = this._rawConfig?.series;
                const slices = Array.isArray(series) && series.every((value) => typeof value === 'number');
                const point = indexOf(context?.dataPointIndex);

                if (slices) {
                    return pointLink(this._links, 0, point);
                }

                if (point === null) {
                    return null;
                }

                const dataset = seriesOfShape(event) ?? indexOf(context?.seriesIndex) ?? onlyLinkedAt(point);

                return pointLink(this._links, dataset, point);
            };

            options.chart = Object.assign({}, options.chart);
            options.chart.events = Object.assign({}, options.chart.events);

            const listen = (name, own) => {
                const given = typeof options.chart.events[name] === 'function'
                    ? options.chart.events[name]
                    : pageWideApexOption(['chart', 'events', name]);

                options.chart.events[name] = (event, chartContext, context) => {
                    if (given) {
                        given(event, chartContext, context);
                    }

                    own(event, context);
                };
            };

            listen('click', (event, context) => {
                const url = this._links ? linkOf(context, event) : null;

                if (url) {
                    followPointLink(url, event);
                }
            });
            listen('mouseMove', (event, context) => {
                if (this._links) {
                    mount.style.cursor = linkOf(context, event) ? 'pointer' : '';
                }
            });
            listen('mouseLeave', () => {
                mount.style.cursor = '';
            });

            this._markPointLinks(mount);
        },

        /**
         * Mark the element the chart is drawn into while its points lead somewhere.
         *
         * The stylesheet gives every shape of an ApexCharts chart a hand. Under the mark the shapes
         * take the cursor the point handlers set on this element instead, so a reader sees a hand
         * over a point with an address and none over a point without one, as a link shows it.
         *
         * @param {HTMLElement|undefined} mount - The element the chart is drawn into.
         */
        _markPointLinks(mount) {
            if (! mount || typeof mount.toggleAttribute !== 'function') {
                return;
            }

            mount.toggleAttribute('data-wk-point-links', this._links !== null);
        },

        /**
         * Flatten the PHP-emitted chart config for ApexCharts.
         *
         * The shared PHP Chart component wraps `defaultOptions + user :options`
         * under a `.options` subkey so the same shape feeds both adapters:
         * Chart.js expects `{type, data, options}` — adapter takes it verbatim.
         * ApexCharts expects flat top-level keys (`{chart, series, xaxis,
         * plotOptions, ...}`) and silently ignores anything nested under an
         * unknown `options` key. Without this flattening step, every
         * `:options="..."` prop on every ApexCharts chart would be dropped:
         * a range bar with `plotOptions.bar.horizontal: true` would never
         * flip orientation, custom y-axis bounds would be ignored, and
         * date-axis label formatters would never reach the renderer.
         *
         * We deep-merge so a default `chart.toolbar.show: false` from
         * `ApexChartsAdapter::defaultOptions()` still composes with a
         * caller-supplied `chart.height: '420px'` without clobbering the
         * sibling key.
         */
        _flattenApexConfig(config) {
            const opts = config.options || {};
            const flat = Object.assign({}, config);
            delete flat.options;
            for (const key of Object.keys(opts)) {
                flat[key] = this._deepMerge(flat[key], opts[key]);
            }

            // Drop Chart.js-only vocabulary before ApexCharts sees it.
            //
            // A WireKit chart config is written once and rendered by whichever
            // adapter is active, so several components (sparkline is the clearest
            // case) emit both vocabularies and let the inactive one fall away.
            // ApexCharts does not ignore keys it does not know: its plugins feature
            // runs `(config.plugins || []).map(...)` over the config — and our
            // `plugins` is a Chart.js object (`{legend, tooltip}`), so `.map` is
            // not a function and the chart would throw before drawing anything.
            //
            // The failure is silent where it hurts most. A sparkline is usually
            // decorative and aria-hidden beside the number it illustrates, so the
            // page still looks complete, the markup is unchanged, and only an
            // empty box gives it away.
            //
            // Filtering here rather than at each call site is deliberate: the
            // boundary is what must be clean, and a developer's own `:options`
            // can carry the same foreign keys as our components do.
            for (const foreign of ['plugins', 'scales', 'elements']) {
                delete flat[foreign];
            }

            return flat;
        },

        /**
         * Recursive plain-object merger. Arrays and primitives from `source`
         * replace the target (we never concat arrays — that would silently
         * stack defaults onto user-supplied categories etc.). Plain objects
         * recurse so sibling keys are preserved on both sides.
         */
        _deepMerge(target, source) {
            if (source === undefined) return target;
            if (target === undefined) return source;
            const isPlainObject = (v) =>
                v !== null && typeof v === 'object' && !Array.isArray(v);
            if (!isPlainObject(target) || !isPlainObject(source)) return source;
            const out = Object.assign({}, target);
            for (const key of Object.keys(source)) {
                // Prototype-pollution guard (defense-in-depth): never merge a key
                // that can re-parent an object or reach a shared prototype. The
                // chart config is assembled from JSON that may be influenced by
                // app data, so a `__proto__` / `constructor` / `prototype` key
                // must not flow through the merge. (The merge writes only to fresh
                // objects, so it cannot pollute a global prototype; skipping the
                // keys also keeps the result's own prototype intact.)
                if (key === '__proto__' || key === 'constructor' || key === 'prototype') {
                    continue;
                }
                out[key] = this._deepMerge(target[key], source[key]);
            }
            return out;
        },

        /**
         * Build a fully-themed ApexCharts options object from the developer's
         * raw config + the resolved theme colors. Preserves developer-supplied
         * fields (color, type, plotOptions, etc.) — the merge prefers caller
         * values where present.
         */
        _themeApexConfig(rawConfig, colors, fontFamily) {
            const isDark = themeModeOf(this.$refs?.mount ?? null) === 'dark';

            // Auto-fill series-level colors when not user-set. _manualColorIndices
            // captures developer choices at init time so dark-mode re-theme skips them.
            //
            // pie / donut / radialBar / polarArea expect `series` as an array of
            // raw numbers (`[10, 20, 30]`), not an array of objects. Wrapping a
            // number with Object.assign({}, 10, { color }) returns `{color: …}`
            // — an object with no `data` property — and ApexCharts throws
            // `Unsupported series format for pie/donut/radialBar. Expected
            // series objects with data property.` Per-slice colors for these
            // chart types live in the top-level `colors` array (set further
            // down), not on the series entries themselves; skip the wrapping.
            //
            // A series' color comes from the chart's palette. A type that draws its series as a line,
            // as points or as an arc takes the edge, which carries the data on the page; every other
            // type takes the fill, and an outlined one draws its outline in the edge (`_themeStroke`).
            // In the semantic palette fill and edge are the same color.
            const apexChartType = rawConfig?.chart?.type;
            const palette = this._seriesColors(colors)
                .map(({ fill, edge }) => (APEX_EDGE_TYPES.includes(apexChartType) ? edge : fill));
            const isFlatSeries = (rawConfig.series || []).every((s) => typeof s === 'number');
            // The developer's `colors` reach the series. ApexCharts lets a series' own color win
            // over `colors[i]`, so a palette color written onto every series kept such a palette
            // from drawing on any type: a brand palette's bars took the accent, and each row of a
            // one-color heatmap a color of its own. A series that names its color keeps it.
            const developerColors = Array.isArray(rawConfig.colors) && rawConfig.colors.length > 0;
            const themedSeries = isFlatSeries
                ? rawConfig.series
                : (rawConfig.series || []).map((series, i) => {
                    if (developerColors || this._manualColorIndices.has(i) || (series && series.color)) {
                        return series;
                    }
                    return Object.assign({}, series, { color: palette[i % palette.length] });
                });

            // Treemap (and heatmap) use ApexCharts' built-in `colorScale`
            // to vary cell shade by value — small cells get a light tint,
            // large cells get the full accent. Forcing a single-color
            // `colors: [accent]` collapses every cell to the same blue,
            // breaking the "I can read magnitude from color" affordance
            // that's the whole point of a treemap. Skip the colors
            // override for these types so ApexCharts' native shading
            // kicks in. Developer-supplied `colors` still wins.
            const colorScaleTypes = ['treemap', 'heatmap'];
            const resolvedColors = rawConfig.colors
                || (colorScaleTypes.includes(apexChartType)
                    ? undefined
                    : palette.slice(0, Math.max(themedSeries.length, 1)));

            // `dataLabels.wkShowValue` on a treemap: each cell that has room shows its value under its
            // name, in the format the tooltip writes it in. A label formatter is JavaScript, which options
            // written in PHP cannot carry, so the key asks the adapter for one. It turns the labels on,
            // and a formatter set in JavaScript wins over it.
            const rawLabels = rawConfig.dataLabels || {};
            const valueLabels = (apexChartType === 'treemap' && rawLabels.wkShowValue === true && typeof rawLabels.formatter !== 'function')
                ? {
                    enabled: true,
                    formatter: treemapValueLabel(rawConfig.tooltip, rawConfig?.plotOptions?.treemap?.dataLabels?.format === 'truncate', rawConfig.series),
                }
                : {};

            return Object.assign({}, rawConfig, {
                series: themedSeries.length > 0 ? themedSeries : rawConfig.series,
                colors: resolvedColors,
                chart: Object.assign({}, rawConfig.chart, {
                    fontFamily: fontFamily,
                    background: 'transparent',
                    foreColor: colors.textMuted,
                    toolbar: Object.assign(
                        { show: false },
                        (rawConfig.chart && rawConfig.chart.toolbar) || {},
                    ),
                    zoom: Object.assign(
                        { enabled: false },
                        (rawConfig.chart && rawConfig.chart.zoom) || {},
                    ),
                }),
                grid: Object.assign({}, rawConfig.grid, {
                    borderColor: colors.border,
                    strokeDashArray: 0,
                }),
                xaxis: valuesOfALyingChart(this._themeAxis(this._keepCategoryNames(
                    rawConfig.xaxis,
                    rawConfig.labels,
                    Boolean(rawConfig.plotOptions && rawConfig.plotOptions.bar && rawConfig.plotOptions.bar.horizontal),
                ), colors, fontFamily), rawConfig),
                // The application's locale for a decimal tick, handed over on the tooltip by the
                // PHP side; without it the tick keeps the English spelling. A chart that lies
                // names its bars on the y-axis, and a heatmap its rows.
                yaxis: this._themeYaxis(
                    rawConfig.yaxis,
                    colors,
                    fontFamily,
                    rawConfig?.tooltip?.wkLocale,
                    chartValueGrouping(rawConfig?.tooltip),
                    rawConfig.series,
                    Boolean(rawConfig.plotOptions && rawConfig.plotOptions.bar && rawConfig.plotOptions.bar.horizontal)
                        || Boolean(rawConfig.chart && rawConfig.chart.type === 'heatmap'),
                ),
                tooltip: Object.assign({}, rawConfig.tooltip, {
                    theme: isDark ? 'dark' : 'light',
                    // Object.assign is shallow — without nesting the style
                    // merge, the themer's `{ fontFamily }` would clobber any
                    // existing style sub-keys from rawConfig.tooltip.style
                    // (most importantly `fontSize: '12px'` from the adapter
                    // defaults that locks per-chart-type uniform tooltip
                    // typography). Merge nested explicitly so both stay.
                    style: Object.assign(
                        { fontFamily },
                        (rawConfig.tooltip && rawConfig.tooltip.style) || {},
                    ),
                    // The server writes a sentinel where the kit's tooltip goes. Swapped here, every
                    // themed configuration carries the renderer, the first one and each one a theme
                    // change hands ApexCharts again, so the tooltip after a change is the one before
                    // it. A function the developer set under `tooltip.custom` stays as it is. The
                    // chart's further values are read when the tooltip draws, so a Livewire update
                    // that brings new ones reaches the next tooltip.
                    ...(rawConfig.tooltip && rawConfig.tooltip.custom === 'WIREKIT_DEFAULT_TOOLTIP'
                        ? { custom: (args) => renderUnifiedTooltip({ ...args, extras: this._tooltipExtras }) }
                        : {}),
                }),
                legend: Object.assign({}, rawConfig.legend, {
                    labels: { colors: colors.textPrimary },
                    fontFamily,
                }),
                dataLabels: Object.assign({ enabled: false }, rawConfig.dataLabels, valueLabels, {
                    style: Object.assign(
                        { fontFamily, colors: [this._labelColor(apexChartType, colors)] },
                        (rawConfig.dataLabels && rawConfig.dataLabels.style) || {},
                    ),
                }),
                stroke: this._themeStroke(rawConfig.stroke, apexChartType, colors, Math.max(themedSeries.length, 1), developerColors),
                ...this._themeFill(rawConfig.fill, apexChartType, rawConfig.series),
            });
        },

        /**
         * The color of a data label. In the categorical palette a label on a filled shape takes
         * `--color-wk-chart-label`, which reads on every fill in both modes; a label on the page,
         * and every label in the semantic palette, takes the text color.
         */
        _labelColor(type, colors) {
            return this._scheme === 'categorical' && colors.chartLabel && APEX_LABEL_ON_FILL_TYPES.includes(type)
                ? colors.chartLabel
                : colors.textPrimary;
        },

        /**
         * The opacity of a line series, which ApexCharts draws through the fill.
         *
         * ApexCharts strokes a series of type `line` with its fill color at `fill.opacity`, 0.85 when
         * the configuration names none, while an area, a bar and a radar draw their stroke opaque. The
         * palette is checked against the surface at full strength (`resolveThemeColors()`), and a line
         * drawn at 0.85 can fall under the 3:1 that check holds: the danger color on the dark surface
         * does. A line series draws at 1 here, every other series of the chart keeps ApexCharts' 0.85,
         * and an opacity the developer set wins.
         *
         * @param {*} fill - the configuration's `fill`
         * @param {string|undefined} type - the chart's type, which a series without its own inherits
         * @param {*} series - the configuration's series
         * @returns {object} `{ fill }` to merge into the options, or nothing to leave the fill alone
         */
        _themeFill(fill, type, series) {
            const own = fill !== null && typeof fill === 'object' && !Array.isArray(fill) ? fill : null;

            if ((fill !== undefined && fill !== null && own === null) || (own && own.opacity !== undefined)) {
                return {};
            }

            const types = (Array.isArray(series) ? series : [])
                .map((entry) => (entry !== null && typeof entry === 'object' && typeof entry.type === 'string' ? entry.type : type));

            if (!types.includes('line')) {
                return {};
            }

            return { fill: Object.assign({}, own, { opacity: types.map((each) => (each === 'line' ? 1 : 0.85)) }) };
        },

        /**
         * The stroke, with the outline of a filled shape in the categorical palette.
         *
         * A pastel fill does not stand at 3:1 on a light page, so a bar, a slice and a polar segment
         * are outlined in the series' edge, a pixel wide. Every key the developer set wins, colors
         * included; the semantic palette keeps the stroke as `_resolveStroke` gives it, and so does
         * a chart whose `colors` replace the palette, which has no edges to draw.
         */
        _themeStroke(stroke, type, colors, count, ownColors = false) {
            const resolved = this._resolveStroke(stroke);

            if (this._scheme !== 'categorical' || !APEX_OUTLINED_TYPES.includes(type) || ownColors) {
                return resolved;
            }

            const own = stroke !== null && typeof stroke === 'object' && !Array.isArray(stroke) ? stroke : {};

            return Object.assign({}, resolved, { show: true, width: 1 }, own, {
                colors: own.colors ?? this._seriesColors(colors).slice(0, count).map(({ edge }) => edge),
            });
        },

        /**
         * Stroke shape guard. ApexCharts expects `stroke` to be a plain
         * object (`{curve, width, colors, lineCap, dashArray}`) or absent.
         * An empty PHP array `[]` from a caller JSON-encodes to `[]` and
         * reaches the renderer as a JS array. ApexCharts' internal stroke
         * reader treats the array as iterable and bails out of normal
         * stroke-config decoding, which cascades into broken fill-path
         * generation on bar / column / pie charts (the symptom: axes +
         * legend render correctly, but the actual bars / slices never
         * appear). Treat empty array or empty object as "no stroke" and
         * fall through to ApexCharts' built-in defaults (which for bar
         * charts means no stroke, the correct shape). Line/area charts
         * with a real stroke object pass through untouched; the smooth
         * curve fallback only kicks in when stroke is genuinely absent.
         */
        _resolveStroke(stroke) {
            if (stroke == null) return { curve: 'smooth', width: 2 };
            if (Array.isArray(stroke)) {
                return stroke.length === 0 ? undefined : stroke;
            }
            if (typeof stroke === 'object' && Object.keys(stroke).length === 0) {
                return undefined;
            }
            return stroke;
        },

        /**
         * A category axis with a handful of names keeps every one of them. ApexCharts drops a
         * label that would overlap the one before it, and on a phone four stages of a funnel lost
         * two names, two bars standing unnamed. With `trim` on an axis that is not a date axis it
         * keeps the label and shortens it instead, and the tip of `chart-label-tips.js` gives a
         * shortened name back in full. A date or number axis thins its ticks, which reads as a
         * scale, and so does a category axis of more than eight names, where a cut name per slot
         * would read worse than every other one whole. An axis that sets `trim` or
         * `hideOverlappingLabels` itself is left as it is. A chart that lies, a bar or a range bar
         * with `plotOptions.bar.horizontal`, writes its names on the y-axis and its values on this
         * one, which is a number axis like any other: `trim` would cut every value to the width of
         * its step, down to a dot on a phone.
         *
         * @param {Object|undefined} axis - `xaxis` as the developer passed it
         * @param {Array|undefined} labels - the top-level `labels` a mixed chart names its categories with
         * @param {boolean} [lying] - whether the chart lies, so this axis carries its values
         * @returns {Object|undefined}
         */
        _keepCategoryNames(axis, labels, lying = false) {
            const base = axis || {};
            if (lying || base.type === 'datetime' || base.type === 'numeric') return axis;
            const own = base.labels || {};
            if (own.trim !== undefined || own.hideOverlappingLabels !== undefined) return axis;
            const names = Array.isArray(base.categories) && base.categories.length > 0
                ? base.categories.length
                : (Array.isArray(labels) ? labels.length : 0);
            if (names === 0 || names > 8) return axis;

            return Object.assign({}, base, { labels: Object.assign({}, own, { trim: true }) });
        },

        _themeAxis(axis, colors, fontFamily) {
            const base = axis || {};
            return Object.assign({}, base, {
                labels: Object.assign({}, base.labels, {
                    style: Object.assign(
                        { colors: colors.textMuted, fontFamily },
                        (base.labels && base.labels.style) || {},
                    ),
                }),
                axisBorder: Object.assign({ color: colors.border }, base.axisBorder),
                axisTicks: Object.assign({ color: colors.border }, base.axisTicks),
            });
        },

        /**
         * yaxis can be either a single object (one y-axis) or an array
         * (multi-axis charts). We theme each axis individually and preserve
         * the array shape when the developer passed one. The themed result
         * also gets a default integer-friendly label formatter so a
         * dataset of `[42, 58, 71, 89]` renders y-axis ticks as
         * `42 / 58 / 71 / 89` instead of `42.00000000000000 …`. Developer-
         * supplied formatters always win.
         *
         * A y-axis of names gets no formatter of the kit: on a chart that lies it names the bars,
         * on a heatmap the rows, and a name such as "2024" read as a number would be grouped into
         * "2,024". ApexCharts' own formatter leaves a name as it is, and on a heatmap only an axis
         * without a formatter thins rows that would run into each other.
         *
         * @param {boolean} [names] - whether this axis carries names rather than values
         */
        _themeYaxis(yaxis, colors, fontFamily, locale, grouping = true, series = [], names = false) {
            // The series an axis shows: those its `seriesName` names, else on one of several axes the
            // series in its place, else every series on the one axis. Where all of them name the
            // same decimals (`seriesDecimals`), the axis writes its ticks with them.
            const list = Array.isArray(series) ? series : [];
            const placesOf = (axis, index) => {
                const names = axis && axis.seriesName !== undefined ? [].concat(axis.seriesName) : [];
                const shown = names.length > 0
                    ? list.filter((entry) => entry && names.includes(entry.name))
                    : (Array.isArray(yaxis) ? list.slice(index, index + 1) : list);
                const places = shown.map(seriesDecimals);

                return places.length > 0 && places.every((p) => p !== null && p === places[0]) ? places[0] : null;
            };

            const themeOne = (axis, index = 0) => {
                const themed = this._themeAxis(axis, colors, fontFamily);
                const places = placesOf(axis, index);
                if (! themed.labels) themed.labels = {};
                // A label formatter the page set for every chart stays in charge: ApexCharts lays
                // the chart's own axis over the global one (`pageWideApexOption`), so the default
                // below would hide it, on the axis and in the tooltip, which writes its values
                // with the axis' formatter.
                if (! names && typeof themed.labels.formatter !== 'function' && ! pageWideApexOption(['yaxis', 'labels', 'formatter'])) {
                    themed.labels.formatter = valueTickFormatter(locale, grouping, places);
                }
                return themed;
            };

            if (Array.isArray(yaxis)) {
                return yaxis.map((axis, index) => themeOne(axis, index));
            }
            return themeOne(yaxis);
        },

        /**
         * Read the OS-level prefers-reduced-motion preference at the moment
         * of call. Cheap; ApexCharts theming branches on this in two places
         * (init + dark-mode re-theme).
         */
        _reducedMotion() {
            return typeof window !== 'undefined'
                && window.matchMedia
                && prefersReducedMotion();
        },
    };
}
